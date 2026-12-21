<?php

namespace App\Http\Controllers\Website;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use App\Http\Services\Website\HomeService;
use Illuminate\Http\Request;
use Throwable;
use Illuminate\Support\Facades\DB;
use App\Models\HomeSlider;
use App\Support\MasterCache;
use App\Support\AdminSession;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;


class HomeController extends Controller
{
    /**
     * How many hoardings the home page teaser carousel holds.
     *
     * It shows three at a time and loops, so this is about how much a visitor
     * could plausibly swipe through before using the Explore page instead —
     * not a cap on the inventory, which /explore pages through in full.
     */
    private const HOME_BILLBOARD_LIMIT = 24;

    public function __construct(private HomeService $homeService) {}

    private function getCachedAreaTypes()
    {
        return Cache::remember(
            MasterCache::AREA_TYPES,
            MasterCache::TTL,
            fn() =>
            DB::table('areatype')->where('is_active', 1)->where('is_deleted', 0)->get()
        );
    }

    private function getCachedAreaRange()
    {
        return Cache::remember(
            'home_area_range',
            300,
            fn() =>
            DB::table('media_management')
                ->where('is_deleted', 0)
                ->where('is_active', 1)
                // area_auto is a VARCHAR, so MIN()/MAX() compare it as TEXT: the old
                // 'CAST(MIN(area_auto) AS UNSIGNED)' aggregated the strings first and
                // only then cast, which returned min=1122 / max=800 — a backwards
                // range that left the size slider dead. Cast per row, then aggregate.
                ->selectRaw('MIN(CAST(area_auto AS DECIMAL(15,2))) as min_area, MAX(CAST(area_auto AS DECIMAL(15,2))) as max_area')
                ->first()
        );
    }

