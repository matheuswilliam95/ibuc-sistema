<?php

namespace App\Calendar;

use App\Access\AccessContext;
use App\Announcements\Publication;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\Announcement;
use App\Models\AnnouncementVersion;
use App\Models\CalendarOccurrence;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MeetingMinutes
{
    public function __construct(private readonly StaffOccurrenceAccess $access, private readonly Publication $publication) {}

    public static function canPublish(CalendarOccurrence $date): bool
    {
        return $date->allowsAttendance() && ! $date->ends_at->isFuture();
    }

    public function publish(User $actor, AccessContext $context, string $event, string $occurrence, ?string $subject, array $fields): Announcement
    {
        try {
            return DB::transaction(function () use ($actor, $context, $event, $occurrence, $subject, $fields) {
                $date = $this->access->date($actor, $context, $event, $occurrence, lock: true);
                abort_unless($this->access->canManage($actor, $context, $date->event), 403);
                abort_unless(self::canPublish($date), 409, 'A ata fica disponível após o término de uma ocorrência realizada.');
                $notice = $subject === null ? null : $date->decisions()->where('public_id', $subject)->lockForUpdate()->firstOrFail();
                $number = $notice ? (int) $fields['version'] + 1 : 1;
                $members = $date->staffParticipations()->whereKey($fields['participants'])->get();
                if ($members->count() !== count($fields['participants'])) {
                    throw ValidationException::withMessages(['participants' => 'Selecione colaboradores da lista desta ocorrência.']);
                }
                $recipients = $members->pluck('user_id')->sort()->values()->all();
                $replay = AnnouncementVersion::where('publication_key', $fields['request_key'])->with('announcement')->first();
                if ($replay) {
                    abort_unless($replay->announcement->meeting_occurrence_id === $date->id
                        && $replay->announcement->public_id === ($subject ?? $fields['request_key']) && $replay->number === $number
                        && $replay->title === $fields['title'] && $replay->body === $fields['body']
                        && $replay->deliveries()->orderBy('user_id')->pluck('user_id')->all() === $recipients,
                        409, 'Este envio já foi registrado. Abra um novo formulário.');

                    return $replay->announcement;
                }

                if ($notice) {
                    $base = $notice->currentVersion()->firstOrFail();
                    abort_unless($base->number + 1 === $number, 409, 'O assunto já tem uma versão mais recente.');
                    if ($base->title === $fields['title'] && $base->body === $fields['body']
                        && $base->deliveries()->orderBy('user_id')->pluck('user_id')->all() === $recipients) {
                        throw ValidationException::withMessages(['title' => 'Altere a decisão ou a lista de destinatários para publicar uma revisão.']);
                    }
                }
                $bindings = $this->access->currentEligibleAssignments($date)->whereKey($members->pluck('assignment_id')->all())
                    ->sharedLock()->get();
                if ($bindings->count() !== $members->count()) {
                    throw ValidationException::withMessages(['participants' => 'Alguns colaboradores deixaram de estar elegíveis. Confira os destinatários.']);
                }
                $contexts = $bindings->mapWithKeys(fn ($binding) => [
                    $binding->user_id => [(new AccessContext($binding->user_id, 'assignment', $binding->id))->key()],
                ])->all();
                $notice ??= $date->decisions()->create([
                    'public_id' => $fields['request_key'], 'region_id' => $date->event->region_id,
                    'published_by' => $actor->id, 'publisher_assignment_id' => $context->id,
                ]);
                $version = $this->publication->queueMeetingDecision($notice, $date, $number, $fields, $contexts);
                AuditTrail::record($subject ? AuditAction::MeetingDecisionRevised : AuditAction::MeetingDecisionPublished,
                    $actor->id, $version->id, $date->event->origin(), $context);

                return $notice;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'A publicação mudou durante o envio. Abra um novo formulário.');
        }
    }
}
