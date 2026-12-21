<?php

namespace App\Http\Services\Insights;

use App\Models\ApiUsageLog;
use App\Models\PlaceResult;
use App\Support\ApiControl;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * All landmarks of a whole district (the same types as near hoardings: colleges,
 * hospitals, malls, parks …), so the "Nearby Landmark" search can list every one
 * and not only those within 1 km of a hoarding.
 *
 * Always from Geoapify, which can search inside a district's boundary. Saved in
 * place_results as "district:{id}", and "district:{id}:2" and on for a long list,
 * kept for services.geoapify.district_cache_days. Uses the same daily credit limit, lock
 * and request log as the hoardings' own places (log source "district").
 */
class DistrictPlacesService
{
    public const SOURCE = 'district';

    /** Places per place_results row, about 350 KB: safe for a 1 MB max_allowed_packet. */
    public const PER_ROW = 3000;

    public function __construct(
        private GeoapifyPlacesService $geoapify,
        private MediaInsightsService $insights,
    ) {}

    public static function key(int $districtId): string
    {
        return 'district:' . $districtId;
    }

    /**
     * Districts with active hoardings whose list is missing, old or of other categories;
     * most hoardings first. Only those of services.geoapify.districts, when it is set.
     */
    public function due(): Collection
    {
        $saved = PlaceResult::where('location_key', 'like', 'district:%')
            ->where('query', $this->geoapify->districtCategories())
            ->where('expires_at', '>', now())
            ->pluck('location_key')
            ->all();

        return $this->districts(config('services.geoapify.districts'))->reject(fn ($d) => in_array(self::key((int) $d->id), $saved, true))->values();
    }

    /** Every district with active hoardings, or only some: names or ids, like "Nashik,Osmanabad". */
    public function districts(?string $only = null): Collection
    {
        $only = array_filter(array_map(fn ($d) => mb_strtolower(trim($d)), explode(',', (string) $only)));

        return DB::table('districts as d')
            ->join('states as s', 's.id', '=', 'd.state_id')
            ->join('media_management as m', 'm.district_id', '=', 'd.id')
            ->where('m.is_deleted', 0)
            ->where('m.is_active', 1)
            ->groupBy('d.id', 'd.district_name', 's.state_name')
            ->orderByRaw('COUNT(*) DESC')
            ->get(['d.id', 'd.district_name', 's.state_name', DB::raw('COUNT(*) as hoardings')])
            ->when($only, fn ($all) => $all->filter(fn ($d) => array_intersect($only, array_map('mb_strtolower',
                [(string) $d->id, $d->district_name, ...GeoapifyPlacesService::districtNames($d->district_name)])))->values());
    }

    /**
     * Every district with active hoardings for the admin page: its saved list, whether
     * it is fetched automatically (`chosen`), and the last "Fetch now".
     */
    public function overview(): Collection
    {
        $lists = PlaceResult::where('location_key', 'like', 'district:%')
            ->get(['location_key', 'place_count', 'fetched_at', 'expires_at'])
            ->groupBy(fn ($r) => (int) explode(':', $r->location_key)[1]);
        $credits = ApiUsageLog::where('source', self::SOURCE)->where('status', ApiUsageLog::SUCCESS)
            ->orderBy('id')->pluck('credits_consumed', 'location_key');
        $chosen = $this->districts(config('services.geoapify.districts'))->pluck('id')->all();
        $due = $this->due()->pluck('id')->all();

        return $this->districts()->each(function ($d) use ($lists, $credits, $chosen, $due) {
            $list = $lists[$d->id] ?? null;
            $run = Cache::get(self::runKey((int) $d->id), []);
            $d->landmarks = (int) $list?->sum('place_count');
            $d->fetched_at = $list?->max('fetched_at');
            $d->expires_at = $list?->min('expires_at');
            $d->credits = $credits[self::key((int) $d->id)] ?? null;
            $d->chosen = in_array($d->id, $chosen, true);
            $d->due = in_array($d->id, $due, true);
            $d->running = $run['running'] ?? false;
            $d->ok = $run['ok'] ?? null;
            $d->message = $run['message'] ?? null;
        });
    }

    /** Whether a "Fetch now" of any district is still going. */
    public function running(): bool
    {
        return $this->districts()->contains(fn ($d) => Cache::get(self::runKey((int) $d->id))['running'] ?? false);
    }

    /** "Fetch now" was pressed. Forgotten after 20 minutes, should the server stop on the way. */
    public function started(object $district): void
    {
        Cache::put(self::runKey((int) $district->id), ['running' => true], 1200);
    }

