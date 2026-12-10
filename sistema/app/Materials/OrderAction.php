<?php

namespace App\Materials;

enum OrderAction: string
{
    case Confirm = 'confirmar';
    case Prepare = 'separar';
    case Release = 'liberar';
    case Cancel = 'cancelar';

    public function label(): string
    {
        return match ($this) {
            self::Confirm => 'Confirmar pedido',
            self::Prepare => 'Iniciar separação',
            self::Release => 'Liberar retirada',
            self::Cancel => 'Cancelar pedido',
        };
    }

    public function destination(): OrderStatus
    {
        return match ($this) {
            self::Confirm => OrderStatus::Confirmed,
            self::Prepare => OrderStatus::Preparing,
            self::Release => OrderStatus::Ready,
            self::Cancel => OrderStatus::Cancelled,
        };
    }

    public function allows(OrderStatus $status, bool $fulfillment): bool
    {
        if (! $fulfillment) {
            return $this === self::Cancel && $status === OrderStatus::Submitted;
        }

        return match ($this) {
            self::Confirm => $status === OrderStatus::Submitted,
            self::Prepare => $status === OrderStatus::Confirmed,
            self::Release => $status === OrderStatus::Preparing,
            self::Cancel => $status === OrderStatus::Submitted || $status->holdsStock(),
        };
    }
}
