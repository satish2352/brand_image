<?php

namespace App\Support;

use App\Models\ApiUsageLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Alerts Super Admin when a Geoapify / TomTom request fails:
 *  - admin bell notification and an email to ADMIN_EMAIL, at most once per
 *    API and kind of failure every ALERT_EVERY_HOURS;
 *  - a warning banner on the Super Admin dashboard (recent()).
 *
 * Called from ApiUsageLog's "created" event, so every API attempt that is
 * written to the request log is covered (daily runs, Run now, Refresh).
 */
class ApiFailureAlert
{
    public const ALERT_EVERY_HOURS = 6;

    /** Statuses that mean the API (or our key) is not working. */
    public const ALERT_STATUSES = [ApiUsageLog::FAILED, ApiUsageLog::QUOTA_EXCEEDED, ApiUsageLog::NOT_CONFIGURED];

    public static function label(string $provider): string
    {
        return ApiControl::SERVICES[$provider] ?? ($provider === 'serpapi' ? 'Google Maps (SerpApi)' : ucfirst($provider));
    }

    /** What went wrong, in plain words, from the status and HTTP code. */
    public static function reason(string $status, ?int $http): array
    {
        return match (true) {
            $status === ApiUsageLog::NOT_CONFIGURED => ['key', 'API key is missing', 'Add the API key to .env and run php artisan config:clear.'],
            $http === 401 || $http === 403          => ['key', 'API key rejected (HTTP ' . $http . ')', 'Check the API key in .env and in the provider dashboard.'],
            $status === ApiUsageLog::QUOTA_EXCEEDED || $http === 429
                                                    => ['limit', 'Daily limit reached (HTTP 429)', 'Requests start again tomorrow. Lower the daily limit in API Request Manager if this repeats.'],
            $http !== null && $http >= 500          => ['server', 'Provider server error (HTTP ' . $http . ')', 'Usually temporary on the provider side; the next daily run retries.'],
            !$http                                  => ['network', 'Could not reach the provider', 'Check the server\'s internet connection and the API key line in .env.'],
            default                                 => ['other', 'Request failed (HTTP ' . $http . ')', 'See the error in API Request Manager → Request log.'],
        };
    }

    public static function handle(ApiUsageLog $log): void
    {
        if (!in_array($log->status, self::ALERT_STATUSES, true)) {
            return;
        }

        try {
            Cache::forget('dashboard_api_failures');
            [$kind, $what, $todo] = self::reason($log->status, $log->http_status !== null ? (int) $log->http_status : null);

            if (!Cache::add("api-alert:{$log->provider}:{$kind}", 1, now()->addHours(self::ALERT_EVERY_HOURS))) {
                return; // already alerted for this API and kind of failure recently
            }

            $title = self::label((string) $log->provider) . ' failed: ' . $what;
            $link = route('media.insights.usage');
            VendorAudit::notifyAdmin('api_failed', $title, $todo, $link, null, $log->media_id ? (int) $log->media_id : null);

            $to = config('mail.admin_email');
            if (!$to) {
                return;
            }
            $body = "{$title}\n\n"
                . 'Time: ' . ($log->requested_at ?? now())->format('d M Y, h:i A') . "\n"
                . 'Media ID: ' . ($log->media_id ?: '—') . "\n"
                . 'Error: ' . ($log->error_message ?: '—') . "\n\n"
                . "What to do: {$todo}\n\n"
                . 'Further failures of this kind are not emailed for ' . self::ALERT_EVERY_HOURS . " hours.\n"
                . "Details: Super Admin → API Request Manager → Request log\n" . $link;

            Mail::raw($body, fn ($m) => $m->to($to)->subject('[Brand Adda] ' . $title));
        } catch (Throwable $e) {
            // e.g. SMTP refused the login: the bell and the dashboard banner still show it.
            Log::warning('API failure alert not sent: ' . $e->getMessage());
        }
    }

    /**
     * Failures in the last $hours per API, newest first, for the dashboard:
     * [provider, label, count, last_at, reason, todo, error].
     */
    public static function recent(int $hours = 24): array
    {
        try {
            return Cache::remember('dashboard_api_failures', 120, function () use ($hours) {
                $since = now()->subHours($hours);
                $rows = ApiUsageLog::where('requested_at', '>=', $since)
                    ->whereIn('status', self::ALERT_STATUSES)
                    ->select('provider', DB::raw('COUNT(*) as n'), DB::raw('MAX(id) as last_id'))
                    ->groupBy('provider')->get();

                $out = [];
                foreach ($rows as $r) {
                    $last = ApiUsageLog::find($r->last_id);
                    // Recovered since? Then it is history, not an alert.
                    $okAfter = ApiUsageLog::where('provider', $r->provider)->where('id', '>', $r->last_id)
                        ->where('status', ApiUsageLog::SUCCESS)->exists();
                    if (!$last || $okAfter) {
                        continue;
                    }
                    [, $what, $todo] = self::reason($last->status, $last->http_status !== null ? (int) $last->http_status : null);
                    $out[] = [
                        'provider' => $r->provider,
                        'label'    => self::label((string) $r->provider),
                        'count'    => (int) $r->n,
                        'last_at'  => $last->requested_at?->format('d M Y, h:i A'),
                        'reason'   => $what,
                        'todo'     => $todo,
                        'error'    => mb_substr((string) $last->error_message, 0, 200),
                    ];
                }

                return $out;
            });
        } catch (Throwable $e) {
            Log::warning('Could not read API failures for the dashboard: ' . $e->getMessage());

            return [];
        }
    }
}
