<?php

namespace App\Services;

use App\Domain\Webhooks\Enums\AuditLogAction;
use App\Domain\Webhooks\Jobs\DeliverWebhookJob;
use App\Domain\Webhooks\Models\WebhookDelivery;
use App\Models\AuditLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WebhookDeliveryService
{
    public function __construct() {}

    public function redeliverAction($delivery, array $data): array
    {
        try {

            DB::beginTransaction();
            // Manual redelivery creates a NEW delivery cycle (spec §23.1): same event,
            // new delivery ID, fresh attempt_count. Persist status=queued BEFORE
            // dispatching so a fast worker cannot be clobbered by a post-dispatch update.
            $newDelivery = WebhookDelivery::create([
                'internal_api_client_id' => $delivery->internal_api_client_id,
                'tenant_id' => $delivery->tenant_id,
                'webhook_event_id' => $delivery->webhook_event_id,
                'endpoint_snapshot_id' => $delivery->endpoint_snapshot_id,
                'status' => WebhookDelivery::STATUS_QUEUED,
            ]);

            DeliverWebhookJob::dispatch($newDelivery->id)->onQueue('webhook-delivery');

            AuditLog::record(AuditLogAction::DELIVERY_REDELIVERED->value, $newDelivery, $data['reason'] ?? null, [
                'tenant_id' => $newDelivery->tenant_id,
                'source_delivery_id' => $delivery->id,
            ]);

            DB::commit();

            return [
                'success' => true,
                'delivery' => $newDelivery,
            ];

        } catch (\Exception $e) {

            DB::rollBack();
            Log::error($e);
            throw $e;
        }
    }
}