    public function index()
    {
        $filters = [];
        // The search-form only reads $mediaList when a category filter is set,
        // which never happens on the home page — so skip the heavy search query
        // here and hand the view a cheap empty paginator instead.
        $mediaList = new \Illuminate\Pagination\LengthAwarePaginator([], 0, 10);

        // Key and TTL come from the model so the admin writes that evict this
        // cache (HomeSliderRepository) can never target a different key.
        $sliders = Cache::remember(
            HomeSlider::CACHE_KEY,
            HomeSlider::CACHE_TTL,
            fn() =>
            HomeSlider::where('is_active', 1)->where('is_deleted', 0)->orderBy('id', 'desc')->get()
        );

        $otherMedia = Cache::remember(
            'home_other_media',
            600,
            fn() =>
            $this->homeService->getLatestOtherMediaByCategory()
        );

        $billboards = Cache::remember('home_billboards', 300, fn() =>
            DB::table('media_management as m')

            ->leftJoin('cities as city', 'city.id', '=', 'm.city_id')
            ->leftJoin('areas as a', 'a.id', '=', 'm.area_id')
            ->leftJoin('districts as d', 'd.id', '=', 'm.district_id')
            ->leftJoin('states as s', 's.id', '=', 'm.state_id')
            ->leftJoin('category as ct', 'ct.id', '=', 'm.category_id')
            ->leftJoin(DB::raw('
        (SELECT media_id, MIN(images) AS first_image
         FROM media_images
         WHERE is_deleted = 0 AND is_active = 1
         GROUP BY media_id
        ) mi
    '), 'mi.media_id', '=', 'm.id')

            ->where('m.is_deleted', 0)
            ->where('m.is_active', 1)

            // The home page carousel only ever renders Hoardings — the view
            // threw every other category away with an @if after the database
            // had already fetched, joined and hydrated it. Filtered here
            // instead, so the rows are never built in the first place.
            ->where('m.category_id', 1)

            ->select([
                'm.id',
                'm.media_title',
                'm.price',
                'm.category_id',
                'm.latitude',
                'm.longitude',
                'm.width',
                'm.height',
                'm.facing',
                // 'm.video_link',
                'ct.category_name',
                'a.area_name',
                's.state_name as state_name',
                'd.district_name as district_name',
                'city.city_name as city_name',
                // 'm.area_type',
                'a.common_stdiciar_name as common_area_name',
                'mi.first_image',
                'm.panorama_image',
                'm.is_available',
                DB::raw('ROUND(m.price / DAY(LAST_DAY(CURDATE())), 2) as per_day_price'),
                DB::raw("CASE
                    WHEN EXISTS (
                        SELECT 1 FROM media_booked_date mbd
                        WHERE mbd.media_id = m.id
                        AND mbd.is_deleted = 0
                        AND mbd.is_active = 1
                        AND mbd.to_date >= CURDATE()
                    )
                    THEN 1 ELSE 0
                END AS is_booked
            "),

            ])

            // This is a three-at-a-time teaser carousel, but it had no limit at
            // all: every active hoarding in the inventory was rendered into it,
            // each with its own image, so the home page grew heavier with every
            // record the team added. Newest first, capped.
            ->orderByDesc('m.id')
            ->limit(self::HOME_BILLBOARD_LIMIT)
            ->get()
        );

        $areaTypes = $this->getCachedAreaTypes();
        $areaRange = $this->getCachedAreaRange();

        return view('website.home', compact('mediaList', 'filters', 'sliders', 'otherMedia', 'billboards', 'areaRange', 'areaTypes'));
    }
    /** POST SEARCH - NO PARAMS IN URL */
    public function search(Request $request)
    {
        if ($request->filled('clear')) {

            session()->forget('search_filters');

            $filters = [];
            $mediaList = $this->homeService->searchMedia($filters);
            $mapMedia  = $this->homeService->getMapMarkers($filters);
            // $sizes = $this->homeService->getUniqueSizes();

            $areaRange = $this->getCachedAreaRange();
            $areaTypes = $this->getCachedAreaTypes();

            return view('website.search', compact(
                'mediaList',
                'mapMedia',
                'filters',
                'areaRange',
                'areaTypes'
            ));
        }
        $filters = $request->only([
            'category_id',
            'state_id',
            'district_id',
            'city_id',
            'area_id',
            'radius_id',
            // The Radius slider's two handles. radius_id is kept alongside them
            // for links and saved sessions from before it had two.
            'min_radius',
            'max_radius',
            'from_date',
            'to_date',
            'areatype_id',
            'available_days',
            'min_price',   // <- add
            'max_price',   // <- add
            'size_id',   //  FIXED
            'min_area',   //  add
            'max_area',    //  add
            'highway_id',     // Highway filter (single)
            'landmark_ids',   // Landmark filter (multiple, OR logic)
            'nearby_place',       // "lat,lng" of a place from the nearby-places data
            'nearby_place_name',  // its name, only to show the choice again
            'nearby_distance',    // metres around that place
            'hoarding_code'   // Sector Code, partial match
        ]);
        //  SAVE FILTERS IN SESSION
        session(['search_filters' => $filters]);
        $mediaList = $this->homeService->searchMedia($filters);

        // Lazy load POST
        if ($request->ajax()) {
            if ($mediaList->isEmpty()) {
                return '';
            }
            // Lazy-loaded pages are the same search results, so they carry the
            // shortlist ticks too — otherwise cards appended on scroll would
            // have no checkbox and could not be shared.
            return view('website.media-home-list', [
                'mediaList' => $mediaList,
                'shareable' => true,
            ])->render();
        }
        $areaTypes = $this->getCachedAreaTypes();
        $areaRange = $this->getCachedAreaRange();
        $mapMedia  = $this->homeService->getMapMarkers($filters);
        // The chosen landmark(s), each with the hoardings found near it.
        $landmarks = app(\App\Http\Services\Insights\LandmarkResults::class)->panel($filters, $mapMedia);

        return view('website.search', compact('mediaList', 'mapMedia', 'filters', 'areaRange', 'areaTypes', 'landmarks'));
    }
    public function searchView()
    {
        // Always start fresh on GET /search — don't restore old session filters
        session()->forget('search_filters');
        $filters = [];

        $mediaList = $this->homeService->searchMedia($filters);
        $mapMedia  = $this->homeService->getMapMarkers($filters);

        // $sizes = $this->homeService->getUniqueSizes();
        $areaTypes = $this->getCachedAreaTypes();
        $areaRange = $this->getCachedAreaRange();

        return view('website.search', compact('mediaList', 'mapMedia', 'filters',  'areaRange', 'areaTypes'));
    }
    public function getMediaDetails($mediaId)
    {
        $rawMediaId = $mediaId;

        try {
            $mediaId = base64_decode($mediaId);

            if (!$mediaId || !is_numeric($mediaId)) abort(404);

            $mediaId = (int) $mediaId;

            $media = $this->homeService->getMediaDetails($mediaId);

            if (!$media) abort(404);
            $orders = DB::table('order_items as oi')
                ->join('orders as o', 'o.id', '=', 'oi.order_id')
                ->where('oi.media_id', $mediaId)
                ->where('oi.is_deleted', 0)
                ->whereIn('o.payment_status', ['PAID', 'ADMIN_BOOKED'])
                ->select('oi.from_date', 'oi.to_date')
                ->get();

            // Bookings and blocks added by the vendor or admin (media_booked_date) are
            // booked too; the calendar used to show only paid orders.
            $blocked = DB::table('media_booked_date')
                ->where('media_id', $mediaId)
                ->where('is_active', 1)
                ->where('is_deleted', 0)
                ->whereDate('to_date', '>=', now()->toDateString())
                ->select('from_date', 'to_date')
                ->get();

            $orders = $orders->concat($blocked)
                ->map(fn ($r) => (object) ['from_date' => substr((string) $r->from_date, 0, 10), 'to_date' => substr((string) $r->to_date, 0, 10)])
                ->sortBy('from_date')
                ->values();

            // MERGE OVERLAPPING RANGES
            $merged = [];
            foreach ($orders as $range) {
                if (empty($merged)) {
                    $merged[] = [
                        'from_date' => $range->from_date,
                        'to_date'   => $range->to_date
                    ];
                    continue;
                }

                $lastIndex = count($merged) - 1;
                $last = $merged[$lastIndex];

                // If overlapping or touching (14-30 and 15-31)
                if ($range->from_date <= $last['to_date']) {
                    $merged[$lastIndex]['to_date'] = max($last['to_date'], $range->to_date);
                } else {
                    $merged[] = [
                        'from_date' => $range->from_date,
                        'to_date'   => $range->to_date
                    ];
                }
            }

            $bookedRanges = $merged;

            return view('website.media-details', compact('media', 'bookedRanges'));
        } catch (HttpExceptionInterface $e) {

            // abort(404) — the media simply doesn't exist (or is deleted).
            // Let it render as a real 404 instead of masking it as a redirect.
            throw $e;
        } catch (Throwable $e) {

            Log::error('Media Details Error', [
                'media_id'  => $mediaId,
                'raw_param' => $rawMediaId,
                'exception' => get_class($e),
                'message'   => $e->getMessage(),
                'file'      => $e->getFile() . ':' . $e->getLine()
            ]);

            return redirect()
                ->route('website.home')
                ->with('error', 'Unable to load media details.');
        }
    }
}
