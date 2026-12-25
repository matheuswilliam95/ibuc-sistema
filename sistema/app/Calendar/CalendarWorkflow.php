<?php

namespace App\Calendar;

use App\Access\AccessContext;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\CalendarComplement;
use App\Models\CalendarEvent;
use App\Models\CalendarPublication;
use App\Models\CalendarSetting;
use App\Models\Classroom;
use App\Models\LocalUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CalendarWorkflow
{
    public function __construct(private readonly CalendarAccess $access) {}

    public function submitEvent(User $actor, AccessContext $context, array $fields): CalendarEvent
    {
        return DB::transaction(function () use ($actor, $context, $fields) {
            $scope = $this->access->scopes($actor, $context, CalendarAccess::PUBLISH)[$fields['origin_scope']] ?? null;
            abort_unless($scope, 404);
            $starts = CalendarTime::instant($fields['starts_at'], $fields['timezone'], 'starts_at');
            $ends = CalendarTime::instant($fields['ends_at'], $fields['timezone'], 'ends_at');
            if ($ends <= $starts) {
                throw ValidationException::withMessages(['ends_at' => 'O fim precisa ser depois do início.']);
            }
            $unit = $scope->unitId === null ? null : LocalUnit::whereKey($scope->unitId)->lockForUpdate()->firstOrFail();
            $recipients = [];
            if (($fields['recipient_scope'] ?? null) === 'classrooms') {
                abort_unless($unit && $scope->classroomId === null, 404);
                $selected = $fields['recipient_classroom_ids'] ?? [];
                $recipients = Classroom::where('local_unit_id', $unit->id)->whereKey($selected)->orderBy('id')->pluck('id')->all();
                if ($recipients === [] || count($recipients) !== count($selected)) {
                    throw ValidationException::withMessages(['recipient_classroom_ids' => 'Selecione turmas do núcleo da agenda de origem.']);
                }
            }
            $data = $scope->columns() + [
                'title' => $fields['title'], 'body' => $fields['body'] ?? null, 'location' => $fields['location'] ?? null,
                'audience' => $fields['audience'], 'mandatory' => (bool) $fields['mandatory'], 'timezone' => $fields['timezone'],
                'starts_at' => $starts->format('Y-m-d H:i:sP'), 'ends_at' => $ends->format('Y-m-d H:i:sP'),
            ];

            $frequency = SeriesFrequency::from($fields['frequency'] ?? SeriesFrequency::Once->value);
            $count = $frequency === SeriesFrequency::Once ? 1 : (int) $fields['occurrence_count'];
            $repeat = $count === 1 ? [] : ['frequency' => $frequency->value, 'occurrence_count' => $count];
            $fingerprint = $recipients === [] ? $repeat : $repeat + ['recipient_classroom_ids' => $recipients];
            $event = $this->submit(CalendarEvent::query(), $actor, $context, $fields['request_key'], $data, $unit,
                AuditAction::CalendarEventSubmitted, $fingerprint);
            if ($event->wasRecentlyCreated) {
                if ($recipients !== []) {
                    $event->recipientClassrooms()->attach($recipients, ['event_scope_key' => $event->scope_key,
                        'local_unit_id' => $event->local_unit_id, 'region_id' => $event->region_id]);
                }
                CalendarSchedule::createOccurrences($event, $frequency, $count, $fields);
            }

            return $event;
        }, 3);
    }

    public function submitComplement(User $actor, AccessContext $context, string $eventId, array $fields): CalendarComplement
    {
        return DB::transaction(function () use ($actor, $context, $eventId, $fields) {
            $assignedUnit = $this->access->complementUnit($actor, $context);
            $unit = LocalUnit::whereKey($assignedUnit->id)->lockForUpdate()->firstOrFail();
            $event = $this->access->inheritedEvents($unit)->where('public_id', $eventId)->firstOrFail();
            $complements = $event->complements()->where('local_unit_id', $unit->id);
            $data = ['event_id' => $event->id, 'event_scope_key' => $event->scope_key, 'local_unit_id' => $unit->id,
                'region_id' => $unit->region_id, 'body' => $fields['body']];
            $version = (clone $complements)->where('public_id', $fields['request_key'])->value('version');
            if ($version === null) {
                abort_if((clone $complements)->where('status', CalendarStatus::Pending->value)->exists(), 409,
                    'A orientação em análise precisa de uma decisão antes de receber nova versão.');
                $version = (int) $complements->max('version') + 1;
            }

            return $this->submit(CalendarComplement::query(), $actor, $context, $fields['request_key'], $data + ['version' => $version],
                $unit, AuditAction::CalendarComplementSubmitted);
        }, 3);
    }

    public function configure(User $actor, AccessContext $context, int $unitId, bool $required, ?int $approver): void
    {
        DB::transaction(function () use ($actor, $context, $unitId, $required, $approver) {
            $unit = $this->access->configurableUnits($actor, $context)->whereKey($unitId)->lockForUpdate()->firstOrFail();
            $setting = CalendarSetting::firstOrNew(['local_unit_id' => $unit->id]);
            if ($required || $approver !== null) {
                if ($approver === null || ! $this->access->approvers($unit)->whereKey($approver)->exists()) {
                    throw ValidationException::withMessages(['approver_assignment_id' => 'Escolha uma direção local com atribuição vigente neste núcleo.']);
                }
                $setting->approver_assignment_id = $approver;
            }
            $setting->requires_approval = $required;
            if ($setting->isDirty()) {
                $setting->save();
                AuditTrail::record(AuditAction::CalendarPastoralConfigured, $actor->id, $unit->id, $unit, $context);
            }
        }, 3);
    }

    public function review(User $actor, AccessContext $context, string $kind, string $key, bool $approve): void
    {
        DB::transaction(function () use ($actor, $context, $kind, $key, $approve) {
            $unit = $this->access->reviewUnit($actor, $context);
            abort_unless($unit, 403);
            $unit = LocalUnit::whereKey($unit->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->access->reviewUnit($actor, $context)?->id === $unit->id, 403);
            $query = match ($kind) {
                'evento' => CalendarEvent::query(),
                'orientacao' => CalendarComplement::query(),
            };
            $record = $query->where('local_unit_id', $unit->id)->where('public_id', $key)->lockForUpdate()->firstOrFail();
            $decision = $approve ? CalendarStatus::Published : CalendarStatus::Rejected;
            if ($record->status !== CalendarStatus::Pending) {
                abort_unless($record->reviewed_at && $record->status === $decision, 409, 'A publicação já teve uma decisão.');

                return;
            }
            $instant = now();
            $record->update(['status' => $decision, 'published_at' => $approve ? $instant : null, 'reviewed_at' => $instant,
                'reviewed_by' => $actor->id, 'review_assignment_id' => $context->id]);
            $action = $record instanceof CalendarEvent
                ? ($approve ? AuditAction::CalendarEventApproved : AuditAction::CalendarEventRejected)
                : ($approve ? AuditAction::CalendarComplementApproved : AuditAction::CalendarComplementRejected);
            AuditTrail::record($action, $actor->id, $record->id, $record instanceof CalendarEvent ? $record->origin() : $unit, $context);
        }, 3);
    }

    private function submit(
        Builder $query,
        User $actor,
        AccessContext $context,
        string $key,
        array $data,
        ?LocalUnit $unit,
        AuditAction $action,
        array $fingerprintFields = [],
    ): CalendarPublication {
        $fingerprint = hash('sha256', json_encode($data + $fingerprintFields, JSON_THROW_ON_ERROR));
        $required = $unit && CalendarSetting::whereKey($unit->id)->where('requires_approval', true)->exists();
        $instant = now();
        $record = $query->firstOrCreate(['public_id' => $key], $data + [
            'request_fingerprint' => $fingerprint, 'author_id' => $actor->id, 'assignment_id' => $context->id,
            'status' => $required ? CalendarStatus::Pending : CalendarStatus::Published,
            'submitted_at' => $instant, 'published_at' => $required ? null : $instant,
        ]);
        abort_unless($record->author_id === $actor->id && $record->assignment_id === $context->id, 404);
        abort_unless(hash_equals($record->request_fingerprint, $fingerprint), 409, 'Este envio já foi registrado. Abra um novo formulário para publicar outro conteúdo.');
        if ($record->wasRecentlyCreated) {
            AuditTrail::record($action, $actor->id, $record->id, $record instanceof CalendarEvent ? $record->origin() : $unit, $context);
        }

        return $record;
    }
}
