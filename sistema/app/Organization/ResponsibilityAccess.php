<?php

namespace App\Organization;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Models\AccessAssignment;
use App\Models\LocalUnit;
use App\Models\UnitResponsibility;
use App\Models\UnitResponsibilityMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class ResponsibilityAccess
{
    public function __construct(private readonly AccessControl $access) {}

    public function canView(AccessAssignment $binding, LocalUnit $unit): bool
    {
        return $binding->region_id === $unit->region_id
            && ($binding->local_unit_id === null || $binding->local_unit_id === $unit->id)
            && (in_array($binding->role, ['regional_director', 'local_director', 'coordinator'], true)
                || UnitResponsibilityMember::where('user_id', $binding->user_id)->where('local_unit_id', $unit->id)->exists());
    }

    public function managementAreas(User $actor, AccessAssignment $binding): array
    {
        if ($actor->demo_code !== null || ! $actor->hasAccessEmail()) {
            return [];
        }

        return array_values(array_filter(ResponsibilityArea::cases(), fn (ResponsibilityArea $area) => $area->canManage($binding)));
    }

    public function unit(AccessAssignment $binding, int $id): LocalUnit
    {
        abort_unless($binding->region_id, 403);

        return LocalUnit::where('region_id', $binding->region_id)
            ->when($binding->local_unit_id, fn (Builder $query, int $unit) => $query->whereKey($unit))->findOrFail($id);
    }

    public function manage(User $actor, AccessContext $context, int $unitId, ResponsibilityArea $area): LocalUnit
    {
        [$unit, $areas] = $this->managedUnit($actor, $context, $unitId);
        abort_unless(in_array($area, $areas, true), 403);

        return $unit;
    }

    public function managedUnit(User $actor, AccessContext $context, int $unitId): array
    {
        $binding = $this->access->resolve($actor, $context);
        abort_unless($binding instanceof AccessAssignment, 403);
        $areas = $this->managementAreas($actor, $binding);
        abort_if($areas === [], 403);

        return [$this->unit($binding, $unitId), $areas];
    }

    public function visible(AccessAssignment $binding, LocalUnit $unit): Builder
    {
        abort_unless($this->canView($binding, $unit), 403);

        return $this->visibleInContext($binding)->where('local_unit_id', $unit->id);
    }

    public function visibleInContext(AccessAssignment $binding): Builder
    {
        $query = UnitResponsibility::where('region_id', $binding->region_id)
            ->when($binding->local_unit_id, fn (Builder $unit) => $unit->where('local_unit_id', $binding->local_unit_id));
        if (in_array($binding->role, ['regional_director', 'local_director'], true)) {
            return $query;
        }

        return $query->where(function (Builder $visible) use ($binding) {
            $visible->whereHas('members', fn (Builder $members) => $members->where('user_id', $binding->user_id));
            if ($binding->role === 'coordinator') {
                $visible->orWhere(fn (Builder $pedagogical) => $pedagogical->where('area', ResponsibilityArea::Teachers->value)
                    ->inEffect()->whereHas('classrooms', fn (Builder $classes) => $classes->whereKey($binding->classroom_id)));
            }
        });
    }

    public function knownAccounts(LocalUnit $unit, User $actor, ?UnitResponsibility $previous = null): Builder
    {
        return User::where('is_active', true)->whereNull('demo_code')->withAccessEmail()
            ->whereKeyNot($actor->id)->where(function (Builder $known) use ($unit, $previous) {
                $known->whereIn('id', AccessAssignment::inEffect()->where('local_unit_id', $unit->id)->select('user_id'));
                $known->orWhere(fn (Builder $pilot) => $pilot->whereNotNull('pilot_provisioned_by')->where('pilot_local_unit_id', $unit->id));
                if ($previous) {
                    $known->orWhereIn('id', $previous->members()->select('user_id')->reorder());
                }
            });
    }
}
