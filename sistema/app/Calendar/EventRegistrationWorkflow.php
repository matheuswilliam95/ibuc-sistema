<?php

namespace App\Calendar;

use App\Access\AccessContext;
use App\Announcements\Audience;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\CalendarEvent;
use App\Models\CalendarOccurrence;
use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EventRegistrationWorkflow
{
    public function __construct(private readonly CalendarAccess $calendar, private readonly RegistrationAccess $access) {}

    public function configure(User $actor, AccessContext $context, string $event, string $occurrence, array $fields): void
    {
        DB::transaction(function () use ($actor, $context, $event, $occurrence, $fields) {
            $date = $this->lockedDate($this->calendar->authoredEvents($actor, $context)->published(), $event, $occurrence);
            abort_unless($date->canChange() && $date->event->audience !== Audience::Staff, 409, 'Esta data está indisponível para configurar inscrições.');
            $timezone = $date->event->timezone;
            $opens = CalendarTime::instant($fields['opens_at'], $timezone, 'opens_at');
            $closes = CalendarTime::instant($fields['closes_at'], $timezone, 'closes_at');
            if ($closes <= $opens || $closes > $date->starts_at) {
                throw ValidationException::withMessages(['closes_at' => 'Encerre depois da abertura e até o início do evento.']);
            }
            $confirmed = $date->registrations()->where('status', RegistrationStatus::Confirmed)->count();
            $capacity = (int) $fields['capacity'];
            if ($capacity < $confirmed) {
                throw ValidationException::withMessages(['capacity' => 'Mantenha pelo menos o total de vagas já confirmadas.']);
            }
            $window = $date->registrationWindow()->firstOrNew();
            $window->fill([
                'capacity' => $capacity, 'opens_at' => $opens->format('Y-m-d H:i:sP'), 'closes_at' => $closes->format('Y-m-d H:i:sP'),
            ]);
            if ($window->isDirty()) {
                $window->save();
                AuditTrail::record(AuditAction::EventRegistrationConfigured, $actor->id, $date->id, $date->event->origin(), $context);
            }
            if ($capacity > $confirmed) {
                $waiting = $date->registrations()->where('status', RegistrationStatus::Waiting)->oldest('id')->limit($capacity - $confirmed)->get();
                foreach ($waiting as $registration) {
                    $registration->update(['status' => RegistrationStatus::Confirmed, 'confirmed_at' => now()]);
                    AuditTrail::record(AuditAction::EventRegistrationPromoted, $actor->id, $registration->id, $date->event->origin(), $context);
                }
            }
        }, 3);
    }

    public function register(
        User $actor,
        ?AccessContext $context,
        string $event,
        string $occurrence,
        array $fields,
        ?string $delegation = null,
    ): EventRegistration {
        return DB::transaction(function () use ($actor, $context, $event, $occurrence, $fields, $delegation) {
            $date = $this->lockedDate(CalendarEvent::published(), $event, $occurrence);
            if ($delegation !== null) {
                [$grant, $guardian] = $this->access->delegated($actor, $date, $delegation);
            } else {
                abort_unless($context, 403);
                $guardian = $this->access->guardian($actor, $context);
                $grant = null;
            }
            $classrooms = $this->access->classrooms($date->event, $guardian);
            abort_unless((clone $classrooms)->exists(), 404);
            $existing = $date->registrations()->where('dependent_person_id', $guardian->dependent_person_id)->first();
            if ($existing) {
                return $existing;
            }
            abort_unless($date->registrationWindow?->isOpenFor($date), 409, 'O período de inscrição desta data está fechado.');
            abort_unless((int) $fields['occurrence_version'] === ($date->revision_id ?? 0), 409, 'A programação mudou. Confira a data e abra a inscrição novamente.');
            if (isset($fields['classroom_id'])) {
                $classroom = $classrooms->findOrFail($fields['classroom_id']);
            } else {
                $available = $classrooms->limit(2)->get();
                if ($available->count() !== 1) {
                    throw ValidationException::withMessages(['classroom_id' => 'Selecione a turma do participante.']);
                }
                $classroom = $available->first();
            }

            $confirmed = $date->registrations()->where('status', RegistrationStatus::Confirmed)->count() < $date->registrationWindow->capacity;
            $instant = now();
            $registration = $date->registrations()->create([
                'dependent_person_id' => $guardian->dependent_person_id, 'guardian_link_id' => $guardian->id,
                'submitted_by' => $actor->id, 'delegation_id' => $grant?->id, 'classroom_id' => $classroom->id,
                'local_unit_id' => $classroom->local_unit_id, 'region_id' => $classroom->region_id,
                'status' => $confirmed ? RegistrationStatus::Confirmed : RegistrationStatus::Waiting, 'submitted_at' => $instant,
                'confirmed_at' => $confirmed ? $instant : null,
            ]);
            AuditTrail::record(AuditAction::EventRegistrationSubmitted, $actor->id, $registration->id, $classroom, $context);

            return $registration;
        }, 3);
    }

    private function lockedDate(Builder $events, string $event, string $occurrence): CalendarOccurrence
    {
        // The calendar edits and cancels occurrences under the same event lock.
        $origin = $events->where('public_id', $event)->lockForUpdate()->firstOrFail();
        $date = $origin->occurrences()->where('public_id', $occurrence)->lockForUpdate()->firstOrFail();
        $date->setRelation('event', $origin);

        return $date;
    }
}
