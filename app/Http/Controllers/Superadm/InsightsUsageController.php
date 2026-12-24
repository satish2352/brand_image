<?php

namespace App\Http\Controllers\Superadm;

use App\Http\Controllers\Controller;
use App\Http\Services\Insights\DistrictPlacesService;
use App\Http\Services\Insights\GeoapifyPlacesService;
use App\Http\Services\Insights\HoardingTrafficService;
use App\Http\Services\Insights\MediaInsightsService;
use App\Http\Services\Insights\TomTomPlacesService;
use App\Models\ApiUsageLog;
use App\Support\ApiControl;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * API Request Manager (Super Admin): Geoapify Places, TomTom Places and TomTom
 * Traffic — today's requests against each limit, on/off switches and daily
 * limits, small "run now" batches, a one-media refresh, a 14-day chart and the
 * request log. Every request still goes through the same services, so the
 * limits and switches below hold for the scheduler, the website and this page.
 */
class InsightsUsageController extends Controller
{
    /** Most hoardings one "Run now" press may fetch. It goes on in the background, so the page answers at once. */
    private const RUN_MAX = 500;

    public function __construct(
        private MediaInsightsService $insights,
        private HoardingTrafficService $traffic,
    ) {}

    public function index(Request $request, GeoapifyPlacesService $geoapify, TomTomPlacesService $tomTom, DistrictPlacesService $districts)
    {
        $settings = ApiControl::settings();
        $today = now()->startOfDay();
        $byStatus = ApiUsageLog::where('requested_at', '>=', $today)
            ->select('provider', 'status', DB::raw('COUNT(*) as n'))->groupBy('provider', 'status')->get()
            ->groupBy('provider')->map(fn ($g) => $g->pluck('n', 'status'));
        $last = ApiUsageLog::select('provider', DB::raw('MAX(requested_at) as at'))->groupBy('provider')->pluck('at', 'provider');

        $card = function (string $key, array $q, int $due) use ($byStatus, $last) {
            $s = $byStatus[$key] ?? collect();
            return $q + [
                'key'      => $key,
                'name'     => ApiControl::SERVICES[$key],
                'due'      => $due,
                'success'  => (int) ($s[ApiUsageLog::SUCCESS] ?? 0),
                'failed'   => (int) ($s[ApiUsageLog::FAILED] ?? 0) + (int) ($s[ApiUsageLog::QUOTA_EXCEEDED] ?? 0),
                'saved'    => (int) ($s[ApiUsageLog::CACHE_HIT] ?? 0),
                'blocked'  => (int) ($s[ApiUsageLog::QUOTA_BLOCKED] ?? 0) + (int) ($s[ApiUsageLog::DISABLED] ?? 0),
                'last_at'  => isset($last[$key]) ? Carbon::parse($last[$key]) : null,
            ];
        };

        $active = $this->insights->provider()->name();
        $placesDue = $this->insights->dueCount();
        $trafficShare = $this->traffic->share();
        $cards = [
            $card('geoapify', $this->insights->quota($geoapify), $active === 'geoapify' ? $placesDue : 0),
            $card('tomtom', $this->insights->quota($tomTom), $active === 'tomtom' ? $placesDue : 0),
            $card('tomtom_traffic', [
                'used'       => $trafficShare['used'],
                'limit'      => $trafficShare['limit'],
                'remaining'  => $trafficShare['remaining'],
                'today'      => $trafficShare['today'],
                'configured' => $this->traffic->isConfigured(),
                'enabled'    => ApiControl::enabled('tomtom_traffic'),
                'paused'     => false,
                'period'     => 'month',
                'max_cost'   => 1,
            ], $this->traffic->dueCount()),
        ];

        // Requests per service per day, last 14 days.
        $from = now()->subDays(13)->startOfDay();
        $rows = ApiUsageLog::where('requested_at', '>=', $from)->where('credits_consumed', '>', 0)
            ->select(DB::raw('DATE(requested_at) as d'), 'provider', DB::raw('SUM(credits_consumed) as n'))
            ->groupBy('d', 'provider')->get();
        $days = collect(range(13, 0))->map(fn ($i) => now()->subDays($i)->toDateString());
        $chart = ['labels' => $days->map(fn ($d) => Carbon::parse($d)->format('d M'))->all()];
        foreach (array_keys(ApiControl::SERVICES) as $k) {
            $chart[$k] = $days->map(fn ($d) => (int) optional($rows->first(fn ($r) => $r->d === $d && $r->provider === $k))->n)->all();
        }

        // Request log, with filters.
        $f = $request->only(['service', 'outcome', 'source', 'from', 'to', 'media']);
        $mediaIds = !empty($f['media']) ? $this->findMediaIds($f['media']) : null;
        $perPage = in_array((int) $request->per_page, [10, 25, 50, 100], true) ? (int) $request->per_page : 25;
        $logs = ApiUsageLog::query()
            ->whereIn('provider', array_keys(ApiControl::SERVICES))
            ->when(!empty($f['service']), fn ($q) => $q->where('provider', $f['service']))
            ->when(!empty($f['outcome']), fn ($q) => $q->where('status', $f['outcome']))
            ->when(!empty($f['source']), fn ($q) => $q->where('source', $f['source']))
            ->when(!empty($f['from']), fn ($q) => $q->where('requested_at', '>=', Carbon::parse($f['from'])->startOfDay()))
            ->when(!empty($f['to']), fn ($q) => $q->where('requested_at', '<=', Carbon::parse($f['to'])->endOfDay()))
            ->when($mediaIds !== null, fn ($q) => $q->whereIn('media_id', $mediaIds ?: [0]))
            ->orderByDesc('requested_at')->orderByDesc('id')
            ->paginate($perPage)->withQueryString();
        $codes = DB::table('media_management')->whereIn('id', $logs->pluck('media_id')->filter()->unique())
            ->pluck(DB::raw('COALESCE(NULLIF(hoarding_code, ""), media_code)'), 'id');

        // Automatic (cron) runs: the last 25, newest first. Empty before the migration.
        $cronRuns = \Illuminate\Support\Facades\Schema::hasTable('scheduled_run_logs')
            ? \App\Models\ScheduledRunLog::orderByDesc('started_at')->limit(25)->get()
            : collect();

        return view('superadm.insights.usage', [
            'cronRuns' => $cronRuns,
            'settings' => $settings,
            'districts' => $districts->overview(),
            'districtsOnly' => trim($settings['districts']) !== '',
            'cards'    => $cards,
            'active'   => $active,
            'chart'    => $chart,
            'logs'     => $logs,
            'codes'    => $codes,
            'filters'  => $f,
            'perPage'  => $perPage,
            'sources'  => ApiUsageLog::whereIn('provider', array_keys(ApiControl::SERVICES))->distinct()->orderBy('source')->pluck('source')->filter()->values(),
            'outcomes' => [
                ApiUsageLog::SUCCESS => 'Success', ApiUsageLog::CACHE_HIT => 'Saved data used', ApiUsageLog::FAILED => 'Failed',
                ApiUsageLog::QUOTA_BLOCKED => 'Stopped by our limit', ApiUsageLog::QUOTA_EXCEEDED => 'Refused by provider (429)',
                ApiUsageLog::DISABLED => 'Turned off', ApiUsageLog::NOT_CONFIGURED => 'Key not set', ApiUsageLog::MISSING_LOCATION => 'No location',
            ],
            'coverage' => [
                'media'    => DB::table('media_management')->where('is_deleted', 0)->where('is_active', 1)->count(),
                'places'   => DB::table('media_insights')->whereNotNull('places_fetched_at')->count(),
                'traffic'  => DB::table('hoarding_traffic_data')->whereNotNull('traffic_updated_at')->count(),
            ],
            'runMax'   => self::RUN_MAX,
            'runNow'   => ['places' => Cache::get(self::runKey('places')), 'traffic' => Cache::get(self::runKey('traffic'))],
            'located'  => $located = ApiControl::activeHoardings(),
            'plan'     => [
                'now'     => ApiControl::plan($located, $settings['traffic_refresh_days'], $settings['geoapify_places'], $settings['places_provider']),
                'room'    => ['places' => ApiControl::scheduleRoom('places'), 'traffic' => ApiControl::scheduleRoom('traffic')],
                'free'    => ApiControl::FREE_LIMITS,
                'choices' => ApiControl::PLACES_CHOICES,
            ],
            'updated'  => \App\Models\Setting::where('group', ApiControl::GROUP)->max('updated_at'),
        ]);
    }

