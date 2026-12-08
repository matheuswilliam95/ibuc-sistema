<?php

namespace App\Queries;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Models\Classroom;
use App\Models\LocalUnit;
use App\Models\Region;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

final class ClassroomDirectory
{
    public function search(User $actor, AccessContext $context, Region $region, ?int $unitId = null, string $term = ''): Collection
    {
        $access = app(AccessControl::class);
        $access->query($actor, $context, Region::class)->findOrFail($region->id);
        if ($unitId !== null) {
            $access->query($actor, $context, LocalUnit::class)->where('region_id', $region->id)->findOrFail($unitId);
        }
        $literal = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($term));

        return $access->query($actor, $context, Classroom::class)->where('region_id', $region->id)
            ->when($unitId !== null, fn ($query) => $query->where('local_unit_id', $unitId))
            ->when($literal !== '', fn ($query) => $query->where('name', 'ilike', '%'.$literal.'%'))
            ->with(['region', 'localUnit', 'level', 'offering.module', 'edition'])
            ->orderBy('local_unit_id')->orderBy('name')->orderBy('id')
            ->limit(100)->get();
    }
}
