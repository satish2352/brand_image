<?php

namespace App\Support;

use App\Models\ApiUsageLog;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Super Admin control over the location APIs (API Request Manager page).
 *
 * Every setting falls back to config/services.php (and so .env) until a Super
 * Admin saves the page; saved values then win. apply() runs at boot and writes
 * the saved values into config, so the existing services keep reading config.
 *
 * Services: geoapify (Geoapify Places), tomtom (TomTom Places), tomtom_traffic
 * (TomTom Traffic Flow). Geoapify's free plan is per day; TomTom's are per month and
 * separate for Places (Search API) and Traffic, so each is spread over the month (monthShare).
 */
class ApiControl
{
    public const GROUP = 'api_control';

    public const SERVICES = [
        'geoapify'       => 'Geoapify Places',
        'tomtom'         => 'TomTom Places',
        'tomtom_traffic' => 'TomTom Traffic',
    ];

    /**
     * Free plan per day, for display. Geoapify counts credits (1 credit per 20
     * places) per day; TomTom counts requests per calendar month, each API on its own
     * (docs.tomtom.com/pricing, December 2026).
     */
    public const FREE_LIMITS = [
        'geoapify'       => ['limit' => 3000, 'unit' => 'credits', 'period' => 'day', 'note' => '1 credit = up to 20 places'],
        'tomtom'         => ['limit' => 2500, 'unit' => 'requests', 'period' => 'month', 'note' => 'TomTom Search API'],
        'tomtom_traffic' => ['limit' => 20000, 'unit' => 'requests', 'period' => 'month', 'note' => 'TomTom Traffic Flow API'],
    ];

    /** Every hoarding is refreshed once in this many days unless the page says otherwise. */
    public const REFRESH_DAYS = 8;

    /** Days in the longest month: the planner checks TomTom's monthly plans against it. */
    public const MONTH_DAYS = 31;

    /**
     * How often the automatic runs start (Super Admin → API Request Manager). [label, hours between runs];
     * 'daily' runs once, at the start of the run window.
     */
    public const RUN_EVERY = [
        'hourly' => ['Every hour', 1],
        'every2' => ['Every 2 hours', 2],
        'every3' => ['Every 3 hours', 3],
        'every6' => ['Every 6 hours', 6],
        'daily'  => ['Once a day', 24],
    ];

    /** Cache key the scheduler touches every minute, so the page can tell whether the server cron runs. */
    public const HEARTBEAT_KEY = 'api_control.scheduler_heartbeat';

    /** Places asked from Geoapify per hoarding; every 20 cost 1 credit. */
    public const PLACES_CHOICES = [20, 40, 60, 80, 100];

