<?php

namespace App\Materials;

use App\Access\AccessContext;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\GuardianLink;
use App\Models\MaterialOrder;
use App\Models\MaterialOrderChange;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MaterialOrderWorkflow
{
    public function __construct(private readonly MaterialAccess $access) {}

    public function request(User $actor, AccessContext $context, int $variantId, string $key, int $quantity): MaterialOrder
    {
        return DB::transaction(function () use ($actor, $context, $variantId, $key, $quantity) {
            $binding = $this->access->requester($actor, $context, write: true);
            $prior = fn () => $this->access->ownedOrders($actor, $binding)->where('public_id', $key)->first();
            if ($existing = $prior()) {
                return $this->sameRequest($existing, $variantId, $quantity);
            }
            $variant = $this->access->catalog($binding)->lockForUpdate()->findOrFail($variantId);
            if ($existing = $prior()) {
                return $this->sameRequest($existing, $variantId, $quantity);
            }
            abort_unless($variant->active, 409, 'Este material foi retirado do catálogo.');
            if ($quantity < 1 || $quantity > $variant->available()) {
                throw ValidationException::withMessages(['quantity' => 'Informe uma quantidade dentro do saldo disponível.']);
            }

            $family = $binding instanceof GuardianLink;
            $order = MaterialOrder::firstOrCreate(['public_id' => $key], [
                'local_unit_id' => $variant->local_unit_id, 'material_variant_id' => $variant->id,
                'requested_by' => $actor->id, 'request_assignment_id' => $family ? null : $binding->id,
                'guardian_link_id' => $family ? $binding->id : null, 'beneficiary_person_id' => $family ? $binding->dependent_person_id : null,
                'product' => $variant->product, 'variant' => $variant->variant, 'pickup_location' => $variant->pickup_location, 'quantity' => $quantity,
            ]);
            if ($order->wasRecentlyCreated) {
                AuditTrail::record(AuditAction::MaterialOrderRequested, $actor->id, $order->id, $variant->localUnit, $context);

                return $order;
            }
            abort_unless($order->requested_by === $actor->id && ($order->guardian_link_id ?? $order->request_assignment_id) === $binding->id
                && ($order->guardian_link_id !== null) === $family, 409, 'Este envio já foi registrado. Abra outro formulário.');

            return $this->sameRequest($order, $variantId, $quantity);
        }, 3);
    }

    public function transition(User $actor, AccessContext $context, string $id, bool $fulfillment, OrderAction $action, array $fields): void
    {
        DB::transaction(function () use ($actor, $context, $id, $fulfillment, $action, $fields) {
            $order = $this->access->orders($actor, $context, $fulfillment, write: true)->where('public_id', $id)->lockForUpdate()->firstOrFail();
            $destination = $action->destination();
            $reason = $fields['reason'] ?? null;
            if ($change = $order->changes()->where('request_key', $fields['request_key'])->first()) {
                $this->assertReplay($change, $context, (int) $fields['version'], [$destination], reason: $reason);

                return;
            }
            $this->assertVersion($order, (int) $fields['version']);
            abort_unless($action->allows($order->status, $fulfillment), 409, 'Esta ação não está disponível na situação atual do pedido.');
            if ($action !== OrderAction::Cancel) {
                $this->access->ensureRequesterEligible($order);
            }

            if ($action === OrderAction::Confirm) {
                $variant = $order->material()->lockForUpdate()->firstOrFail();
                abort_unless($variant->active && $variant->available() >= $order->quantity, 409,
                    'O catálogo ou o saldo mudou. Confira o material antes de confirmar o pedido.');
                $variant->update(['reserved' => $variant->reserved + $order->quantity, 'version' => $variant->version + 1]);
            } elseif ($action === OrderAction::Cancel && $order->status->holdsStock()) {
                $variant = $order->material()->lockForUpdate()->firstOrFail();
                abort_unless($variant->reserved >= $order->remaining(), 409, 'Confira a reserva do material antes de cancelar.');
                $variant->update(['reserved' => $variant->reserved - $order->remaining(), 'version' => $variant->version + 1]);
            }

            $this->record($order, $context, $fields['request_key'], $destination, reason: $reason);
        }, 3);
    }

    public function checkDelivery(MaterialOrder $order, int $version, int $quantity): void
    {
        $this->assertVersion($order, $version);
        abort_unless($order->status->allowsDelivery(), 409, 'Libere a retirada antes de registrar uma entrega.');
        if ($quantity < 1 || $quantity > $order->remaining()) {
            throw ValidationException::withMessages(['quantity' => 'Informe uma quantidade dentro do saldo pendente do pedido.']);
        }
        $this->access->ensureRequesterEligible($order);
    }

    public function deliver(User $actor, AccessContext $context, string $id, array $fields): void
    {
        DB::transaction(function () use ($actor, $context, $id, $fields) {
            $order = $this->access->orders($actor, $context, fulfillment: true)->where('public_id', $id)->lockForUpdate()->firstOrFail();
            $quantity = $fields['quantity'];
            $version = $fields['version'];
            $receiver = $fields['receiver'];
            if ($change = $order->changes()->where('request_key', $fields['request_key'])->first()) {
                $this->assertReplay($change, $context, $version, [OrderStatus::Partial, OrderStatus::Delivered], $quantity, $receiver);

                return;
            }
            $this->checkDelivery($order, $version, $quantity);
            $variant = $order->material()->lockForUpdate()->firstOrFail();
            abort_unless($variant->reserved >= $order->remaining(), 409, 'Confira a reserva do material antes de entregar.');
            $variant->update(['on_hand' => $variant->on_hand - $quantity, 'reserved' => $variant->reserved - $quantity,
                'version' => $variant->version + 1]);
            $status = $quantity === $order->remaining() ? OrderStatus::Delivered : OrderStatus::Partial;
            $this->record($order, $context, $fields['request_key'], $status, quantity: $quantity, receiver: $receiver);
        }, 3);
    }

    private function record(MaterialOrder $order, AccessContext $context, string $key, OrderStatus $status, ?int $quantity = null,
        ?string $receiver = null, ?string $reason = null): void
    {
        $version = $order->version + 1;
        $order->update(['status' => $status, 'version' => $version, 'delivered_quantity' => $order->delivered_quantity + ($quantity ?? 0)]);
        $change = $order->changes()->create(['request_key' => $key, 'status' => $status, 'version' => $version,
            'actor_id' => $context->userId, 'assignment_id' => $context->kind === 'assignment' ? $context->id : null,
            'guardian_link_id' => $context->kind === 'family' ? $context->id : null,
            'quantity' => $quantity, 'receiver' => $receiver, 'reason' => $reason, 'recorded_at' => now(),
        ]);
        AuditTrail::record($quantity === null ? AuditAction::MaterialOrderUpdated : AuditAction::MaterialDeliveryRecorded,
            $context->userId, $change->id, $order->localUnit, $context);
    }

    private function sameRequest(MaterialOrder $order, int $variant, int $quantity): MaterialOrder
    {
        abort_unless($order->material_variant_id === $variant && $order->quantity === $quantity, 409, 'Este envio já foi registrado. Abra outro formulário.');

        return $order;
    }

    private function assertVersion(MaterialOrder $order, int $version): void
    {
        abort_unless($order->version === $version, 409, 'O pedido mudou. Volte ao pedido e confira o saldo atualizado.');
    }

    private function assertReplay(MaterialOrderChange $change, AccessContext $context, int $version, array $statuses,
        ?int $quantity = null, ?string $receiver = null, ?string $reason = null): void
    {
        $savedContext = $context->kind === 'assignment' ? $change->assignment_id : $change->guardian_link_id;
        abort_unless($change->actor_id === $context->userId && $savedContext === $context->id && $change->version === $version + 1
            && in_array($change->status, $statuses, true) && $change->quantity === $quantity && $change->receiver === $receiver
            && $change->reason === $reason, 409, 'Este envio já foi registrado. Abra outro formulário.');
    }
}
