<?php

namespace App\Policies;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Models\Person;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class PersonPolicy
{
    public function view(User $user, Person $person, AccessContext $context): Response
    {
        return app(AccessControl::class)->canView($user, $context, $person) ? Response::allow() : Response::denyAsNotFound();
    }
}