    /** Saved values, falling back to config / .env. */
    public static function settings(): array
    {
        return [
            'places_provider'      => in_array($p = (string) Setting::get('api_places_provider', config('services.insights.places_provider', 'geoapify')), ['geoapify', 'tomtom'], true) ? $p : 'geoapify',
            'geoapify_enabled'     => Setting::getBool('api_geoapify_enabled', true),
            'tomtom_enabled'       => Setting::getBool('api_tomtom_enabled', true),
            'tomtom_traffic_enabled' => Setting::getBool('api_tomtom_traffic_enabled', true),
            'geoapify_daily_limit' => self::int('api_geoapify_daily_limit', (int) config('services.geoapify.daily_credit_limit', 2500)),
            // TomTom per calendar month (new keys: the old per-day values are not read as monthly ones).
            'tomtom_monthly_limit' => self::int('api_tomtom_monthly_limit', (int) config('services.tomtom.monthly_request_limit', 2400)),
            'tomtom_traffic_monthly_limit' => self::int('api_tomtom_traffic_monthly_limit', (int) config('services.tomtom.traffic_monthly_limit', 19000)),
            'places_auto'          => Setting::getBool('api_places_auto', true),
            'traffic_auto'         => Setting::getBool('api_traffic_auto', true),
            // The website never calls the providers: pages show stored data only.
            'fetch_on_view'        => false,
            'places_cache_days'    => self::int('api_places_cache_days', self::REFRESH_DAYS, 1),
            'traffic_refresh_days' => self::int('api_traffic_refresh_days', self::REFRESH_DAYS, 1),
            // Districts whose landmarks are fetched automatically: ids with commas, empty = every district with hoardings.
            'districts'            => (string) Setting::get('api_districts', config('services.geoapify.districts') ?? ''),
            'geoapify_places'      => in_array($n = self::int('api_geoapify_places', (int) config('services.geoapify.limit', 60), 1), self::PLACES_CHOICES, true) ? $n : 60,
            'spread_evenly'        => Setting::getBool('api_spread_evenly', true),
            // Hoardings fetched per day by each daily run, as Super Admin sets it
            // (e.g. 250). 0 = automatic: worked out every day from the active
            // hoardings ÷ refresh days. The daily API limits still apply.
            'places_per_day'       => self::int('api_places_per_day', 0),
            'traffic_per_day'      => self::int('api_traffic_per_day', 0),
            // Automatic run times: how often, and the hours they may run in (0–24 = any time;
            // e.g. 22 → 6 = nights only).
            // Both automatic runs are fixed at once a day, at the start of the run window.
            'run_places_every'     => 'daily',
            'run_traffic_every'    => 'daily',
            'run_from_hour'        => min(23, self::int('api_run_from_hour', 0)),
            'run_to_hour'          => min(24, self::int('api_run_to_hour', 24)),
        ];
    }

    /** Write the saved values into config. Safe before migrations (falls back silently). */
    public static function apply(): void
    {
        try {
            $s = self::settings();
        } catch (Throwable) {
            return;
        }

        config([
            'services.insights.places_provider'   => $s['places_provider'],
            'services.insights.fetch_on_view'     => $s['fetch_on_view'],
            'services.geoapify.daily_credit_limit' => $s['geoapify_daily_limit'],
            'services.geoapify.cache_days'        => $s['places_cache_days'],
            'services.geoapify.limit'             => $s['geoapify_places'],
            'services.geoapify.districts'         => $s['districts'],
            'services.tomtom.monthly_request_limit' => $s['tomtom_monthly_limit'],
            'services.tomtom.cache_days'          => $s['places_cache_days'],
            'services.tomtom.traffic_monthly_limit' => $s['tomtom_traffic_monthly_limit'],
            'services.tomtom.traffic_refresh_days' => $s['traffic_refresh_days'],
            'services.api_control.enabled'        => [
                'geoapify'       => $s['geoapify_enabled'],
                'tomtom'         => $s['tomtom_enabled'],
                'tomtom_traffic' => $s['tomtom_traffic_enabled'],
            ],
            'services.api_control.places_auto'    => $s['places_auto'],
            'services.api_control.traffic_auto'   => $s['traffic_auto'],
            'services.api_control.spread_evenly'  => $s['spread_evenly'],
            'services.api_control.per_day' => ['places' => $s['places_per_day'], 'traffic' => $s['traffic_per_day']],
        ]);
    }

    public static function save(array $values): void
    {
        foreach ($values as $key => $value) {
            Setting::put('api_' . $key, is_bool($value) ? (int) $value : $value, self::GROUP);
        }
        self::apply();
    }

    /** May this service send requests at all? */
    public static function enabled(string $service): bool
    {
        return (bool) (config('services.api_control.enabled.' . $service) ?? true);
    }

    public static function autoRun(string $kind): bool
    {
        return (bool) (config('services.api_control.' . $kind . '_auto') ?? true);
    }

    /** Requests (or credits) logged today for one service. */
    public static function usedToday(string $service): int
    {
        return (int) ApiUsageLog::where('provider', $service)->where('requested_at', '>=', now()->startOfDay())->sum('credits_consumed');
    }

    /** Requests (or credits) logged this calendar month for one service. */
    public static function usedThisMonth(string $service): int
    {
        return (int) ApiUsageLog::where('provider', $service)->where('requested_at', '>=', now()->startOfMonth())->sum('credits_consumed');
    }

