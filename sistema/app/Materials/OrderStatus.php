<?php

namespace App\Materials;

enum OrderStatus: string
{
    case Submitted = 'submitted';
    case Confirmed = 'confirmed';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Partial = 'partial';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Solicitado',
            self::Confirmed => 'Confirmado',
            self::Preparing => 'Em separação',
            self::Ready => 'Disponível para retirada',
            self::Partial => 'Entrega parcial',
            self::Delivered => 'Entregue',
            self::Cancelled => 'Cancelado',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Submitted, self::Preparing, self::Partial => 'warning',
            self::Confirmed => 'info',
            self::Ready, self::Delivered => 'success',
            self::Cancelled => 'neutral',
        };
    }

    public function holdsStock(): bool
    {
        return in_array($this, [self::Confirmed, self::Preparing, self::Ready, self::Partial], true);
    }

    public function allowsDelivery(): bool
    {
        return in_array($this, [self::Ready, self::Partial], true);
    }
}