    /** Fetch one district for the admin page, and keep the result to show there for a day. */
    public function fetchNow(object $district): void
    {
        try {
            $r = $this->refresh($district);
            if ($r['status'] === ApiUsageLog::SUCCESS) {
                $this->insights->rebuildPlaceIndex();
            }
        } catch (Throwable $e) {
            report($e);
            $r = ['status' => ApiUsageLog::FAILED, 'message' => 'Unexpected error; see the application log.'];
        }
        Cache::put(self::runKey((int) $district->id), ['running' => false, 'ok' => $r['status'] === ApiUsageLog::SUCCESS, 'message' => $r['message']], 86400);
    }

    private static function runKey(int $districtId): string
    {
        return 'insights:district-run:' . $districtId;
    }

    /**
     * Fetch and save one district's list, if the daily credits allow it.
     *
     * @param  object  $district  id, district_name, state_name
     * @return array{status: string, message: string}
     */
    public function refresh(object $district): array
    {
        if (!$this->geoapify->isConfigured()) {
            return ['status' => ApiUsageLog::NOT_CONFIGURED, 'message' => 'Geoapify API key is not configured on the server.'];
        }
        if (!ApiControl::enabled('geoapify')) {
            return ['status' => ApiUsageLog::DISABLED, 'message' => 'Geoapify requests are turned off by Super Admin.'];
        }

        try {
            // Same lock as the hoardings' places, so together they cannot pass the daily limit.
            return Cache::lock('insights:geoapify:budget-lock', 1200)->block(30, fn () => $this->fetch($district));
        } catch (LockTimeoutException) {
            return ['status' => 'busy', 'message' => 'Another Geoapify refresh is in progress.'];
        }
    }

    private function fetch(object $district): array
    {
        $quota = $this->insights->quota($this->geoapify);
        if ($quota['paused'] || $quota['remaining'] < GeoapifyPlacesService::DISTRICT_MAX_COST) {
            return ['status' => ApiUsageLog::QUOTA_BLOCKED, 'message' => $quota['paused']
                ? 'Geoapify is paused for a few minutes after refusing a request.'
                : "Not enough Geoapify credits left today ({$quota['remaining']}); a district needs up to " . GeoapifyPlacesService::DISTRICT_MAX_COST . '.'];
        }

        $res = $this->geoapify->district($district->district_name, $district->state_name);
        $this->log($district, $res);

        if (!$res['ok']) {
            if ($res['quota_exceeded']) {
                $this->insights->pause($this->geoapify);
            }

            return ['status' => $res['quota_exceeded'] ? ApiUsageLog::QUOTA_EXCEEDED : ApiUsageLog::FAILED, 'message' => (string) $res['error']];
        }

        DB::transaction(function () use ($district, $res) {
            $key = self::key((int) $district->id);
            PlaceResult::where('location_key', 'like', $key . ':%')->delete();   // the old list may have been longer

            foreach (array_chunk($res['places'], self::PER_ROW) ?: [[]] as $i => $places) {
                PlaceResult::updateOrCreate(['location_key' => $key . ($i ? ':' . ($i + 1) : '')], [
                    'provider'    => $this->geoapify->name(),
                    'query'       => $this->geoapify->districtCategories(),
                    'latitude'    => $res['lat'],
                    'longitude'   => $res['lng'],
                    'radius_m'    => null,
                    'places'      => $places,
                    'place_count' => count($places),
                    'fetched_at'  => now(),
                    'expires_at'  => now()->addDays(max(1, (int) config('services.geoapify.district_cache_days', 90))),
                ]);
            }
        });

        return ['status' => ApiUsageLog::SUCCESS, 'message' => count($res['places']) . " landmarks ({$res['credits']} credits)"
            . ($res['cut'] ? '; credit limit per district reached, some offices or other places are missing' : '')];
    }

    private function log(object $district, array $res): void
    {
        try {
            ApiUsageLog::create([
                'provider'         => $this->geoapify->name(),
                'query'            => mb_substr($district->district_name . ' district: ' . $this->geoapify->districtCategories(), 0, 500),
                'location_key'     => self::key((int) $district->id),
                'status'           => $res['ok'] ? ApiUsageLog::SUCCESS : ($res['quota_exceeded'] ? ApiUsageLog::QUOTA_EXCEEDED : ApiUsageLog::FAILED),
                'http_status'      => $res['http_status'],
                'credits_consumed' => $res['credits'],
                'result_count'     => count($res['places']),
                'error_message'    => $res['error'] !== null ? mb_substr($res['error'], 0, 500) : null,
                'duration_ms'      => $res['duration_ms'],
                'source'           => self::SOURCE,
                'requested_at'     => now(),
            ]);
        } catch (Throwable $e) {
            Log::error('Could not write district places usage log: ' . $e->getMessage());
        }
    }
}
