<?php

namespace App\Console\Commands;

use App\Domain\Webhooks\Jobs\DeliverWebhookJob;
use App\Domain\Webhooks\Models\WebhookDelivery;
use App\Domain\Webhooks\Models\WebhookEvent;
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
            'failed_reconciliations' => 0,
            'failed_deliveries' => [],
        ];

        $expiredRetryDeliveries = WebhookEvent::whereHas('delivery', function ($query){

            $query->where('status', WebhookDelivery::STATUS_RETRY_SCHEDULED)
                ->where('next_attempt_at', '<', now());

        })->chunkById(100, function ($events) use (&$totalResults) {

            $totalResults['valid_reconciliations'] += count($events);

            foreach ($events as $event) {

                try {
                    $event->delivery->update([
                        'status' => WebhookDelivery::STATUS_QUEUED,
                        'next_attempt_at' => null
                    ]);

                    DeliverWebhookJob::dispatch($event->delivery->id)->onQueue('webhook-delivery');

                    $this->line("  ✓ Job dispatched: {$event->delivery->id}");

                    $totalResults['retried_reconciliations'] += 1;
                } catch (\Throwable $e)
                {
                    $totalResults['failed_reconciliations'] += 1;
                    $totalResults['failed_deliveries'][] = [
                        'delivery_id' => $event->delivery->id,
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
