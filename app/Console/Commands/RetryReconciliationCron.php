<?php

namespace App\Console\Commands;

use App\Domain\Webhooks\Jobs\DeliverWebhookJob;
use App\Domain\Webhooks\Models\WebhookDelivery;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:retry-reconciliation-cron')]
#[Description('Command description')]
class RetryReconciliationCron extends Command
{

    protected $signature = 'app:retry-reconciliation-cron';

    protected $description = 'Cron to retry those deliveries where next_attempt_at is past, but their status is still in retry_scheduled';
    /**
     * Execute the console command.
     */
    public function handle(): int
    {

        $this->info('Retrying reconciliations... Please wait...');

        $totalResults = [
            'valid_reconciliations' => 0,
            'retried_reconciliations' => 0,
            'skipped_reconciliations' => 0,
            'failed_reconciliations' => 0,
            'failed_deliveries' => [],
        ];

        // Fixed instant so the scan and the per-row claim use the same predicate.
        $dueBefore = now();

        // Read deliveries directly: the (status, next_attempt_at) index serves this
        // scan, while walking WebhookEvent::whereHas('delivery') runs a latestOfMany
        // subquery and then reloads the delivery once per row.
        WebhookDelivery::where('status', WebhookDelivery::STATUS_RETRY_SCHEDULED)
            ->where('next_attempt_at', '<', $dueBefore)
            ->chunkById(200, function ($deliveries) use (&$totalResults, $dueBefore) {

                $totalResults['valid_reconciliations'] += $deliveries->count();

                foreach ($deliveries as $delivery) {

                    try {
                        $claimed = WebhookDelivery::where('id', $delivery->id)
                            ->where('status', WebhookDelivery::STATUS_RETRY_SCHEDULED)
                            ->where('next_attempt_at', '<', $dueBefore)
                            ->update([
                                'status' => WebhookDelivery::STATUS_QUEUED,
                                'next_attempt_at' => null,
                            ]);

                        if ($claimed === 0) {
                            $totalResults['skipped_reconciliations'] += 1;
                            continue;
                        }

                        try {
                            DeliverWebhookJob::dispatch($delivery->id)->onQueue('webhook-delivery');
                        } catch (\Throwable $dispatchError) {
                            WebhookDelivery::where('id', $delivery->id)
                                ->where('status', WebhookDelivery::STATUS_QUEUED)
                                ->update([
                                    'status' => WebhookDelivery::STATUS_RETRY_SCHEDULED,
                                    'next_attempt_at' => now(),
                                ]);

                            throw $dispatchError;
                        }

                        $this->line("  ✓ Job dispatched: {$delivery->id}");

                        $totalResults['retried_reconciliations'] += 1;
                    } catch (\Throwable $e)
                    {
                        $totalResults['failed_reconciliations'] += 1;
                        $totalResults['failed_deliveries'][] = [
                            'delivery_id' => $delivery->id,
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
                ['Valid Reconciliations', $totalResults['valid_reconciliations']],
                ['Retried Reconciliations', $totalResults['retried_reconciliations']],
                ['Skipped (claimed elsewhere)', $totalResults['skipped_reconciliations']],
                ['Failed Reconciliations', $totalResults['failed_reconciliations']],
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
