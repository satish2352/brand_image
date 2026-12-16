<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Our own calls to Geoapify and TomTom: rate limit + retry.
 *
 * Rate limit: each provider is held to its requests-per-second limit (free
 * plans: about 5 a second), whichever path makes the call: a page being
 * opened, Refresh Insights, Run now, the scheduled runs or the queue workers.
 * The count lives in the cache, so every PHP process shares it. A call over
 * the limit waits for the next free slot; after $maxWaitMs it goes ahead
 * anyway rather than hang a page (the provider's own 429 handling still applies).
 *
 * Retry: a timeout / network error or an HTTP 5xx from the provider is tried
 * again, at most services.insights.retry_times more times (0–3, default 2),
 * waiting retry_sleep_ms first (200 ms – 10 s, default 1 s) and twice as long
 * each time after, never more than 10 s. 4xx answers (bad key, 429 quota) are
 * never retried: trying again would only spend more of the free limit.
 */
class OutboundRateLimit
{
    public const MAX_RETRIES = 3;
    public const MIN_SLEEP_MS = 200;
    public const MAX_SLEEP_MS = 10_000;

    /**
     * @param string $api        e.g. 'geoapify', 'tomtom-places', 'tomtom-traffic'
     * @param int    $perSecond  requests allowed per second (0 or less = no limit)
     */
    public static function wait(string $api, int $perSecond, int $maxWaitMs = 5000): void
    {
        if ($perSecond <= 0) {
            return;
        }

        $key = 'outbound-api:' . $api;
        $waited = 0;

        try {
            while (RateLimiter::tooManyAttempts($key, $perSecond)) {
                if ($waited >= $maxWaitMs) {
                    Log::info('Outbound rate limit: went ahead after waiting', ['api' => $api, 'waited_ms' => $waited]);
                    break;
                }
                usleep(100_000); // 0.1 s
                $waited += 100;
            }

            RateLimiter::hit($key, 1); // counts for one second
        } catch (Throwable $e) {
            // The cache being unavailable must not stop the request itself.
            Log::warning('Outbound rate limit unavailable: ' . $e->getMessage());
        }
    }

    /** [retries, first wait in ms], clamped to the allowed range. */
    public static function retryPolicy(): array
    {
        return [
            max(0, min(self::MAX_RETRIES, (int) config('services.insights.retry_times', 2))),
            max(self::MIN_SLEEP_MS, min(self::MAX_SLEEP_MS, (int) config('services.insights.retry_sleep_ms', 1000))),
        ];
    }

    /**
     * Send one request through the rate limit, retrying network errors and 5xx.
     * Returns the last response; rethrows the last ConnectionException when
     * every attempt failed to connect.
     *
     * @param callable():Response $request
     */
    public static function send(string $api, int $perSecond, callable $request): Response
    {
        [$retries, $sleepMs] = self::retryPolicy();

        for ($attempt = 0; ; $attempt++) {
            self::wait($api, $perSecond);

            try {
                $response = $request();
                if ($response->serverError() && $attempt < $retries) {
                    Log::info("{$api}: HTTP {$response->status()}, retrying", ['attempt' => $attempt + 1]);
                    usleep(self::backoffMs($sleepMs, $attempt) * 1000);
                    continue;
                }

                return $response;
            } catch (ConnectionException $e) {
                if ($attempt >= $retries) {
                    throw $e;
                }
                Log::info("{$api}: connection failed, retrying", ['attempt' => $attempt + 1]);
                usleep(self::backoffMs($sleepMs, $attempt) * 1000);
            }
        }
    }

    /** 1st retry waits $first, then 2×, 4× … never more than MAX_SLEEP_MS. */
    public static function backoffMs(int $first, int $attempt): int
    {
        return min(self::MAX_SLEEP_MS, $first * (2 ** $attempt));
    }
}