    public function save(Request $request)
    {
        $max = 1000000;
        $data = $request->validate([
            'places_provider'            => 'required|in:geoapify,tomtom',
            'geoapify_daily_limit'       => "required|integer|min:0|max:$max",
            'tomtom_monthly_limit'       => "required|integer|min:0|max:$max",
            'tomtom_traffic_monthly_limit' => "required|integer|min:0|max:$max",
            'places_cache_days'          => 'required|integer|min:1|max:365',
            'traffic_refresh_days'       => 'required|integer|min:1|max:365',
            'run_places_every'           => 'nullable|in:' . implode(',', array_keys(ApiControl::RUN_EVERY)),
            'run_traffic_every'          => 'nullable|in:' . implode(',', array_keys(ApiControl::RUN_EVERY)),
            'run_from_hour'              => 'nullable|integer|min:0|max:23',
            'run_to_hour'                => 'nullable|integer|min:1|max:24',
            'geoapify_places'            => 'required|integer|in:' . implode(',', ApiControl::PLACES_CHOICES),
            'places_per_day'             => 'nullable|integer|min:0|max:3000',
            'traffic_per_day'            => 'nullable|integer|min:0|max:2500',
        ], [], [
            'places_per_day' => 'places hoardings per day', 'traffic_per_day' => 'traffic hoardings per day',
            'geoapify_daily_limit' => 'Geoapify daily limit', 'tomtom_monthly_limit' => 'TomTom Places monthly limit',
            'tomtom_traffic_monthly_limit' => 'TomTom Traffic monthly limit',
            'places_cache_days' => 'reuse places for', 'traffic_refresh_days' => 'refresh traffic every',
        ]);
        foreach (['places', 'traffic'] as $k) {
            // The box shows today's automatic number when none is set; saving it unchanged keeps it automatic.
            $n = (int) ($data[$k . '_per_day'] ?? 0);
            $shownAuto = (int) $request->input($k . '_per_day_auto', -1); // -1 = a number was already set
            // Equal to the automatic number for the days being saved → stays automatic, so it keeps following the hoardings.
            $days = (int) $data[$k === 'places' ? 'places_cache_days' : 'traffic_refresh_days'];
            $autoForDays = (int) ceil(ApiControl::activeHoardings() / max(1, $days));
            $data[$k . '_per_day'] = ($n <= 0 || ($shownAuto > 0 && $n === $shownAuto) || $n === $autoForDays) ? 0 : $n;
        }
        $data['run_places_every'] = 'daily'; // the places run is always once a day
        $data['run_traffic_every'] = 'daily'; // the traffic run is always once a day
        $data['fetch_on_view'] = false;       // the website never calls the providers
        $data['run_from_hour'] = (int) ($data['run_from_hour'] ?? 0);
        $data['run_to_hour'] = (int) ($data['run_to_hour'] ?? 24);
        foreach (['geoapify_enabled', 'tomtom_enabled', 'tomtom_traffic_enabled', 'places_auto', 'traffic_auto', 'spread_evenly'] as $k) {
            $data[$k] = $request->boolean($k);
        }

        ApiControl::save($data);
        Log::info('API Request Manager settings changed', ['admin' => session('user_id'), 'settings' => $data]);

        return redirect()->route('media.insights.usage')->with('success', 'API settings saved. They apply to the next request.');
    }