    /**
     * A monthly limit spread over the month: today may use what is left of the month ÷ the
     * days left (today included). The first days cannot use the month up, and what a quiet
     * day leaves goes to the days after it.
     *
     * @return array{limit: int, used: int, today: int, used_today: int, remaining: int}  used = this month; remaining = what may still go out today
     */
    public static function monthShare(string $service, int $limit): array
    {
        $limit = max(0, $limit);
        $usedToday = self::usedToday($service);
        $used = self::usedThisMonth($service);
        $daysLeft = max(1, now()->daysInMonth - now()->day + 1);
        $today = (int) ceil(max(0, $limit - ($used - $usedToday)) / $daysLeft);

        return ['limit' => $limit, 'used' => $used, 'today' => $today, 'used_today' => $usedToday,
            'remaining' => max(0, min($limit - $used, $today - $usedToday))];
    }

    /** Active hoardings with a usable location: the ones the hourly runs keep fresh. */
    public static function activeHoardings(): int
    {
        return DB::table('media_management')->where('is_deleted', 0)->where('is_active', 1)
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->where('latitude', '!=', 0)->where('longitude', '!=', 0)
            ->count();
    }

    /**
     * Spread evenly: hoardings the hourly run may still fetch today, so that
     * every hoarding is refreshed once per refresh period and each day carries
     * about the same load (hoardings / days, plus 10% to catch up after a bad
     * day). Page views and Super Admin runs are not limited by this.
     * null = not spreading (only the daily limits apply).
     *
     * @param  string  $kind  places|traffic
     */
    public static function scheduleRoom(string $kind): ?int
    {
        $perDay = self::perDay($kind);
        if ($perDay === null) {
            return null;
        }
        $provider = $kind === 'traffic' ? 'tomtom_traffic' : (string) config('services.insights.places_provider', 'geoapify');
        $done = ApiUsageLog::where('provider', $provider)->where('source', 'scheduler')
            ->where('requested_at', '>=', now()->startOfDay())->where('credits_consumed', '>', 0)->count();

        return max(0, $perDay - $done);
    }

    /**
     * Hoardings the daily run of $kind may fetch today: the number Super Admin
     * set, or when none is set (0), worked out fresh each day from the active
     * hoardings ÷ refresh days (+10% catch-up), so it follows the count.
     * null = no per-day cap (nothing set and "spread evenly" off).
     */
    public static function perDay(string $kind): ?int
    {
        $set = (int) config('services.api_control.per_day.' . $kind, 0);
        if ($set > 0) {
            return $set;
        }
        if (!(bool) (config('services.api_control.spread_evenly') ?? true)) {
            return null;
        }

        return self::autoPerDay($kind);
    }

    /** The automatic number for today: active hoardings ÷ refresh days, +10%. */
    public static function autoPerDay(string $kind): int
    {
        // Active hoardings ÷ the days entered on the page (e.g. 4,612 ÷ 20 = 231), same as the planner.
        $days = max(1, (int) ($kind === 'traffic'
            ? config('services.tomtom.traffic_refresh_days', self::REFRESH_DAYS)
            : config('services.geoapify.cache_days', self::REFRESH_DAYS)));

        return (int) ceil(self::activeHoardings() / $days);
    }

    /* ======================= AUTOMATIC RUN TIMES ======================= */

    /** Settings for the scheduler, safe before migrations (defaults: hourly, any time). */
    public static function runSettings(): array
    {
        try {
            $s = self::settings();
        } catch (Throwable) {
            $s = ['run_places_every' => 'daily', 'run_traffic_every' => 'daily', 'run_from_hour' => 0, 'run_to_hour' => 24];
        }

        return $s;
    }

