<?php

namespace App\Calendar;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Access\DemoAccounts;
use App\Announcements\Audience;
use App\Models\AccessAssignment;
use App\Models\CalendarEvent;
use App\Models\CalendarOccurrence;
use App\Models\CalendarSetting;
use App\Models\Classroom;
use App\Models\GuardianLink;
use App\Models\LocalUnit;
use App\Models\User;
use App\Profiles\StudentProfiles;
use Illuminate\Database\Eloquent\Builder;

final class CalendarAccess
{
    public const VIEW = 'calendar.view';

    public const PUBLISH = 'calendar.publish';

    public const COMPLEMENT = 'calendar.complement';

    public const CONFIGURE = 'calendar.configure';

    public function __construct(private readonly AccessControl $access, private readonly StudentProfiles $students) {}

    /** @return array<string, CalendarScope> */
    public function scopes(User $actor, AccessContext $context, string $ability = self::VIEW): array
    {
        abort_unless($this->access->permits($actor, $context, $ability), 403);
        $binding = $this->access->resolve($actor, $context);
        $scopes = [];
        if ($binding instanceof GuardianLink) {
            $classes = $this->students->classrooms($actor, $context, $binding->dependent, $binding);
        } else {
            if ($binding->scope === 'global') {
                return ['global' => new CalendarScope];
            }
            if ($binding->scope === 'region') {
                $scopes['region:'.$binding->region_id] = new CalendarScope($binding->region->name, $binding->region->timezone, $binding->region_id);
            }
            if ($binding->scope !== 'classroom') {
                foreach ($this->access->query($actor, $context, LocalUnit::class)->with('region')->orderBy('name')->orderBy('id')->get() as $unit) {
                    $scopes['unit:'.$unit->id] = new CalendarScope($unit->name, $unit->region->timezone, $unit->region_id, $unit->id);
                }
            }
            if ($ability === self::PUBLISH && $binding->role === 'secretary') {
                return $scopes;
            }
            $classes = $this->access->query($actor, $context, Classroom::class);
        }
        foreach ($classes->with(['region', 'localUnit', 'offering'])->orderBy('name')->orderBy('id')->get() as $classroom) {
            $scopes['classroom:'.$classroom->id] = new CalendarScope(
                $classroom->name.' · '.$classroom->localUnit->name.' · '.$classroom->offering->name,
                $classroom->region->timezone, $classroom->region_id, $classroom->local_unit_id, $classroom->id,
            );
        }

        return $scopes;
    }

    public function events(AccessContext $context, array $scopes, ?CalendarScope $descendantsOf = null): Builder
    {
        $keys = array_unique(array_merge(...array_map(fn (CalendarScope $scope) => $scope->ancestors(), array_values($scopes))));
        $audience = $context->kind === 'family' ? Audience::Families : Audience::Staff;
        $events = CalendarEvent::published()->whereIn('audience', [Audience::Community->value, $audience->value]);
        $classroomIds = array_filter(array_column($scopes, 'classroomId'));
        if ($classroomIds !== [] && count($classroomIds) === count($scopes)) {
            $events->where(fn (Builder $visible) => $visible->whereDoesntHave('recipientClassrooms')
                ->orWhereHas('recipientClassrooms', fn (Builder $classrooms) => $classrooms->whereKey($classroomIds)));
        }

        if ($context->kind !== 'assignment' || $descendantsOf === null || $descendantsOf->classroomId !== null) {
            return $events->whereIn('scope_key', $keys);
        }

        return $events->where(function (Builder $origins) use ($keys, $descendantsOf): void {
            $origins->whereIn('scope_key', $keys);
            match (true) {
                $descendantsOf->unitId !== null => $origins->orWhere('local_unit_id', $descendantsOf->unitId),
                $descendantsOf->regionId !== null => $origins->orWhere('region_id', $descendantsOf->regionId),
                default => $origins->orWhereNotNull('region_id'),
            };
        });
    }

    public function occurrences(AccessContext $context, array $scopes, ?CalendarScope $descendantsOf = null): Builder
    {
        return CalendarOccurrence::whereIn('event_id', $this->events($context, $scopes, $descendantsOf)->select('id'));
    }

    public function authoredEvents(User $actor, AccessContext $context): Builder
    {
        return CalendarEvent::whereIn('scope_key', array_keys($this->scopes($actor, $context, self::PUBLISH)))
            ->where('author_id', $actor->id)->where('assignment_id', $context->id);
    }

    public function complementUnit(User $actor, AccessContext $context): LocalUnit
    {
        abort_unless($this->access->permits($actor, $context, self::COMPLEMENT), 403);

        return $this->access->resolve($actor, $context)->localUnit;
    }

    public function inheritedEvents(LocalUnit $unit): Builder
    {
        return CalendarEvent::published()->whereIn('scope_key', ['global', 'region:'.$unit->region_id]);
    }

    public function configurableUnits(User $actor, AccessContext $context): Builder
    {
        abort_unless($this->access->permits($actor, $context, self::CONFIGURE), 403);

        return $this->access->query($actor, $context, LocalUnit::class);
    }

    public function approvers(LocalUnit $unit): Builder
    {
        return AccessAssignment::inEffect()->where('local_unit_id', $unit->id)->where('scope', 'unit')->where('role', 'local_director')
            ->whereHas('user', fn (Builder $user) => $user->where('is_active', true)->where(fn (Builder $account) => $account
                ->whereIn('demo_code', array_keys(DemoAccounts::NAMES))
                ->orWhere(fn (Builder $native) => $native->whereNull('demo_code')->withAccessEmail())))
            ->with('user:id,name')->orderBy('id');
    }

    public function reviewUnit(User $actor, AccessContext $context): ?LocalUnit
    {
        $binding = $this->access->resolve($actor, $context);
        if ($binding instanceof AccessAssignment && $binding->role === 'local_director' && $binding->scope === 'unit'
            && CalendarSetting::whereKey($binding->local_unit_id)->where('approver_assignment_id', $binding->id)->exists()) {
            return $binding->localUnit;
        }

        return null;
    }
}
