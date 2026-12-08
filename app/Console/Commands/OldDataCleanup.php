<?php

namespace App\Console\Commands;

use App\Domain\Webhooks\Models\WebhookAlert;
use App\Domain\Webhooks\Models\WebhookDelivery;
use App\Domain\Webhooks\Models\WebhookDeliveryAttempt;
use App\Domain\Webhooks\Models\WebhookEvent;
use App\Models\AuditLog;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

class OldDataCleanup extends Command
{

    protected $signature = 'data:cleanup
                            {--webhook_event_delivery : Run cleanup for webhook events}
                            {--delivery_attempt : Run cleanup for delivery attempts}
                            {--webhook_alert : Run cleanup for webhook alerts}
                            {--audit_log : Run cleanup for audit logs}
                            {--dry-run : Report what would be removed without deleting anything}';

    protected $description = 'Clean up old records for a specified target';

    /** Rows removed per statement, so a purge never locks a whole table at once. */
    private const DELETE_BATCH = 500;

    private const TARGET_OPTIONS = [
        'webhook_event_delivery',
        'delivery_attempt',
        'webhook_alert',
        'audit_log',
    ];
    /**
     * Execute the console command.
     */
    public function handle()
    {
        try {
            $target = $this->resolveOption();
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());
            return self::INVALID;
        }

        match($target) {
            'webhook_event_delivery' => $this->cleanupWebhookEventsAndDelivery($target),
            'delivery_attempt' => $this->cleanupDeliveryAttempts($target),
            'webhook_alert' => $this->cleanupWebhookAlerts($target),
            'audit_log' => $this->cleanupAuditLogs($target),
            default => throw new InvalidArgumentException("No cleanup implemented for target: {$target}"),
        };

        return self::SUCCESS;
    }

    public function resolveOption(): string
    {
        $selected = array_values(array_filter(
            self::TARGET_OPTIONS,
            fn(string $option): bool => (bool) $this->option($option)
        ));

        if (count($selected) === 0) {
            throw new InvalidArgumentException(
                'Please specify one target option: --' . implode(', --', self::TARGET_OPTIONS)
            );
        }

        if (count($selected) > 1) {
            throw new InvalidArgumentException(
                'Cannot combine multiple target options: --' . implode(', --', $selected)
            );
        }

        return $selected[0];
    }

    /**
     * Retention window for a target, in months (§26). Configurable so ops can
     * shorten it without a code change.
     */
    private function retentionMonths(string $target): int
    {
        return (int) config("webhook.retention.{$target}", 12);
    }

    private function cutoff(string $target): Carbon
    {
        return Carbon::now()->subMonths($this->retentionMonths($target));
    }

    private function isDryRun(): bool
    {
        return (bool) $this->option('dry-run');
    }

    public function cleanupWebhookEventsAndDelivery(string $target): void
    {
        $cutoff = $this->cutoff($target);
        $count = 0;

        if ($this->isDryRun()) {
            $eventIds = WebhookEvent::where('occurred_at', '<=', $cutoff)->pluck('id');
            $deliveryIds = WebhookDelivery::whereIn('webhook_event_id', $eventIds)->pluck('id');

            $this->warn(sprintf(
                '[dry-run] %d events, %d deliveries and %d attempts older than %s would be deleted.',
                $eventIds->count(),
                $deliveryIds->count(),
                WebhookDeliveryAttempt::whereIn('delivery_id', $deliveryIds)->count(),
                $cutoff->toDateString()
            ));

            return;
        }

        WebhookEvent::where('occurred_at', '<=', $cutoff)->chunkById(
            100,
            function ($events) use (&$count) {
                $eventIds = $events->pluck('id')->all();

                $deliveryIds = WebhookDelivery::whereIn('webhook_event_id', $eventIds)
                    ->pluck('id')
                    ->all();

                if ($deliveryIds !== []) {
                    WebhookDeliveryAttempt::whereIn('delivery_id', $deliveryIds)->delete();
                    WebhookDelivery::whereIn('id', $deliveryIds)->delete();
                }

                WebhookEvent::whereIn('id', $eventIds)->delete();

                $count += count($eventIds);
            }
        );

        $this->info("Running cleanup for webhook events: {$count} events deleted");
    }

    public function cleanupDeliveryAttempts(string $target): void
    {
        $count = 0;

        $cutoff = $this->cutoff($target);

        if ($this->isDryRun()) {
            $this->warn('[dry-run] ' . WebhookDeliveryAttempt::where('attempted_at', '<=', $cutoff)->count()
                . " delivery attempts older than {$cutoff->toDateString()} would be deleted.");

            return;
        }

        do {
            $deleted = WebhookDeliveryAttempt::where('attempted_at', '<=', $cutoff)
                ->limit(self::DELETE_BATCH)
                ->delete();

            $count += $deleted;
        } while ($deleted === self::DELETE_BATCH);

        $this->info("Running cleanup for webhook delivery attempts: {$count} attempts deleted");
    }

    public function cleanupWebhookAlerts(string $target): void
    {
        $count = 0;

        $cutoff = $this->cutoff($target);

        if ($this->isDryRun()) {
            $this->warn('[dry-run] ' . WebhookAlert::where('created_at', '<=', $cutoff)->count()
                . " alerts older than {$cutoff->toDateString()} would be deleted.");

            return;
        }

        do {
            $deleted = WebhookAlert::where('created_at', '<=', $cutoff)
                ->limit(self::DELETE_BATCH)
                ->delete();

            $count += $deleted;
        } while ($deleted === self::DELETE_BATCH);

        $this->info("Running cleanup for webhook alerts: {$count} alerts deleted");
    }

    public function cleanupAuditLogs(string $target): void
    {
        $count = 0;

        $cutoff = $this->cutoff($target);

        if ($this->isDryRun()) {
            $this->warn('[dry-run] ' . AuditLog::where('created_at', '<=', $cutoff)->count()
                . " audit logs older than {$cutoff->toDateString()} would be deleted.");

            return;
        }

        do {
            $deleted = AuditLog::where('created_at', '<=', $cutoff)
                ->limit(self::DELETE_BATCH)
                ->delete();

            $count += $deleted;
        } while ($deleted === self::DELETE_BATCH);

        $this->info("Running cleanup for audit logs: {$count} logs deleted");
    }
}
