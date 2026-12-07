<?php

namespace App\Domain\Webhooks\Enums;

use App\Domain\Webhooks\Models\InternalApiClient;
use App\Domain\Webhooks\Models\WebhookDelivery;

enum AuditLogModule: string
{
    case WEBHOOK_DELIVERY = 'WebhookDelivery';
    case INTERNAL_API_CLIENTS = 'InternalApiClient';

    public function label(): string
    {
        return match ($this) {
            self::WEBHOOK_DELIVERY => 'Webhook Delivery',
            self::INTERNAL_API_CLIENTS => 'Internal API Clients',
        };
    }

    public function fullModel(): string
    {
        return match ($this) {
            self::WEBHOOK_DELIVERY => WebhookDelivery::class,
            self::INTERNAL_API_CLIENTS => InternalApiClient::class,
        };
    }
}
