<?php

namespace App\Attendance;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Announcements\Audience;
use App\Calendar\CalendarAccess;
use App\Models\CalendarEvent;
use App\Models\CalendarOccurrence;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class AttendanceAccess
{
    public function __construct(private readonly AccessControl $permissions, private readonly CalendarAccess $calendar) {}

    public function canView(User $actor, AccessContext $context): bool
    {
        return $context->kind === 'assignment' && ($this->canDraft($actor, $context)
            || $this->permissions->permits($actor, $context, 'attendance.view'));
    }

    public function canDraft(User $actor, AccessContext $context): bool
    {
        return $context->kind === 'assignment' && ($this->canManage($actor, $context)
            || $this->permissions->permits($actor, $context, 'attendance.draft'));
    }

    public function canManage(User $actor, AccessContext $context): bool
    {
        return $context->kind === 'assignment' && $this->permissions->permits($actor, $context, 'attendance.manage');
    }

    public function date(User $actor, AccessContext $context, string $event, string $occurrence, bool $lock = false): CalendarOccurrence
    {
        abort_unless($this->canView($actor, $context), 403);
        $scopes = $this->calendar->scopes($actor, $context);
        $origin = $this->calendar->events($context, $scopes)->where('audience', Audience::Community)
            ->where('public_id', $event)->when($lock, fn (Builder $query) => $query->lockForUpdate())->firstOrFail();
        $date = $origin->occurrences()->where('public_id', $occurrence)
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->firstOrFail();
        $date->setRelation('event', $origin);

        return $date;
    }

    public function classrooms(User $actor, AccessContext $context, CalendarEvent $event): Builder
    {
        return $this->permissions->query($actor, $context, Classroom::class)
            ->when($event->region_id, fn (Builder $classrooms, int $id) => $classrooms->where('region_id', $id))
            ->when($event->local_unit_id, fn (Builder $classrooms, int $id) => $classrooms->where('local_unit_id', $id))
            ->when($event->classroom_id, fn (Builder $classrooms, int $id) => $classrooms->whereKey($id));
    }

    public function eligibleEnrollments(CalendarOccurrence $date, Classroom $classroom): Builder
    {
        return Enrollment::where('classroom_id', $classroom->id)->effectiveAt($date->starts_at);
    }
}
