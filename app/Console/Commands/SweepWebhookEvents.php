<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\ProcessZernioWebhook;
use App\Models\WebhookEvent;
use Illuminate\Console\Command;

/**
 * Safety net for the webhook inbox: re-queues events that never finished (worker crash, tenant database down),
 * backing off a little longer after each attempt, and purges old ones.
 */
class SweepWebhookEvents extends Command
{
    protected $signature = 'webhooks:sweep';

    protected $description = 'Retry unfinished webhook events and purge old ones';

    public function handle(): int
    {
        $retried = 0;

        WebhookEvent::query()
            ->whereIn('status', [WebhookEvent::PENDING, WebhookEvent::FAILED])
            ->where('attempts', '<', WebhookEvent::MAX_ATTEMPTS)
            ->get()
            ->each(function (WebhookEvent $event) use (&$retried): void {
                // 5 min minimum (a job may still be running), growing with each attempt.
                $waitMinutes = max(5, $event->attempts ** 2);

                if ($event->updated_at->gt(now()->subMinutes($waitMinutes))) {
                    return;
                }

                $event->touch();
                ProcessZernioWebhook::dispatch($event->id);
                $retried++;
            });

        WebhookEvent::where('status', WebhookEvent::PROCESSED)->where('processed_at', '<', now()->subDays(7))->delete();
        WebhookEvent::where('status', '!=', WebhookEvent::PROCESSED)->where('updated_at', '<', now()->subDays(30))->delete();

        $this->info("Re-queued {$retried} webhook event(s).");

        return self::SUCCESS;
    }
}
