<?php

namespace App\Profiles;

use App\Models\AccessAssignment;
use App\Models\GuardianLink;
use Illuminate\Database\Eloquent\Builder;

final class CollaboratorAccess
{
    public function assignments(AccessAssignment|GuardianLink $context): Builder
    {
        abort_unless($context instanceof AccessAssignment, 403);
        $query = AccessAssignment::inEffect()->whereHas('user', fn (Builder $user) => $user->where('is_active', true))
            ->with(['user:id,name', 'region:id,name,timezone', 'localUnit:id,name,region_id', 'classroom:id,name']);

        return match ($context->role) {
            'regional_director' => $query->where('region_id', $context->region_id),
            'secretary', 'local_director' => $query->where('local_unit_id', $context->local_unit_id),
            'coordinator' => $query->where('classroom_id', $context->classroom_id),
            default => $query->whereKey($context->id),
        };
    }
}
