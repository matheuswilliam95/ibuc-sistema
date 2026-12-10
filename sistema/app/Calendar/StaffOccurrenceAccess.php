<?php

namespace App\Calendar;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Announcements\Audience;
use App\Announcements\AudienceResolver;
use App\Models\AccessAssignment;
use App\Models\CalendarEvent;
use App\Models\CalendarOccurrence;
use App\Models\StaffParticipation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class StaffOccurrenceAccess
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly CalendarAccess $calendar,
        private readonly AudienceResolver $audience,
    ) {}

    public function date(User $actor, AccessContext $context, string $event, string $occurrence, bool $lock = false): CalendarOccurrence
    {
        abort_unless($context->kind === 'assignment', 403);
        $scopes = $this->calendar->scopes($actor, $context);
        $origin = $this->calendar->events($context, $scopes)->whereNotNull('region_id')->where('public_id', $event)
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->firstOrFail();
        $date = $origin->occurrences()->where('public_id', $occurrence)
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->firstOrFail();
        $date->setRelation('event', $origin);

        return $date;
    }

    public function canManage(User $actor, AccessContext $context, CalendarEvent $event): bool
    {
        return $context->kind === 'assignment' && $event->region_id !== null && $event->audience !== Audience::Families
            && $event->author_id === $actor->id && $event->assignment_id === $context->id
            && $this->access->permits($actor, $context, CalendarAccess::PUBLISH);
    }

    public function personalParticipation(User $actor, AccessContext $context, CalendarOccurrence $date): ?StaffParticipation
    {
        if ($context->kind !== 'assignment' || $date->event->region_id === null || $date->event->audience === Audience::Families) {
            return null;
        }

        return $date->staffParticipations()->where('user_id', $actor->id)->where('assignment_id', $context->id)->first();
    }

    public function canRegister(User $actor, AccessContext $context, CalendarOccurrence $date): bool
    {
        return $context->kind === 'assignment' && $date->event->region_id !== null && $date->event->audience !== Audience::Families
            && $date->staff_registration_enabled && $date->acceptsRegistration()
            && $this->currentEligibleAssignments($date)->whereKey($context->id)->where('user_id', $actor->id)->exists()
            && ! $date->staffParticipations()->where('user_id', $actor->id)->exists();
    }

    public function assignmentsAtOccurrence(CalendarOccurrence $date): Builder
    {
        $event = $date->event;
        $start = $date->starts_at->toIso8601String();

        return AccessAssignment::where('region_id', $event->region_id)->whereNotNull('region_id')
            ->when($event->local_unit_id, fn (Builder $query, int $id) => $query->where('local_unit_id', $id))
            ->when($event->classroom_id, fn (Builder $query, int $id) => $query->where('classroom_id', $id))
            ->whereIn('status', ['active', 'revoked'])->where('approved_at', '<=', $start)->where('starts_at', '<=', $start)
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $start))
            ->where(fn (Builder $query) => $query->whereNull('revoked_at')->orWhere('revoked_at', '>', $start));
    }

    public function currentEligibleAssignments(CalendarOccurrence $date): Builder
    {
        return $this->assignmentsAtOccurrence($date)->inEffect()->whereHas('user', $this->audience->activeAccounts(...));
    }

    public function eligibleParticipants(CalendarOccurrence $date): Builder
    {
        return $date->staffParticipations()->getQuery()
            ->whereIn('assignment_id', $this->currentEligibleAssignments($date)->select('access_assignments.id'));
    }
}
