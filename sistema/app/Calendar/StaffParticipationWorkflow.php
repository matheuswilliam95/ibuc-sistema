<?php

namespace App\Calendar;

use App\Access\AccessContext;
use App\Attendance\AttendanceStatus;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\AccessAssignment;
use App\Models\CalendarOccurrence;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

final class StaffParticipationWorkflow
{
    public function __construct(private readonly StaffOccurrenceAccess $access) {}

    public function configure(User $actor, AccessContext $context, string $event, string $occurrence, bool $enabled): void
    {
        $this->manage($actor, $context, $event, $occurrence, function (CalendarOccurrence $date) use ($actor, $context, $enabled) {
            abort_unless($date->acceptsRegistration(), 409, 'As inscrições da equipe são configuradas antes do início.');
            if ($date->staff_registration_enabled !== $enabled) {
                $date->update(['staff_registration_enabled' => $enabled]);
                AuditTrail::record(AuditAction::StaffRegistrationConfigured, $actor->id, $date->id, $date->event->origin(), $context);
            }
        });
    }

    public function invite(User $actor, AccessContext $context, string $event, string $occurrence, int $assignment): void
    {
        $this->manage($actor, $context, $event, $occurrence, function (CalendarOccurrence $date) use ($actor, $context, $assignment) {
            abort_unless($date->acceptsRegistration(), 409, 'As convocações são registradas antes do início.');
            $binding = $this->access->currentEligibleAssignments($date)->sharedLock()->findOrFail($assignment);
            $this->join($date, $binding, 'invitation', $actor, $context);
        });
    }

    public function register(User $actor, AccessContext $context, string $event, string $occurrence): void
    {
        DB::transaction(function () use ($actor, $context, $event, $occurrence) {
            $date = $this->access->date($actor, $context, $event, $occurrence, lock: true);
            abort_unless($date->allowsAttendance(), 409, 'Esta ocorrência está cancelada.');
            if ($this->access->personalParticipation($actor, $context, $date)) {
                return;
            }
            abort_unless($date->staff_registration_enabled && $date->acceptsRegistration(), 409, 'As inscrições da equipe estão fechadas.');
            $binding = $this->access->currentEligibleAssignments($date)->where('user_id', $actor->id)
                ->sharedLock()->findOrFail($context->id);
            $this->join($date, $binding, 'registration', $actor, $context);
        }, 3);
    }

    public function recordAttendance(User $actor, AccessContext $context, string $event, string $occurrence, array $rows): void
    {
        $this->manage($actor, $context, $event, $occurrence, function (CalendarOccurrence $date) use ($actor, $context, $rows) {
            abort_unless($date->canTakeAttendance(), 409, 'A presença pode ser lançada a partir do início da ocorrência.');
            $members = $date->staffParticipations()->whereKey(array_keys($rows))->get()->keyBy('id');
            abort_unless($members->count() === count($rows), 404);
            $eligible = $this->access->assignmentsAtOccurrence($date)->whereKey($members->pluck('assignment_id')->all())
                ->sharedLock()->pluck('id')->all();
            abort_if($members->pluck('assignment_id')->diff($eligible)->isNotEmpty(), 409, 'A lista mudou. Atualize as atribuições elegíveis.');

            foreach ($rows as $id => $fields) {
                $member = $members[$id];
                $status = AttendanceStatus::from($fields['status']);
                if ($member->status === $status) {
                    continue;
                }
                abort_unless($member->version === (int) $fields['version'], 409, 'O registro mudou. Confira a presença atual antes de salvar.');
                abort_if($status === AttendanceStatus::Unmarked, 409, 'Escolha uma marcação de presença ou falta.');
                $member->update(['status' => $status, 'version' => $member->version + 1,
                    'recorded_by' => $actor->id, 'recorded_at' => now()]);
                AuditTrail::record(AuditAction::StaffAttendanceRecorded, $actor->id, $member->id, $date->event->origin(), $context);
            }
        });
    }

    private function join(CalendarOccurrence $date, AccessAssignment $member, string $source, User $actor, AccessContext $context): void
    {
        $enrollment = $date->staffParticipations()->firstOrCreate(['user_id' => $member->user_id], [
            'assignment_id' => $member->id, 'source' => $source, 'joined_by' => $actor->id, 'joined_at' => now(),
        ]);
        abort_unless($enrollment->assignment_id === $member->id, 409, 'Já existe uma participação vinculada a outro contexto deste colaborador.');
        if ($enrollment->wasRecentlyCreated) {
            AuditTrail::record(AuditAction::StaffParticipationRecorded, $actor->id, $enrollment->id, $date->event->origin(), $context);
        }
    }

    private function manage(User $actor, AccessContext $context, string $event, string $occurrence, Closure $operation): void
    {
        DB::transaction(function () use ($actor, $context, $event, $occurrence, $operation) {
            $date = $this->access->date($actor, $context, $event, $occurrence, lock: true);
            abort_unless($this->access->canManage($actor, $context, $date->event), 403);
            $operation($date);
        }, 3);
    }
}
