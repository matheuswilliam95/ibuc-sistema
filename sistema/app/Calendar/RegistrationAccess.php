<?php

namespace App\Calendar;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Announcements\Audience;
use App\Models\AccessAssignment;
use App\Models\CalendarEvent;
use App\Models\CalendarOccurrence;
use App\Models\Classroom;
use App\Models\EventRegistration;
use App\Models\EventRegistrationDelegation;
use App\Models\GuardianLink;
use App\Models\Person;
use App\Models\User;
use App\Profiles\StudentProfiles;
use App\Representation\FamilyPower;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class RegistrationAccess
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly CalendarAccess $calendar,
        private readonly StudentProfiles $students,
    ) {}

    public function guardian(User $actor, AccessContext $context, bool $enroll = true): GuardianLink
    {
        $link = $this->access->resolve($actor, $context);
        abort_unless($link instanceof GuardianLink && $link->allows(FamilyPower::View)
            && (! $enroll || $link->allows(FamilyPower::Enroll)), 403);

        return $link;
    }

    /** @return array{EventRegistrationDelegation, GuardianLink} */
    public function delegated(User $actor, CalendarOccurrence $date, string $key): array
    {
        abort_unless(config('calendar.delegated_registration_enabled'), 403);
        $account = User::whereKey($actor->id)->where('is_active', true)->whereNull('demo_code')
            ->whereNotNull('email_verified_at')->whereNotNull('person_id')
            ->when(DB::transactionLevel() > 0, fn (Builder $query) => $query->sharedLock())->first();
        abort_unless($account, 403);
        $grant = EventRegistrationDelegation::inEffect()->where('public_id', $key)
            ->where('occurrence_id', $date->id)->where('delegate_user_id', $account->id)->where('dependent_person_id', $account->person_id)
            ->when(DB::transactionLevel() > 0, fn (Builder $query) => $query->sharedLock())->first();
        abort_unless($grant, 403);
        $guardian = GuardianLink::inEffect()->withPower(FamilyPower::View)->withPower(FamilyPower::Enroll)
            ->whereKey($grant->guardian_link_id)->where('dependent_person_id', $grant->dependent_person_id)
            ->when(DB::transactionLevel() > 0, fn (Builder $query) => $query->sharedLock())->first();
        abort_unless($guardian, 403);

        return [$grant, $guardian];
    }

    public function classrooms(CalendarEvent $event, GuardianLink $guardian): Builder
    {
        abort_if($event->audience === Audience::Staff, 404);

        return $this->students->familyClassrooms($guardian)
            ->when($event->region_id, fn (Builder $query, int $region) => $query->where('region_id', $region))
            ->when($event->local_unit_id, fn (Builder $query, int $unit) => $query->where('local_unit_id', $unit))
            ->when($event->classroom_id, fn (Builder $query, int $classroom) => $query->whereKey($classroom));
    }

    public function history(GuardianLink $guardian): Builder
    {
        $unit = $guardian->representationRequest?->registrationRequest->invitation->local_unit_id;

        return EventRegistration::where('dependent_person_id', $guardian->dependent_person_id)
            ->when($unit, fn (Builder $query, int $id) => $query->where('local_unit_id', $id));
    }

    public function canViewRoster(User $actor, AccessContext $context, CalendarEvent $event): bool
    {
        if ($context->kind !== 'assignment') {
            return false;
        }
        if ($event->author_id === $actor->id && $event->assignment_id === $context->id
            && $this->access->permits($actor, $context, CalendarAccess::PUBLISH)) {
            return $this->calendar->authoredEvents($actor, $context)->whereKey($event->id)->exists();
        }

        return $this->access->permits($actor, $context, 'students.view')
            && $this->calendar->events($context, $this->calendar->scopes($actor, $context))->whereKey($event->id)->exists();
    }

    public function nominalRoster(User $actor, AccessContext $context, CalendarOccurrence $date, AccessAssignment $binding): ?Builder
    {
        if ($binding->scope === 'global' || ! $this->access->permits($actor, $context, 'students.view')) {
            return null;
        }
        $classes = $this->access->query($actor, $context, Classroom::class)->select('classrooms.id');
        $people = $this->access->query($actor, $context, Person::class)->select('people.id');

        return $date->registrations()->getQuery()->whereIn('classroom_id', $classes)->whereIn('dependent_person_id', $people);
    }
}
