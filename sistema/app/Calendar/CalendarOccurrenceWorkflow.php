<?php

namespace App\Calendar;

use App\Access\AccessContext;
use App\Announcements\Publication;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\CalendarEvent;
use App\Models\CalendarOccurrence;
use App\Models\CalendarOccurrenceChange;
use App\Models\CalendarSetting;
use App\Models\LocalUnit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CalendarOccurrenceWorkflow
{
    public function __construct(private readonly CalendarAccess $access, private readonly Publication $notices) {}

    public function change(User $actor, AccessContext $context, string $eventKey, string $dateKey, string $operation, array $fields): CalendarOccurrenceChange
    {
        return DB::transaction(function () use ($actor, $context, $eventKey, $dateKey, $operation, $fields) {
            $authored = $this->access->authoredEvents($actor, $context)->where('public_id', $eventKey)->published();
            $unitId = $authored->firstOrFail(['local_unit_id'])->local_unit_id;
            if ($unitId !== null) {
                LocalUnit::whereKey($unitId)->lockForUpdate()->firstOrFail();
            }
            $event = $authored->lockForUpdate()->firstOrFail();
            $anchor = $event->occurrences()->where('public_id', $dateKey)->firstOrFail();
            $anchor->setRelation('event', $event);
            $requestKey = $fields['request_key'];
            unset($fields['request_key']);
            $fingerprint = hash('sha256', json_encode([$eventKey, $dateKey, $operation, $fields], JSON_THROW_ON_ERROR));
            $existing = CalendarOccurrenceChange::where('public_id', $requestKey)->first();
            if ($existing) {
                abort_unless($existing->author_id === $actor->id && $existing->assignment_id === $context->id, 404);
                abort_unless(hash_equals($existing->request_fingerprint, $fingerprint), 409, 'Este envio já foi registrado. Abra um novo formulário.');

                return $existing;
            }
            abort_unless($anchor->canChange(), 409, 'Esta data já começou ou foi cancelada.');
            abort_unless((int) $fields['revision'] === ($anchor->revision_id ?? 0), 409, 'A data foi alterada. Reabra o formulário.');
            $cancel = $operation === 'cancel';
            $scope = $cancel ? OccurrenceScope::One : OccurrenceScope::from($fields['scope']);
            $required = ! $cancel && $unitId !== null && CalendarSetting::whereKey($unitId)->where('requires_approval', true)->exists();
            $data = $cancel ? ['reason' => $fields['reason']] : $this->editPlan($event, $anchor, $scope, $fields);
            $instant = now();
            $change = $event->occurrenceChanges()->firstOrCreate(['public_id' => $requestKey], [
                'anchor_occurrence_id' => $anchor->id, 'author_id' => $actor->id, 'assignment_id' => $context->id,
                'request_fingerprint' => $fingerprint, 'operation' => $operation, 'scope' => $scope, 'data' => $data,
                'status' => $required ? CalendarStatus::Pending : CalendarStatus::Published,
                'submitted_at' => $instant, 'published_at' => $required ? null : $instant,
            ]);
            // A key reused concurrently under a different event cannot mutate either series.
            abort_unless($change->wasRecentlyCreated, 409, 'Este envio já foi registrado. Abra um novo formulário.');

            if ($cancel) {
                $anchor->update(['cancellation_id' => $change->id]);
                $anchor->registrations()->whereIn('status', [RegistrationStatus::Confirmed, RegistrationStatus::Waiting])
                    ->update(['status' => RegistrationStatus::Cancelled, 'cancelled_at' => $instant]);
                $this->notices->queueCalendarCancellation($change, $anchor, $actor, $context);
                $action = AuditAction::CalendarOccurrenceCancelled;
            } elseif ($required) {
                $action = AuditAction::CalendarOccurrenceEditSubmitted;
            } else {
                $this->applyEdit($event, $change);
                $action = AuditAction::CalendarOccurrenceEdited;
            }
            AuditTrail::record($action, $actor->id, $change->id, $event->origin(), $context);

            return $change;
        }, 3);
    }

    public function review(User $actor, AccessContext $context, string $key, bool $approve): void
    {
        DB::transaction(function () use ($actor, $context, $key, $approve) {
            $unit = $this->access->reviewUnit($actor, $context);
            abort_unless($unit, 403);
            LocalUnit::whereKey($unit->id)->lockForUpdate()->firstOrFail();
            abort_unless($this->access->reviewUnit($actor, $context)?->id === $unit->id, 403);
            $query = CalendarOccurrenceChange::where('operation', 'edit')
                ->whereRelation('event', 'local_unit_id', $unit->id)->where('public_id', $key);
            $event = CalendarEvent::whereKey((clone $query)->firstOrFail(['event_id'])->event_id)->lockForUpdate()->firstOrFail();
            $change = $query->lockForUpdate()->firstOrFail();
            $status = $approve ? CalendarStatus::Published : CalendarStatus::Rejected;
            if ($change->status !== CalendarStatus::Pending) {
                abort_unless($change->reviewed_at && $change->status === $status, 409, 'A alteração já teve uma decisão.');

                return;
            }
            if ($approve) {
                $this->applyEdit($event, $change);
            }
            $instant = now();
            $change->update(['status' => $status, 'published_at' => $approve ? $instant : null, 'reviewed_at' => $instant,
                'reviewed_by' => $actor->id, 'review_assignment_id' => $context->id]);
            AuditTrail::record($approve ? AuditAction::CalendarOccurrenceEdited : AuditAction::CalendarOccurrenceEditRejected,
                $actor->id, $change->id, $event->origin(), $context);
        }, 3);
    }

    private function editPlan(CalendarEvent $event, CalendarOccurrence $anchor, OccurrenceScope $scope, array $fields): array
    {
        abort_if($event->occurrenceChanges()->where('status', CalendarStatus::Pending)->exists(), 409,
            'A alteração em análise precisa de uma decisão antes de receber outra edição.');
        if ($scope !== OccurrenceScope::One && ! $event->series()->exists()) {
            throw ValidationException::withMessages(['scope' => 'Este evento tem uma única data.']);
        }
        $dates = $this->activeDates($event);
        $targets = $dates->filter(fn (CalendarOccurrence $date) => $date->starts_at->isFuture() && match ($scope) {
            OccurrenceScope::One => $date->id === $anchor->id,
            OccurrenceScope::Following => $date->starts_at >= $anchor->starts_at,
            OccurrenceScope::Series => true,
        });
        abort_if($targets->isEmpty(), 409, 'As datas selecionadas já começaram ou foram canceladas.');
        $schedule = CalendarSchedule::editDates($anchor, $targets, $fields, $event->timezone);
        $this->validateSchedule($dates, $schedule);

        return ['title' => $fields['title'], 'body' => $fields['body'] ?? null, 'location' => $fields['location'] ?? null, 'dates' => $schedule];
    }

    private function activeDates(CalendarEvent $event): Collection
    {
        return $event->occurrences()->whereNull('cancellation_id')->get()->keyBy('id');
    }

    private function applyEdit(CalendarEvent $event, CalendarOccurrenceChange $change): void
    {
        $dates = $this->activeDates($event);
        $schedule = $change->data['dates'];
        foreach ($schedule as $id => $values) {
            $date = $dates->get($id);
            abort_unless($event->status === CalendarStatus::Published && $date?->starts_at->isFuture()
                && $date->revision_id === $values['previous_revision'] && CarbonImmutable::parse($values['starts_at'])->isFuture(),
                409, 'Uma data desta alteração passou ou foi cancelada. Recuse a proposta e prepare uma nova edição.');
        }
        $this->validateSchedule($dates, $schedule);
        foreach ($schedule as $id => $values) {
            $dates[$id]->update(['revision_id' => $change->id, 'starts_at' => $values['starts_at'], 'ends_at' => $values['ends_at']]);
        }
    }

    private function validateSchedule(Collection $dates, array $schedule): void
    {
        CalendarSchedule::withoutOverlaps($dates->map(fn (CalendarOccurrence $date) => $schedule[$date->id] ?? [
            'starts_at' => $date->starts_at->utc()->format('Y-m-d H:i:sP'), 'ends_at' => $date->ends_at->utc()->format('Y-m-d H:i:sP'),
        ])->values()->all());
    }
}
