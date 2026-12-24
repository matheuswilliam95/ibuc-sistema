<?php

namespace App\Policies;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Models\Level;
use App\Models\Region;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

final class StructurePolicy
{
    public function viewAny(User $user, AccessContext $context): bool
    {
        return app(AccessControl::class)->permits($user, $context, 'structure.view');
    }

    public function view(User $user, Model $record, AccessContext $context): Response
    {
        return app(AccessControl::class)->canView($user, $context, $record) ? Response::allow() : Response::denyAsNotFound();
    }

    public function create(User $user, AccessContext $context, string $type, ?Region $region): bool
    {
        return app(AccessControl::class)->canCreate($user, $context, $type, $region);
    }

    public function update(User $user, Model $record, AccessContext $context): bool
    {
        return $record instanceof Level && $this->create($user, $context, 'level', $record->region);
    }
}
