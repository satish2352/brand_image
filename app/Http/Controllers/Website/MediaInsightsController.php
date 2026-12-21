<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Services\Insights\HoardingTrafficService;
use App\Http\Services\Insights\MediaInsightsService;
use App\Models\ApiUsageLog;
use App\Models\MediaManagement;
use App\Support\AdminSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Media Location Insights on the media details page.
 *
 * show()     GET — the insights panel as HTML, loaded by the page with AJAX
 *            (so the page shows a loading state). Reads OUR DATABASE ONLY:
 *            the website never calls Geoapify or TomTom. Places and traffic
 *            are fetched by the daily runs, Run now or an admin's Refresh
 *            Insights, stored in MySQL, and shown from there.
 * refresh()  POST — admin only (site admin mode or the admin panel, the same
 *            check shared links use), CSRF-protected, throttled on the route.
 *            May spend API credits, within the budget.
 *
 * Responses carry HTML, a status and a message — never an API key or raw
 * provider data.
 */
class MediaInsightsController extends Controller
{
    public function __construct(private MediaInsightsService $insights) {}

    public function show(string $encodedId): JsonResponse
    {
        $id = $this->decode($encodedId);
        if ($id === null) {
            return response()->json(['ok' => false, 'message' => 'Invalid media.'], 404);
        }

        // No provider call here: a hoarding not fetched yet shows "Not Available"
        // until the next daily run (or Run now / Refresh Insights) stores its data.
        try {
            $data = $this->insights->forDisplay($id);
        } catch (Throwable $e) {
            Log::warning('Media insights unavailable', ['media_id' => $id, 'message' => $e->getMessage()]);

            return response()->json(['ok' => false, 'message' => 'Location insights are not available right now.'], 503);
        }

        if (!$data) {
            return response()->json(['ok' => false, 'message' => 'Media not found.'], 404);
        }

        $isAdmin = $this->isAdmin();

        return response()->json([
            'ok'   => true,
            'html' => view('insights.panel', [
                'insights'      => $data,
                'insightsAdmin' => $isAdmin,
                'insightsQuota' => $isAdmin ? $this->insights->quota() : null,
                'mediaId'       => $id,
            ])->render(),
        ]);
    }

    public function refresh(string $encodedId): JsonResponse
    {
        if (!$this->isAdmin()) {
            return response()->json(['ok' => false, 'message' => 'Only admins can refresh insights.'], 403);
        }

        $id = $this->decode($encodedId);
        if ($id === null) {
            return response()->json(['ok' => false, 'message' => 'Invalid media.'], 404);
        }

        try {
            $result = $this->insights->refresh($id, AdminSession::siteId() ?? session('user_id'), 'admin');
        } catch (Throwable $e) {
            Log::error('Refresh insights failed', ['media_id' => $id, 'message' => $e->getMessage()]);

            return response()->json(['ok' => false, 'message' => 'Could not refresh insights. Please try again later.'], 500);
        }

        if ($result['status'] === 'not_found') {
            return response()->json(['ok' => false, 'message' => $result['message']], 404);
        }

        return response()->json([
            'ok'      => in_array($result['status'], [ApiUsageLog::SUCCESS, ApiUsageLog::CACHE_HIT], true),
            'status'  => $result['status'],
            'message' => $result['message'],
            'quota'   => array_intersect_key($this->insights->quota(), array_flip(['provider', 'period', 'used', 'limit', 'remaining'])),
        ]);
    }

    /**
     * GET — the hoarding's stored TomTom Traffic Flow, read from MySQL only.
     * Never calls TomTom: the data is fetched and refreshed by the scheduled
     * `refresh:hoarding-traffic` command. traffic_data_available is false
     * until the first fetch has succeeded.
     */
    public function traffic(string $encodedId, HoardingTrafficService $traffic): JsonResponse
    {
        $id = $this->decode($encodedId);
        if ($id === null || !MediaManagement::where('id', $id)->where('is_deleted', 0)->exists()) {
            return response()->json(['ok' => false, 'message' => 'Media not found.'], 404);
        }

        try {
            return response()->json(['ok' => true, 'media_id' => $id] + $traffic->forDisplay($id));
        } catch (Throwable $e) {
            Log::warning('Hoarding traffic unavailable', ['media_id' => $id, 'message' => $e->getMessage()]);

            return response()->json(['ok' => false, 'message' => 'Traffic data is not available right now.'], 503);
        }
    }

    /**
     * GET — the Nearby Landmark options on the search form: places the provider
     * already returned for our hoardings, read from our own data (no API
     * request). `q` searches, `page` loads more. Optional and narrowing:
     * `city_id` (one or several towns), else `district_id`, else `state_id`.
     */
    public function nearbyPlaces(\Illuminate\Http\Request $request): JsonResponse
    {
        $cityIds = array_values(array_filter(array_map('intval', (array) $request->query('city_id', [])), fn ($id) => $id > 0));
        $term = $request->query('q');

        try {
            $scope = count($cityIds) > 1 ? [$cityIds, []]   // a shared shortlist's towns
                : app(\App\Http\Services\Insights\LandmarkResults::class)->scope(['city_id' => $cityIds[0] ?? 0] + $request->only('district_id', 'state_id'));
            if ($scope === null) {
                return response()->json(['results' => [], 'pagination' => ['more' => false]]);
            }

            return response()->json($this->insights->nearbyPlaceOptions($scope[0], is_string($term) ? mb_substr($term, 0, 100) : '',
                (int) $request->query('page', 1), $scope[1]));
        } catch (Throwable $e) {
            Log::warning('Nearby places failed', ['city_ids' => $cityIds, 'message' => $e->getMessage()]);

            return response()->json(['results' => [], 'pagination' => ['more' => false]]);
        }
    }

    private function isAdmin(): bool
    {
        return AdminSession::onSite() || AdminSession::onPanel();
    }

    private function decode(string $encodedId): ?int
    {
        $id = base64_decode($encodedId, true);

        return ($id !== false && ctype_digit($id)) ? (int) $id : null;
    }
}
