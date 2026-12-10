<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\ProcessZernioWebhook;
use App\Models\WebhookEvent;
use App\Services\Messaging\Zernio\ZernioSignature;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

class ZernioWebhookController extends Controller
{
    /** Wrong signatures one address may send per minute before it is cut off. Zernio itself never fails this check. */
    private const MAX_BAD_SIGNATURES_PER_MINUTE = 30;

    public function __invoke(Request $request): JsonResponse
    {
        $maxBytes = (int) config('services.zernio.webhook_max_bytes');
        $body = $request->getContent();

        // Cheapest checks first: nothing below should cost anything for a flood of oversized or unsigned requests.
        if ($maxBytes > 0 && (strlen($body) > $maxBytes || (int) $request->header('Content-Length', '0') > $maxBytes)) {
            Log::warning('Zernio webhook rejected: body too large', ['ip' => $request->ip(), 'bytes' => strlen($body)]);

            return response()->json(['message' => 'Payload too large'], 413);
        }

        $limiterKey = 'zernio-bad-signature:'.$request->ip();

        if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_BAD_SIGNATURES_PER_MINUTE)) {
            return response()->json(['message' => 'Too many invalid requests'], 429, ['Retry-After' => (string) max(1, RateLimiter::availableIn($limiterKey))]);
        }

        $secrets = [config('services.zernio.webhook_secret'), config('services.zernio.webhook_secret_previous')];
        $secrets = array_values(array_filter($secrets, fn (mixed $secret): bool => is_string($secret) && $secret !== ''));

        if (! ZernioSignature::isValidForAny($body, $request->header('X-Late-Signature', $request->header('X-Zernio-Signature')), $secrets)) {
            RateLimiter::hit($limiterKey, 60);
            Log::warning('Zernio webhook rejected: invalid signature', ['ip' => $request->ip()]);

            return response()->json(['message' => 'Invalid signature'], 401);
        }

        // Signed, so it comes from Zernio, but a body that is not a JSON object is not an event: do not store junk.
        $payload = json_decode($body, true);

        if (! is_array($payload) || ($payload !== [] && array_is_list($payload))) {
            Log::warning('Zernio webhook rejected: signed body is not a JSON object');

            return response()->json(['message' => 'Malformed payload'], 400);
        }

        if ($this->isStale($payload)) {
            // Acknowledged so Zernio stops resending it, but never processed.
            Log::warning('Zernio webhook ignored: older than the allowed age', ['event' => $payload['event'] ?? null, 'timestamp' => $payload['timestamp'] ?? null]);

            return response()->json(['received' => true, 'ignored' => true]);
        }

        // Save first, process after: if this fails we answer 503 and Zernio retries; once saved, the event cannot be lost.
        try {
            $event = WebhookEvent::firstOrCreate(
                ['hash' => hash('sha256', $body)],
                ['payload' => $payload],
            );
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Unavailable'], 503);
        }

        // A retry of an event we already have: the sweeper owns unfinished ones.
        if ($event->wasRecentlyCreated) {
            ProcessZernioWebhook::dispatch($event->id);
        }

        return response()->json(['received' => true]);
    }

    /**
     * Replay defence, off by default. A payload with no readable timestamp is never treated as stale.
     *
     * @param  array<string, mixed>  $payload
     */
    private function isStale(array $payload): bool
    {
        $minutes = (int) config('services.zernio.webhook_max_age_minutes');
        $timestamp = $payload['timestamp'] ?? null;

        if ($minutes <= 0 || ! is_string($timestamp) || $timestamp === '') {
            return false;
        }

        try {
            return CarbonImmutable::parse($timestamp)->lt(now()->subMinutes($minutes));
        } catch (Throwable) {
            return false;
        }
    }
}
