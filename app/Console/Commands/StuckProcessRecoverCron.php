<?php

namespace App\Console\Commands;

use App\Domain\Webhooks\Enums\WebhookErrorCode;
use App\Domain\Webhooks\Jobs\DeliverWebhookJob;
use App\Domain\Webhooks\Models\WebhookDelivery;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('app:stuck-process-recover-cron')]
#[Description('Command description')]
class StuckProcessRecoverCron extends Command
{
    protected $signature = 'app:stuck-process-recover-cron';

    protected $description = 'Cron to find processing deliveries older than 5 min with no attempt, create a diagnostic attempt, requeue or fail';

    /**
     * How long a delivery may sit in processing before it is considered abandoned
     * (§20.5). Must stay above the queue worker timeout, otherwise a live attempt
     * gets recovered while it is still running.
     */
    private const STUCK_AFTER_MINUTES = 5;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {

        $this->info('Retrying processing stuck deliveries... Please wait...');

        $totalResults = [
            'valid_stuck_deliveries' => 0,
            'retried_stuck_deliveries' => 0,
            'skipped_stuck_deliveries' => 0,
            'exhausted_stuck_deliveries' => 0,
            'failed_stuck_deliveries' => 0,
            'failed_deliveries' => [],
        ];

        // delivered_at stays NULL until an attempt succeeds, so it can never match a
        // stuck row; transitionToProcessing() stamps last_attempt_at when the attempt
        // starts, which is the §20.5 clock. Reading deliveries directly instead of
        // walking WebhookEvent::whereHas('delivery') avoids a latestOfMany subquery
        // plus a per-row reload, and lets the status index narrow the scan.
        $stuckBefore = now()->subMinutes(self::STUCK_AFTER_MINUTES);

        WebhookDelivery::where('status', WebhookDelivery::STATUS_PROCESSING)
            ->where('last_attempt_at', '<', $stuckBefore)
            ->chunkById(200, function ($deliveries) use (&$totalResults, $stuckBefore) {

                $totalResults['valid_stuck_deliveries'] += $deliveries->count();

                foreach ($deliveries as $stuckDelivery) {

                    $claimed = 0;
                    $newDelivery = null;

                    try {
                        DB::transaction(function () use ($stuckDelivery, $stuckBefore, &$claimed, &$newDelivery, &$totalResults) {

                            // The claim IS the terminal transition (§20.4): one statement that
                            // only fires while the row is still the stuck processing attempt the
                            // scan found. If a worker finished it meanwhile no row changes, and
                            // the chain must be left alone.
                            $claimed = WebhookDelivery::where('id', $stuckDelivery->id)
                                ->where('status', WebhookDelivery::STATUS_PROCESSING)
                                ->where('last_attempt_at', '<', $stuckBefore)
                                ->update([
                                    'status' => WebhookDelivery::STATUS_FAILED_PERMANENTLY,
                                    'failed_at' => now(),
                                    'next_attempt_at' => null,
                                    'last_error_code' => WebhookErrorCode::CONNECTION_TIMEOUT->value,
                                    'last_error_message' => 'Delivery stuck in processing beyond the recovery threshold',
                                ]);

                            if ($claimed === 0) {
                                return;
                            }

                            $maxAttempts = $stuckDelivery->snapshot?->max_attempts
                                ?? config('webhook.default_max_attempts', 8);

                            // §20.5 only retries while attempts remain. Re-queuing past the
                            // budget would make this cron loop forever on a hanging endpoint.
                            if ($stuckDelivery->attempt_count >= $maxAttempts) {
                                $totalResults['exhausted_stuck_deliveries'] += 1;
                                $this->line("  ✗ Attempts exhausted ({$stuckDelivery->attempt_count}/{$maxAttempts}); not requeued: {$stuckDelivery->id}");

                                return;
                            }

                            // Automatic recovery carries attempt_count forward, unlike a
                            // manual redelivery which starts a fresh budget (spec §23.1).
                            $newDelivery = WebhookDelivery::create([
                                'internal_api_client_id' => $stuckDelivery->internal_api_client_id,
                                'tenant_id' => $stuckDelivery->tenant_id,
                                'webhook_event_id' => $stuckDelivery->webhook_event_id,
                                'endpoint_snapshot_id' => $stuckDelivery->endpoint_snapshot_id,
                                'status' => WebhookDelivery::STATUS_QUEUED,
                                'attempt_count' => $stuckDelivery->attempt_count,
                                'last_error_code' => null,
                                'last_error_message' => null,
                            ]);
                        });

                        if ($claimed === 0) {
                            $totalResults['skipped_stuck_deliveries'] += 1;
                            continue;
                        }

                        if (! $newDelivery) {
                            // Attempts exhausted: counted and reported inside the claim.
                            continue;
                        }

                        // Dispatched outside the transaction so a worker cannot pull a job
                        // for a delivery row it cannot see yet.
                        try {
                            DeliverWebhookJob::dispatch($newDelivery->id)->onQueue('webhook-delivery');
                        } catch (\Throwable $dispatchError) {
                            // Leave it scheduled rather than queued, so the reconciliation
                            // cron picks the cycle up instead of it stranding here.
                            WebhookDelivery::where('id', $newDelivery->id)
                                ->where('status', WebhookDelivery::STATUS_QUEUED)
                                ->update([
                                    'status' => WebhookDelivery::STATUS_RETRY_SCHEDULED,
                                    'next_attempt_at' => now(),
                                ]);

                            throw $dispatchError;
                        }

                        $this->line("  ✓ Job dispatched: {$newDelivery->id}");

                        $totalResults['retried_stuck_deliveries'] += 1;
                    } catch (\Throwable $e) {
                        $totalResults['failed_stuck_deliveries'] += 1;
                        $totalResults['failed_deliveries'][] = [
                            'delivery_id' => $stuckDelivery->id,
                            'error' => $e->getMessage(),
                        ];
                    }
                }
            });

        $this->displayResults($totalResults);

        return self::SUCCESS;
    }

    private function displayResults(array $totalResults)
    {
        $this->newLine();
        $this->info('=== Retry Summary ===');

        $this->table(
            ['Metric', 'Count'],
            [
                ['Valid Stuck Deliveries', $totalResults['valid_stuck_deliveries']],
                ['Retried Stuck Deliveries', $totalResults['retried_stuck_deliveries']],
                ['Skipped (claimed elsewhere)', $totalResults['skipped_stuck_deliveries']],
                ['Exhausted Stuck Deliveries', $totalResults['exhausted_stuck_deliveries']],
                ['Failed Stuck Deliveries', $totalResults['failed_stuck_deliveries']],
                ['Failed Deliveries', count($totalResults['failed_deliveries'])],
            ]
        );

        if (!empty($totalResults['failed_deliveries'])) {
            $this->newLine();
            $this->error('Failed Deliveries:');
            foreach ($totalResults['failed_deliveries'] as $failure) {
                $this->line("  - Delivery {$failure['delivery_id']}: {$failure['error']}");
            }
        }
    }
}