    /** Which districts' landmarks the daily run fetches: all with hoardings, or the ticked ones. */
    public function saveDistricts(Request $request, DistrictPlacesService $districts)
    {
        $data = $request->validate([
            'mode'        => 'required|in:all,chosen',
            'districts'   => 'required_if:mode,chosen|array',
            'districts.*' => 'integer',
        ], ['districts.required_if' => 'Tick at least one district, or choose every district with hoardings.']);

        $ids = $data['mode'] === 'all' ? [] : $districts->districts()->pluck('id')->intersect($data['districts'])->values()->all();
        if ($data['mode'] === 'chosen' && !$ids) {
            return back()->with('error', 'Tick at least one district with hoardings.');
        }
        ApiControl::save(['districts' => implode(',', $ids)]);
        Log::info('District landmarks settings changed', ['admin' => session('user_id'), 'districts' => $ids ?: 'all']);

        return redirect()->to(route('media.insights.usage') . '#amDistricts')->with('success', $ids
            ? 'Saved. The daily run fetches the landmarks of ' . count($ids) . ' chosen ' . \Illuminate\Support\Str::plural('district', count($ids)) . '.'
            : 'Saved. The daily run fetches the landmarks of every district with hoardings.');
    }

    /** Fetch one district's landmarks now. It can take minutes, so it goes on after the answer is sent. */
    public function fetchDistrict(int $id, DistrictPlacesService $districts, GeoapifyPlacesService $geoapify)
    {
        $district = $districts->districts((string) $id)->first();
        $stop = match (true) {
            !$district                          => 'This district has no active hoarding.',
            !$geoapify->isConfigured()          => 'The Geoapify API key is not set on the server.',
            !ApiControl::enabled('geoapify')    => 'Geoapify is turned off. Turn it on first.',
            $districts->running()               => 'Another district is being fetched. Try again when it is done.',
            default                             => null,
        };
        if ($stop) {
            return response()->json(['message' => $stop], 422);
        }

        $districts->started($district);
        self::afterAnswer(fn () => $districts->fetchNow($district));

        return response()->json(['ok' => true]);
    }

