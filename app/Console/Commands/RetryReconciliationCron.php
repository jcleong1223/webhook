<?php

namespace App\Console\Commands;

use App\Domain\Webhooks\Models\WebhookDelivery;
use App\Domain\Webhooks\Models\WebhookEvent;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:retry-reconciliation-cron')]
#[Description('Command description')]
class RetryReconciliationCron extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {

        $expiredRetryDeliveries = WebhookEvent::whereHas('delivery', function ($query) {
            $query->where('status', WebhookDelivery::STATUS_RETRY_SCHEDULED)
                ->where('next_attempt_at', '<', now());
        })->chunkById(100, function ($events) {
            foreach ($events as $event) {
                // Process retry reconciliation
            }
        });


        return self::SUCCESS;
    }
}
