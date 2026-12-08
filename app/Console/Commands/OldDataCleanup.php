<?php

namespace App\Console\Commands;

use App\Domain\Webhooks\Models\WebhookAlert;
use App\Domain\Webhooks\Models\WebhookDeliveryAttempt;
use App\Domain\Webhooks\Models\WebhookEvent;
use App\Models\AuditLog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

class OldDataCleanup extends Command
{

    protected $signature = 'data:cleanup
                            {--webhook_event_delivery : Run cleanup for webhook events}
                            {--delivery_attempt : Run cleanup for delivery attempts}
                            {--webhook_alert : Run cleanup for webhook alerts}
                            {--audit_log : Run cleanup for audit logs}';

    protected $description = 'Clean up old records for a specified target';

    private const TARGET_OPTIONS = [
        'webhook_event_delivery',
        'webhook_delivery',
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
            'webhook_event_delivery' => $this->cleanupWebhookEventsAndDelivery(),
            'delivery_attempt' => $this->cleanupDeliveryAttempts(),
            'webhook_alert' => $this->cleanupWebhookAlerts(),
            'audit_log' => $this->cleanupAuditLogs(),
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

    public function cleanupWebhookEventsAndDelivery(): void
    {
        $count = 0;

        $webhookEvents = WebhookEvent::where('occurred_at', '<=' , now()->subMonths(12))->chunkById(
            100,
            function ($events) use (&$count) {
                foreach ($events as $event) {

                    $event->deliveries()->delete();
                    $event->delete();
                    $count++;
                }
            }
        );

        $this->info("Running cleanup for webhook events: {$count} events deleted");
    }

    public function cleanupDeliveryAttempts(): void
    {
        $count = 0;

        $webhookAttempts = WebhookDeliveryAttempt::where('attempted_at', '<=' , now()->subMonths(6))->chunkById(
            100,
            function ($attempts) use (&$count) {
                foreach ($attempts as $attempt) {
                    $attempt->delete();
                    $count++;
                }
            }
        );

        $this->info("Running cleanup for webhook delivery attempts: {$count} attempts deleted");
    }

    public function cleanupWebhookAlerts(): void
    {
        $count = 0;

        $webhookAlerts = WebhookAlert::where('created_at', '<=' , now()->subMonths(12))->chunkById(
            100,
            function ($alerts) use (&$count) {
                foreach ($alerts as $alert) {
                    $alert->delete();
                    $count++;
                }
            }
        );

        $this->info("Running cleanup for webhook alerts: {$count} alerts deleted");
    }

    public function cleanupAuditLogs(): void
    {
        $count = 0;

        $auditLogs = AuditLog::where('created_at', '<=', now()->subMonths(24))->chunkById(
            100,
            function ($logs) use (&$count) {
                foreach ($logs as $log) {
                    $log->delete();
                    $count++;
                }
            }
        );

        $this->info("Running cleanup for audit logs: {$count} logs deleted");
    }
}
