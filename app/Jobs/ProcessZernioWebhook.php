<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\WebhookEvent;
use App\Services\Messaging\Zernio\ZernioWebhookProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessZernioWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public int $eventId) {}

    public function handle(ZernioWebhookProcessor $processor): void
    {
        $event = WebhookEvent::find($this->eventId);

        if ($event === null || $event->status === WebhookEvent::PROCESSED) {
            return;
        }

        $event->increment('attempts');
        $processor->process($event->payload);
        $event->update(['status' => WebhookEvent::PROCESSED, 'processed_at' => now(), 'last_error' => null]);
    }

    public function failed(Throwable $exception): void
    {
        WebhookEvent::whereKey($this->eventId)->update([
            'status' => WebhookEvent::FAILED,
            'last_error' => mb_substr($exception->getMessage(), 0, 1000),
        ]);
    }
}
