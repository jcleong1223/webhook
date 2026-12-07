<?php

namespace App\Domain\Webhooks\Enums;

enum AuditLogAction: string
{
    case DELIVERY_REDELIVERED = 'webhook_delivery.redelivered';
    case DELIVERY_CANCELLED = 'webhook_delivery.cancelled';

    public function label(): string
    {
        return match ($this) {
            self::DELIVERY_REDELIVERED => 'Delivery Redelivered',
            self::DELIVERY_CANCELLED => 'Delivery Cancelled',

        };
    }
}