    public function districtStatus(DistrictPlacesService $districts)
    {
        return response()->json(['running' => $districts->running()]);
    }

    /** Fetch nearby places for hoardings that are due, now (active provider), in the background. */
    public function runPlaces(Request $request)
    {
        $n = (int) $request->validate(['count' => 'required|integer|min:1|max:' . self::RUN_MAX])['count'];
        $quota = $this->insights->quota();
        if (!$quota['enabled']) {
            return back()->with('error', ApiControl::SERVICES[$quota['provider']] . ' is turned off. Turn it on first.');
        }

        $ids = $this->insights->dueForRefresh(min($n, intdiv($quota['remaining'], max(1, $quota['max_cost']))));
        if (!$ids) {
            return back()->with('success', $quota['remaining'] < $quota['max_cost'] ? 'Today\'s limit is reached; nothing was sent.' : 'No hoarding is due for nearby places.');
        }
        $adminId = session('user_id');

        return $this->inBackground('places', 'Nearby places', count($ids), function () use ($ids, $adminId) {
            $tally = [];
            foreach ($ids as $id) {
                $r = $this->insights->refresh($id, $adminId, 'admin_batch');
                $tally[$r['status']] = ($tally[$r['status']] ?? 0) + 1;
                if (in_array($r['status'], [ApiUsageLog::QUOTA_BLOCKED, ApiUsageLog::QUOTA_EXCEEDED, ApiUsageLog::DISABLED], true)) {
                    break;
                }
            }

            return $this->summary($tally);
        });
    }

    /** Fetch TomTom traffic for hoardings that are due, now, in the background. */
    public function runTraffic(Request $request)
    {
        $n = (int) $request->validate(['count' => 'required|integer|min:1|max:' . self::RUN_MAX])['count'];
        if (!ApiControl::enabled('tomtom_traffic')) {
            return back()->with('error', 'TomTom Traffic is turned off. Turn it on first.');
        }

        $ids = $this->traffic->dueQuery()->orderByDesc('m.id')->limit(min($n, $this->traffic->remainingToday()))->pluck('m.id');
        if ($ids->isEmpty()) {
            return back()->with('success', $this->traffic->remainingToday() <= 0 ? 'Today\'s share of the monthly limit is used; nothing was sent.' : 'No hoarding is due for traffic.');
        }
        $adminId = session('user_id');

        return $this->inBackground('traffic', 'Traffic', $ids->count(), function () use ($ids, $adminId) {
            $tally = [];
            foreach ($ids as $i => $id) {
                if ($i) {
                    usleep($this->traffic->requestDelayMs() * 1000);
                }
                $r = $this->traffic->fetchAndStore((int) $id, 'admin_batch', $adminId);
                $tally[$r['status']] = ($tally[$r['status']] ?? 0) + 1;
                if (in_array($r['status'], ['disabled', 'limit'], true) || $r['http_status'] === 429) {
                    break;
                }
            }

            return $this->summary($tally);
        });
    }

