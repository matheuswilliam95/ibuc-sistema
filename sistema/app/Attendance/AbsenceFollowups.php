<?php

namespace App\Attendance;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\AbsenceContact;
use App\Models\AbsenceContactAttempt;
use App\Models\AccessAssignment;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AbsenceFollowups
{
    public const MANAGE = 'followups.manage';

    public function __construct(private readonly AccessControl $access) {}

    public function contacts(User $actor, AccessContext $context): Builder
    {
        abort_unless($context->kind === 'assignment' && $this->access->permits($actor, $context, self::MANAGE), 403);
        $binding = $this->access->resolve($actor, $context);
        abort_unless($binding instanceof AccessAssignment && $binding->scope === 'classroom', 403);
        $classroom = $binding->classroom_id;

        return AbsenceContact::whereHas('lesson', fn (Builder $lesson) => $lesson->where('classroom_id', $classroom))
            ->whereHas('lesson.attendanceList.occurrence', fn (Builder $date) => $date->whereNull('cancellation_id')
                ->whereHas('event', fn (Builder $event) => $event->published()))
            ->whereHas('mark.person.enrollments', fn (Builder $enrollment) => $enrollment->where('classroom_id', $classroom)->effectiveAt(now()))
            ->with(['mark.person:id,name', 'lesson.attendanceList.classroom', 'lesson.attendanceList.occurrence.event', 'latestAttempt']);
    }

    public function addAttempt(User $actor, AccessContext $context, int $id, array $fields): void
    {
        DB::transaction(function () use ($actor, $context, $id, $fields) {
            $contact = $this->contacts($actor, $context)->lockForUpdate()->findOrFail($id);
            $list = $contact->lesson->attendanceList;
            // Lock the current enrollment against a concurrent move before retaining a new attempt.
            Enrollment::where('classroom_id', $list->classroom_id)->where('dependent_person_id', $contact->mark->person_id)
                ->effectiveAt(now())->sharedLock()->firstOrFail();

            $next = $fields['next_contact_on'] ?? null;
            $note = $fields['note'] ?? null;
            $existing = $contact->attempts()->where('request_key', $fields['request_key'])->first();
            if ($existing) {
                abort_unless($existing->recorded_by === $actor->id && $existing->assignment_id === $context->id
                    && $existing->outcome === $fields['outcome'] && $existing->note === $note
                    && $existing->next_contact_on?->toDateString() === $next, 409, 'Este envio já foi registrado. Abra um novo formulário.');

                return;
            }
            abort_unless($contact->isOpen(), 409, 'A tarefa precisa estar em aberto para registrar um contato.');
            abort_unless($fields['revision'] === $contact->revision(), 409, 'A tarefa mudou. Confira o histórico antes de salvar.');
            if ($next !== null && $next < now($list->occurrence->event->timezone)->toDateString()) {
                throw ValidationException::withMessages(['next_contact_on' => 'Escolha a data atual ou uma data futura.']);
            }

            $attempt = AbsenceContactAttempt::firstOrCreate(['request_key' => $fields['request_key']], [
                'absence_contact_id' => $contact->id, 'recorded_by' => $actor->id, 'assignment_id' => $context->id,
                'recorded_at' => now(), 'outcome' => $fields['outcome'], 'note' => $note, 'next_contact_on' => $next,
            ]);
            abort_unless($attempt->wasRecentlyCreated, 409, 'Este envio já foi registrado. Abra um novo formulário.');
            AuditTrail::record(AuditAction::AbsenceContactAttempted, $actor->id, $attempt->id, $list->classroom, $context);
        }, 3);
    }
}
