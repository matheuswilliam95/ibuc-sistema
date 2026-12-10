<?php

namespace App\Materials;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Models\AccessAssignment;
use App\Models\GuardianLink;
use App\Models\LocalUnit;
use App\Models\MaterialOrder;
use App\Models\MaterialVariant;
use App\Models\User;
use App\Profiles\StudentProfiles;
use App\Representation\FamilyPower;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class MaterialAccess
{
    public function __construct(private readonly AccessControl $access, private readonly StudentProfiles $students) {}

    public function requester(User $actor, AccessContext $context, bool $write = false): AccessAssignment|GuardianLink
    {
        $binding = $this->access->resolve($actor, $context);
        if ($binding instanceof GuardianLink) {
            abort_unless($binding->allows(FamilyPower::View) && (! $write || $binding->allows(FamilyPower::Enroll)), 403);
        } else {
            abort_unless($binding->local_unit_id !== null && $this->access->permits($actor, $context, 'orders.request'), 403);
        }

        return $binding;
    }

    public function operator(User $actor, AccessContext $context): AccessAssignment
    {
        $binding = $this->access->resolve($actor, $context);
        abort_unless($binding instanceof AccessAssignment && $binding->scope === 'unit'
            && $this->access->permits($actor, $context, 'orders.fulfill'), 403);

        return $binding;
    }

    public function catalog(AccessAssignment|GuardianLink $binding): Builder
    {
        $units = $binding instanceof GuardianLink
            ? $this->students->familyClassrooms($binding)->select('classrooms.local_unit_id')
            : [$binding->local_unit_id];

        return MaterialVariant::whereIn('local_unit_id', $units);
    }

    public function orders(User $actor, AccessContext $context, bool $fulfillment, bool $write = false): Builder
    {
        if ($fulfillment) {
            return MaterialOrder::where('local_unit_id', $this->operator($actor, $context)->local_unit_id);
        }

        return $this->ownedOrders($actor, $this->requester($actor, $context, $write));
    }

    public function ownedOrders(User $actor, AccessAssignment|GuardianLink $binding): Builder
    {
        $orders = MaterialOrder::where('requested_by', $actor->id);

        return $binding instanceof GuardianLink
            ? $orders->where('guardian_link_id', $binding->id)->where('beneficiary_person_id', $binding->dependent_person_id)
            : $orders->where('request_assignment_id', $binding->id)->where('local_unit_id', $binding->local_unit_id);
    }

    public function ensureRequesterEligible(MaterialOrder $order): void
    {
        $context = new AccessContext($order->requested_by, $order->guardian_link_id ? 'family' : 'assignment',
            $order->guardian_link_id ?? $order->request_assignment_id);
        try {
            $binding = $this->requester($order->requester, $context, write: true);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 403) {
                throw $exception;
            }
            abort(409, 'O vínculo do solicitante mudou. Confira o pedido antes de continuar.');
        }
        abort_unless(LocalUnit::whereKey($order->local_unit_id)
            ->whereIn('id', $this->catalog($binding)->select('local_unit_id'))->exists(),
            409, 'O solicitante deixou de ter acesso ao catálogo deste núcleo.');
    }
}