    /**
     * Run a "Run now" batch after the answer is sent, so hundreds of hoardings do not time
     * the page out. One batch of each kind at a time; its result is shown under Run now.
     */
    private function inBackground(string $kind, string $label, int $count, \Closure $work)
    {
        $key = self::runKey($kind);
        $now = Cache::get($key);
        if (($now['running'] ?? false) && now()->lt(Carbon::parse($now['started_at'])->addHour())) {
            return back()->with('error', "{$label}: the last Run now is still going. Wait for it to finish; its result shows under Run now.");
        }
        Cache::put($key, ['running' => true, 'count' => $count, 'started_at' => now()->toIso8601String()], now()->addDay());

        self::afterAnswer(function () use ($key, $count, $work) {
            try {
                $result = $work();
            } catch (\Throwable $e) {
                report($e);
                $result = 'stopped by an unexpected error; see the application log';
            }
            Cache::put($key, ['running' => false, 'count' => $count, 'finished_at' => now()->toIso8601String(), 'result' => $result], now()->addDays(7));
        });

        return back()->with('success', "{$label}: started for " . number_format($count) . ' ' . \Illuminate\Support\Str::plural('hoarding', $count)
            . ' in the background. Reload the page in a minute or two: the result shows under Run now, and each request in the Request log.');
    }

    /**
     * Do $work once, after the answer has gone to the browser, however long it takes.
     * Terminating callbacks stay registered, so the flag stops a later request handled
     * by the same process (tests, long-running workers) from running it again.
     */
    private static function afterAnswer(\Closure $work): void
    {
        $done = false;
        app()->terminating(function () use (&$done, $work) {
            if ($done) {
                return;
            }
            $done = true;
            ignore_user_abort(true);
            set_time_limit(0);
            $work();
        });
    }

    private static function runKey(string $kind): string
    {
        return 'insights:run-now:' . $kind;
    }

    /** Refresh one hoarding (by code or id): nearby places and traffic. */
    public function runOne(Request $request)
    {
        $data = $request->validate(['media' => 'required|string|max:50', 'what' => 'required|in:places,traffic,both']);
        $ids = $this->findMediaIds($data['media']);
        if (count($ids) !== 1) {
            return back()->withInput()->with('error', $ids ? 'More than one media matches "' . $data['media'] . '". Use the full code.' : 'No media found for "' . $data['media'] . '".');
        }
        $id = $ids[0];
        $out = [];
        if ($data['what'] !== 'traffic') {
            $out[] = 'Places: ' . $this->insights->refresh($id, session('user_id'), 'admin')['message'];
        }
        if ($data['what'] !== 'places') {
            $out[] = 'Traffic: ' . $this->traffic->fetchAndStore($id, 'admin', session('user_id'))['message'];
        }

        return back()->with('success', $data['media'] . ' — ' . implode(' ', $out));
    }

    /** Lift the few-minute pause that follows a 429 from Geoapify or TomTom Places. */
    public function clearPause(Request $request, GeoapifyPlacesService $geoapify, TomTomPlacesService $tomTom)
    {
        $this->insights->clearPause($request->input('service') === 'tomtom' ? $tomTom : $geoapify);

        return back()->with('success', 'Pause lifted. The next request goes to the provider.');
    }

    private function findMediaIds(string $term): array
    {
        $term = trim($term);

        return DB::table('media_management')->where('is_deleted', 0)
            ->where(fn ($q) => $q->where('hoarding_code', $term)->orWhere('media_code', $term)->when(ctype_digit($term), fn ($w) => $w->orWhere('id', (int) $term)))
            ->limit(5)->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    private function summary(array $tally): string
    {
        $label = [ApiUsageLog::SUCCESS => 'updated', ApiUsageLog::CACHE_HIT => 'used saved data', ApiUsageLog::FAILED => 'failed',
            ApiUsageLog::QUOTA_BLOCKED => 'stopped by the limit', ApiUsageLog::QUOTA_EXCEEDED => 'refused by the provider', ApiUsageLog::DISABLED => 'turned off',
            ApiUsageLog::MISSING_LOCATION => 'no location', 'limit' => 'stopped by the limit', 'disabled' => 'turned off', 'invalid_location' => 'no location'];

        return collect($tally)->map(fn ($n, $s) => $n . ' ' . ($label[$s] ?? str_replace('_', ' ', $s)))->implode(', ');
    }
}
