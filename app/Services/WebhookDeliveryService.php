<?php

namespace App\Services;

use App\Domain\Webhooks\Enums\AuditLogAction;
use App\Domain\Webhooks\Jobs\DeliverWebhookJob;
use App\Domain\Webhooks\Models\WebhookDelivery;
use App\Domain\Webhooks\Models\WebhookEvent;
use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WebhookDeliveryService
{
    /**
     * Statuses a manual redelivery must not start from (spec §23.1). In-flight
     * states would run two chains for the same event; a delivered event must not
     * be re-sent, since the consumer already received it successfully.
     */
    public const NOT_REDELIVERABLE_STATUSES = [
        WebhookDelivery::STATUS_PENDING,
        WebhookDelivery::STATUS_QUEUED,
        WebhookDelivery::STATUS_PROCESSING,
        WebhookDelivery::STATUS_RETRY_SCHEDULED,
        WebhookDelivery::STATUS_DELIVERED,
    ];

    /** Chains that are still live for an event. */
    public const IN_FLIGHT_STATUSES = [
        WebhookDelivery::STATUS_PENDING,
        WebhookDelivery::STATUS_QUEUED,
        WebhookDelivery::STATUS_PROCESSING,
        WebhookDelivery::STATUS_RETRY_SCHEDULED,
    ];

    public function __construct() {}

    public function redeliverAction(mixed $delivery, array $data): array
    {
        if (! $delivery instanceof WebhookDelivery) {
            return [
                'success' => false,
                'message' => 'Delivery not found.',
            ];
        }

        // The row can change state between page load and click, and the bulk
        // endpoint has no per-row guard of its own, so guard in one place.
        if (in_array($delivery->status, self::NOT_REDELIVERABLE_STATUSES, true)) {
            return [
                'success' => false,
                'message' => 'Delivery cannot be redelivered.',
            ];
        }

        $newDelivery = null;

        try {
            DB::beginTransaction();

            // §23.1: never start a second deliver while one is already live for the
            // event. Locking the event row serialises concurrent redelivers (two
            // admins, or an admin racing a reconciliation cron).
            WebhookEvent::whereKey($delivery->webhook_event_id)->lockForUpdate()->exists();

            $alreadyInFlight = WebhookDelivery::where('webhook_event_id', $delivery->webhook_event_id)
                ->whereIn('status', self::IN_FLIGHT_STATUSES)
                ->exists();

            if ($alreadyInFlight) {
                DB::rollBack();

                return [
                    'success' => false,
                    'message' => 'Another delivery for this event is still in progress.',
                ];
            }

            $newDelivery = WebhookDelivery::create([
                'internal_api_client_id' => $delivery->internal_api_client_id,
                'tenant_id' => $delivery->tenant_id,
                'webhook_event_id' => $delivery->webhook_event_id,
                'endpoint_snapshot_id' => $delivery->endpoint_snapshot_id,
                'status' => WebhookDelivery::STATUS_QUEUED,
            ]);

            AuditLog::record(AuditLogAction::DELIVERY_REDELIVERED->value, $newDelivery, $data['reason'] ?? null, [
                'tenant_id' => $newDelivery->tenant_id,
                'source_delivery_id' => $delivery->id,
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            Log::error('Manual redelivery failed', [
                'source_delivery_id' => $delivery->id,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => 'Redelivery failed.',
            ];
        }

        /****** Dispatch only once the row is committed: a worker that pulls the job
         *  before the commit sees no delivery record and drops it silently.
         * ******/
        try {
            DeliverWebhookJob::dispatch($newDelivery->id)->onQueue('webhook-delivery');
        } catch (\Throwable $e) {
            // Not a dead end: hand the row to the reconciler rather than leaving it
            // flagged as queued with nothing queued behind it.
            WebhookDelivery::where('id', $newDelivery->id)
                ->where('status', WebhookDelivery::STATUS_QUEUED)
                ->update([
                    'status' => WebhookDelivery::STATUS_RETRY_SCHEDULED,
                    'next_attempt_at' => now(),
                ]);

            // Keep the returned model honest: the caller reads status off it.
            $newDelivery->refresh();

            Log::error('Redelivery job dispatch failed, handed to reconciliation', [
                'delivery_id' => $newDelivery->id,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'delivery' => $newDelivery,
                'message' => 'Delivery queued but could not be dispatched to the queue.',
            ];
        }

        return [
            'success' => true,
            'delivery' => $newDelivery,
        ];
    }
}
