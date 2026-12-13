<?php

namespace App\Waitlist;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Models\AccessAssignment;
use App\Models\LocalUnit;
use App\Models\User;

final class WaitlistAccess
{
    public function __construct(private readonly AccessControl $access) {}

    public function permissions(User $actor, AccessContext $context, LocalUnit $unit): array
    {
        $binding = $this->access->resolve($actor, $context);
        if (! config('accounts.demo_enabled') || $actor->demo_code !== null || ! $actor->hasVerifiedEmail() || ! $binding instanceof AccessAssignment) {
            return ['manage' => false, 'read' => false];
        }

        $sameUnit = $binding->scope === 'unit' && $binding->local_unit_id === $unit->id;

        return [
            'manage' => match ($binding->role) {
                'global_admin' => $binding->scope === 'global',
                'regional_director' => $binding->scope === 'region' && $binding->region_id === $unit->region_id,
                'local_director' => $sameUnit,
                default => false,
            },
            'read' => $sameUnit && $this->access->permits($actor, $context, 'enrollments.manage'),
        ];
    }
}