    /** Cron expression for the places / traffic run. */
    public static function runCron(string $kind): string
    {
        $s = self::runSettings();
        $every = $s['run_' . $kind . '_every'];
        if ($every === 'daily') {
            return '0 ' . ($s['run_from_hour'] % 24) . ' * * *';
        }
        $step = self::RUN_EVERY[$every][1];

        return $step === 1 ? '0 * * * *' : '0 */' . $step . ' * * *';
    }

    /** Is this hour inside the run window? from < to: same day; from > to: overnight (e.g. 22 → 6). */
    public static function inRunWindow(?\Carbon\Carbon $at = null, ?array $s = null): bool
    {
        $s ??= self::runSettings();
        $from = (int) $s['run_from_hour'];
        $to = (int) $s['run_to_hour'];
        $h = ($at ?? now())->hour;
        if ($from === $to || ($from === 0 && $to === 24)) {
            return true;
        }

        return $from < $to ? ($h >= $from && $h < $to) : ($h >= $from || $h < $to);
    }

    /**
     * How many of today's remaining hoardings ($room) this run should take: the rest is split
     * over the runs still to come today (inside the window), so a day's share is spread out
     * instead of all fetched by the first run.
     */
    public static function runShare(string $kind, int $room, ?\Carbon\Carbon $at = null): int
    {
        $s = self::runSettings();
        $at ??= now();
        $every = $s['run_' . $kind . '_every'];
        $runs = 0;
        for ($h = $at->hour; $h <= 23; $h++) {
            $slot = $every === 'daily' ? $h === ($s['run_from_hour'] % 24) : $h % self::RUN_EVERY[$every][1] === 0;
            if (($slot || $h === $at->hour) && self::inRunWindow($at->copy()->setTime($h, 0), $s)) {
                $runs++;
            }
        }

        return (int) ceil(max(0, $room) / max(1, $runs));
    }

    /** When the server scheduler last ran (null = never seen): it touches this every minute. */
    public static function heartbeat(): ?\Carbon\Carbon
    {
        $t = Cache::get(self::HEARTBEAT_KEY);

        return $t ? \Carbon\Carbon::createFromTimestamp((int) $t) : null;
    }

    /**
     * Planner: what N hoardings refreshed every D days need, against the free plans:
     * Geoapify credits per day; TomTom requests per month (a 31-day month, the worst case).
     * Worst case also: every Geoapify answer is full.
     */
    public static function plan(int $hoardings, int $days, int $places, string $placesFrom): array
    {
        $perDay = (int) ceil($hoardings / max(1, $days));
        $cost = (int) ceil($places / 20);
        $geoFree = self::FREE_LIMITS['geoapify']['limit'];
        $trafficFree = self::FREE_LIMITS['tomtom_traffic']['limit'];
        $searchFree = self::FREE_LIMITS['tomtom']['limit'];
        $credits = $placesFrom === 'geoapify' ? $perDay * $cost : 0;
        $traffic = $perDay * self::MONTH_DAYS;
        $search = $placesFrom === 'tomtom' ? $perDay * self::MONTH_DAYS : 0;
        // Most hoardings a day that keep everything inside the free plans.
        $maxPerDay = min($placesFrom === 'geoapify' ? intdiv($geoFree, $cost) : PHP_INT_MAX, intdiv($trafficFree, self::MONTH_DAYS),
            $placesFrom === 'tomtom' ? intdiv($searchFree, self::MONTH_DAYS) : PHP_INT_MAX);

        return [
            'per_day'          => $perDay,
            'geoapify_credits' => $credits,
            'tomtom_requests'  => $traffic,   // TomTom Traffic, a month
            'tomtom_places'    => $search,    // TomTom Search, a month
            'geoapify_ok'      => $credits <= $geoFree,
            'tomtom_ok'        => $traffic <= $trafficFree && $search <= $searchFree,
            'min_days'         => max(1, (int) ceil($hoardings / max(1, $maxPerDay))),
        ];
    }

    private static function int(string $key, int $default, int $min = 0): int
    {
        $v = Setting::get($key);

        return is_numeric($v) && (int) $v >= $min ? (int) $v : max($min, $default);
    }
}
