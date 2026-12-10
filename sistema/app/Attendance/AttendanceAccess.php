<?php

namespace App\Attendance;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Announcements\Audience;
use App\Calendar\CalendarAccess;
use App\Models\AccessAssignment;
use App\Models\CalendarEvent;
use App\Models\CalendarOccurrence;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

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
        $origin = $this->communityEvents($actor, $context)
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

    public function pendingOccurrences(User $actor, AccessContext $context): Builder
    {
        $binding = $this->permissions->resolve($actor, $context);
        abort_unless($binding instanceof AccessAssignment && $binding->classroom_id !== null && $this->canDraft($actor, $context), 403);
        $classroomId = $binding->classroom_id;
        $classroomList = fn (Builder $lists) => $lists->where('classroom_id', $classroomId);
        $eligible = Enrollment::where('classroom_id', $classroomId)
            ->effectiveAt(DB::raw('calendar_occurrences.starts_at'))->selectRaw('1');

        return CalendarOccurrence::whereIn('event_id', $this->communityEvents($actor, $context)->select('id'))
            ->whereNull('cancellation_id')->where('starts_at', '<=', now()->toIso8601String())
            ->whereDoesntHave('attendanceLists', fn (Builder $lists) => $classroomList($lists)->whereNotNull('closed_at'))
            ->where(fn (Builder $dates) => $dates->whereHas('attendanceLists', $classroomList)->orWhereExists($eligible))
            ->withExists(['attendanceLists as has_classroom_list' => $classroomList]);
    }

    private function communityEvents(User $actor, AccessContext $context): Builder
    {
        return $this->calendar->events($context, $this->calendar->scopes($actor, $context))->where('audience', Audience::Community);
    }
}
