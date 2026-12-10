<?php

namespace App\Representation;

enum FamilyPower: string
{
    case View = 'view';
    case Confirm = 'confirm';
    case Enroll = 'enroll';
    case Image = 'image';
    case AuthorizePickup = 'authorize-pickup';
    case PickUp = 'pick-up';

    public function label(): string
    {
        return match ($this) {
            self::View => 'Acompanhar o dependente',
            self::Confirm => 'Confirmar ciência',
            self::Enroll => 'Solicitar matrícula e fazer inscrições',
            self::Image => 'Decidir sobre uso de imagem',
            self::AuthorizePickup => 'Autorizar outra pessoa a buscar',
            self::PickUp => 'Buscar o dependente',
        };
    }

    public function column(): string
    {
        return match ($this) {
            self::View => 'can_view',
            self::Confirm => 'can_confirm',
            self::Enroll => 'can_enroll',
            self::Image => 'can_decide_image',
            self::AuthorizePickup => 'can_authorize_pickup',
            self::PickUp => 'can_pick_up',
        };
    }

    public static function forAbility(string $ability): ?self
    {
        return match ($ability) {
            'dependents.view', 'library.view', 'announcements.view', 'topics.view', 'topics.converse', 'calendar.view', 'orders.view' => self::View,
            'acknowledgements.confirm' => self::Confirm,
            'enrollments.request', 'event_registrations.create', 'orders.request' => self::Enroll,
            'media_consents.decide' => self::Image,
            'pickup.authorize' => self::AuthorizePickup,
            'pickup.collect' => self::PickUp,
            default => null,
        };
    }
}
