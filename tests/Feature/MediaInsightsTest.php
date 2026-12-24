<?php

namespace Tests\Feature;

use App\Http\Services\Insights\InsightOverrideService;
use App\Http\Services\Insights\LandmarkResults;
use App\Http\Services\Insights\MediaInsightsService;
use App\Http\Services\Insights\MediaScoringService;
use App\Jobs\EnrichMediaInsightsJob;
use App\Models\ApiUsageLog;
use App\Models\MediaInsight;
use App\Models\PlaceResult;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * Media Location Insights — Geoapify (default) and SerpApi providers, budget
 * controls, refresh rules, batch/queue processing and the detail-page panel.
 *
 * Runs on the in-memory SQLite test database with only the tables it needs,
 * and every provider call is faked — these tests never spend real credits.
 */
class MediaInsightsTest extends TestCase
{
    private const GEO_KEY  = 'geo-test-key-0123456789abcdef';
    private const SERP_KEY = 'serp-test-key-0123456789abcdef';

    // A hoarding in Nashik and points around it.
    private const LAT = 20.0061;
    private const LNG = 73.7379;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.insights.places_provider'    => 'geoapify',
            'services.geoapify.key'                => self::GEO_KEY,
            'services.geoapify.base_url'           => 'https://api.geoapify.com',
            'services.geoapify.radius'             => 1000,
            'services.geoapify.limit'              => 60,
            'services.geoapify.daily_credit_limit' => 2500,
            'services.serpapi.key'                 => self::SERP_KEY,
            'services.serpapi.monthly_limit'       => 250,
            'cache.default'                        => 'array',
            // The all-towns place list uses the file store: keep tests out of the real one.
            'cache.stores.file'                    => ['driver' => 'array'],
        ]);

        $this->createSchema();
        $this->seedMasters();
    }

    /* ============================ GEOAPIFY ============================ */

    public function test_website_shows_stored_data_only_and_never_calls_the_api(): void
    {
        $this->fakeGeoapify();
        $id = $this->media();

        // Not fetched yet: the page says so and does NOT call Geoapify.
        $first = $this->getJson($this->url("/media-details/{$this->enc($id)}/insights"));
        $first->assertOk()->assertJson(['ok' => true]);
        $this->assertStringContainsString('Nearby places have not been fetched', $first->json('html'));
        Http::assertNothingSent();

        // The daily run stores the places in our database ...
        app(MediaInsightsService::class)->refresh($id, null, 'scheduler');
        Http::assertSentCount(1);

        // ... and every page view shows them from there, with no more API calls.
        $again = $this->getJson($this->url("/media-details/{$this->enc($id)}/insights"));
        $this->getJson($this->url("/media-details/{$this->enc($id)}/insights"));
        Http::assertSentCount(1);
        $html = $again->json('html');
        $this->assertStringContainsString('KTHM College', $html);
        $this->assertStringContainsString('Estimated Daily Traffic', $html);
        $this->assertStringNotContainsString('Refresh Insights', $html);     // guests: no button
        $this->assertStringNotContainsString(self::GEO_KEY, $html);
    }

    public function test_page_view_never_fetches_even_if_the_old_setting_is_on(): void
    {
        Http::fake();
        $id = $this->media();

        // An old .env / saved setting can no longer turn fetching on for page views.
        config(['services.insights.fetch_on_view' => true]);
        $html = $this->getJson($this->url("/media-details/{$this->enc($id)}/insights"))->json('html');
        $this->assertStringContainsString('Nearby places have not been fetched', $html);
        $this->assertFalse(\App\Support\ApiControl::settings()['fetch_on_view']);

        Http::assertNothingSent();
    }

    public function test_each_hoarding_shows_only_its_own_places(): void
    {
        // Two hoardings ~3 km apart; the fake answers each request with places
        // around the coordinates it was actually asked about.
        Http::fake(function (HttpRequest $r) {
            [, $lng, $lat] = array_map('floatval', explode(',', str_replace('circle:', ',', $r['filter'])));
            $tag = $lat > 20.0 ? 'North' : 'South';

            return Http::response(['type' => 'FeatureCollection', 'features' => [
                $this->feature("$tag College", ['education.college'], $lat + 0.001, $lng),
                $this->feature("$tag Mall", ['commercial.shopping_mall'], $lat, $lng + 0.001),
                $this->feature("$tag Hospital", ['healthcare.hospital'], $lat - 0.001, $lng),
            ]]);
        });
        $north = $this->media(['latitude' => 20.0061, 'longitude' => 73.7379]);
        $south = $this->media(['latitude' => 19.9790, 'longitude' => 73.7379]);
        app(MediaInsightsService::class)->refresh($north, null, 'scheduler');   // stored first,
        app(MediaInsightsService::class)->refresh($south, null, 'scheduler');   // then shown

        $htmlNorth = $this->getJson($this->url("/media-details/{$this->enc($north)}/insights"))->json('html');
        $htmlSouth = $this->getJson($this->url("/media-details/{$this->enc($south)}/insights"))->json('html');

        $this->assertStringContainsString('North College', $htmlNorth);
        $this->assertStringNotContainsString('South', $htmlNorth);
        $this->assertStringContainsString('South College', $htmlSouth);
        $this->assertStringNotContainsString('North', $htmlSouth);

        Http::assertSent(fn(HttpRequest $r) => $r['filter'] === 'circle:73.738,20.006,1000');
        Http::assertSent(fn(HttpRequest $r) => $r['filter'] === 'circle:73.738,19.979,1000');
        $this->assertSame([$north, $south], MediaInsight::orderBy('media_id')->pluck('media_id')->all());
    }

    public function test_geoapify_request_uses_documented_parameters(): void
    {
        $this->fakeGeoapify();
        $id = $this->media();

        $this->assertSame('success', app(MediaInsightsService::class)->refresh($id)['status']);

        Http::assertSent(function (HttpRequest $r) {
            return str_starts_with($r->url(), 'https://api.geoapify.com/v2/places')
                && $r['filter'] === 'circle:73.738,20.006,1000'           // longitude first, rounded
                && $r['bias'] === 'proximity:73.738,20.006'
                && $r['limit'] == 60
                && str_contains($r['categories'], 'education.school')
                && str_contains($r['categories'], 'healthcare.hospital')
                && $r['apiKey'] === self::GEO_KEY;
        });
    }

    public function test_successful_fetch_stores_places_per_hoarding_with_distances(): void
    {
        $this->fakeGeoapify();
        $id = $this->media();

        $out = app(MediaInsightsService::class)->refresh($id);

        $this->assertSame('success', $out['status']);
        $log = ApiUsageLog::where('status', 'success')->first();
        $this->assertSame('geoapify', $log->provider);
        $this->assertSame(1, (int) $log->credits_consumed);                // 6 features → 1 credit
        $this->assertSame(1, PlaceResult::count());

        $places = MediaInsight::where('media_id', $id)->first()->nearby_places;
        // Duplicate dropped; the ~1.5 km feature is outside this hoarding's 1 km.
        $this->assertCount(4, $places);
        $this->assertSame('KTHM College', $places[0]['title']);            // nearest first
        $this->assertSame('College', $places[0]['category']);
        $this->assertArrayHasKey('distance_m', $places[0]);
        $this->assertLessThanOrEqual(1000, max(array_column($places, 'distance_m')));
        // An unnamed park is kept, with no invented name.
        $park = collect($places)->firstWhere('category', 'Park');
        $this->assertNotNull($park);
        $this->assertArrayNotHasKey('title', $park);
        $this->assertStringNotContainsString(self::GEO_KEY, json_encode(PlaceResult::first()->toArray()));

        $view = app(MediaInsightsService::class)->forDisplay($id);
        $this->assertNotNull($view['points']['premium']['value']);
        $this->assertSame('inferred', $view['points']['audience']['status']);
        $this->assertNotEmpty($view['points']['recommendation']['value']);
        $this->assertSame('Powered by Geoapify', $view['attribution']['text']);
    }

    public function test_credits_follow_the_20_places_per_credit_rule(): void
    {
        $features = [];
        for ($i = 0; $i < 45; $i++) {
            $features[] = $this->feature("Place $i", ['office.company'], self::LAT + $i * 0.00005, self::LNG);
        }
        Http::fake(['api.geoapify.com/*' => Http::response(['type' => 'FeatureCollection', 'features' => $features])]);

        app(MediaInsightsService::class)->refresh($this->media());

        $this->assertSame(3, (int) ApiUsageLog::first()->credits_consumed);   // ceil(45 / 20)
    }

    public function test_no_places_found_is_shown_clearly(): void
    {
        Http::fake(['api.geoapify.com/*' => Http::response(['type' => 'FeatureCollection', 'features' => []])]);
        $id = $this->media();

        app(MediaInsightsService::class)->refresh($id);
        $html = $this->getJson($this->url("/media-details/{$this->enc($id)}/insights"))->json('html');

        $this->assertStringContainsString('No nearby places found within 1000 m', $html);
        $this->assertSame(1, (int) ApiUsageLog::first()->credits_consumed);
    }

    public function test_invalid_key_fails_cleanly_and_costs_nothing(): void
    {
        Http::fake(['api.geoapify.com/*' => Http::response(['statusCode' => 401, 'error' => 'Unauthorized', 'message' => 'Invalid apiKey'], 401)]);
        $id = $this->media();

        $out = app(MediaInsightsService::class)->refresh($id);

        $this->assertSame('failed', $out['status']);
        $this->assertStringContainsString('rejected the API key', $out['message']);
        $log = ApiUsageLog::first();
        $this->assertSame(401, (int) $log->http_status);
        $this->assertSame(0, (int) $log->credits_consumed);
        $this->assertSame(1, (int) MediaInsight::where('media_id', $id)->value('failed_attempts'));
        $this->assertNull(MediaInsight::where('media_id', $id)->first()->nearby_places);   // → "Not Available"
    }

    public function test_provider_429_pauses_further_calls(): void
    {
        Http::fake(['api.geoapify.com/*' => Http::response(['message' => 'Too Many Requests'], 429)]);
        $svc = app(MediaInsightsService::class);

        $first = $svc->refresh($this->media());
        $second = $svc->refresh($this->media(['latitude' => 19.99, 'longitude' => 73.77]));

        $this->assertSame('quota_exceeded', $first['status']);
        $this->assertSame('quota_blocked', $second['status']);
        Http::assertSentCount(1);
    }

    public function test_timeout_is_handled_and_key_is_scrubbed(): void
    {
        Http::fake(['api.geoapify.com/*' => fn() => throw new ConnectionException(
            'cURL error 28: timed out for https://api.geoapify.com/v2/places?apiKey=' . self::GEO_KEY)]);

        $out = app(MediaInsightsService::class)->refresh($this->media());

        $this->assertSame('failed', $out['status']);
        $this->assertStringNotContainsString(self::GEO_KEY, $out['message']);
        $this->assertStringNotContainsString(self::GEO_KEY, (string) ApiUsageLog::first()->error_message);
    }

    public function test_api_failure_keeps_showing_saved_places(): void
    {
        // First call succeeds, the next one fails.
        Http::fake(['api.geoapify.com/*' => Http::sequence()
            ->push($this->geoapifyBody())
            ->push([], 500)]);
        $id = $this->media();
        $svc = app(MediaInsightsService::class);
        $this->assertSame('success', $svc->refresh($id)['status']);

        // The saved result expires, so the next refresh calls the (now failing) API.
        PlaceResult::query()->update(['expires_at' => now()->subDay()]);

        $out = $svc->refresh($id);

        $this->assertSame('failed', $out['status']);
        $this->assertStringContainsString('Showing previously saved data', $out['message']);
        $this->assertCount(4, $svc->forDisplay($id)['places']);
    }

    public function test_hoardings_at_the_same_spot_share_one_call(): void
    {
        $this->fakeGeoapify();
        $a = $this->media();
        $b = $this->media(['latitude' => 20.0063, 'longitude' => 73.7382]);   // same ~110 m cell

        $svc = app(MediaInsightsService::class);
        $this->assertSame('success', $svc->refresh($a)['status']);
        $this->assertSame('cache_hit', $svc->refresh($b)['status']);

        Http::assertSentCount(1);
        // Each hoarding still has its own distances.
        $da = MediaInsight::where('media_id', $a)->first()->nearby_places[0]['distance_m'];
        $db = MediaInsight::where('media_id', $b)->first()->nearby_places[0]['distance_m'];
        $this->assertNotSame($da, $db);
    }

    public function test_daily_budget_blocks_before_spending(): void
    {
        $this->fakeGeoapify();
        $this->spend('geoapify', 2498, now());                 // 2 left, a request may cost 3

        $out = app(MediaInsightsService::class)->refresh($this->media());

        $this->assertSame('quota_blocked', $out['status']);
        Http::assertNothingSent();
    }

    public function test_yesterdays_credits_do_not_count_today(): void
    {
        $this->fakeGeoapify();
        $this->spend('geoapify', 2500, now()->subDay());

        $this->assertSame('success', app(MediaInsightsService::class)->refresh($this->media())['status']);
    }

    public function test_missing_coordinates_skip_the_api(): void
    {
        Http::fake();
        $id = $this->media(['latitude' => null, 'longitude' => null, 'address' => null]);

        $out = app(MediaInsightsService::class)->refresh($id);

        Http::assertNothingSent();
        $this->assertSame('missing_location', $out['status']);
        $this->assertFalse(app(MediaInsightsService::class)->forDisplay($id)['has_location']);
        $this->assertNotContains($id, app(MediaInsightsService::class)->dueForRefresh(100));
    }

    public function test_unconfigured_key_does_not_call_the_api(): void
    {
        config(['services.geoapify.key' => '']);
        Http::fake();

        $out = app(MediaInsightsService::class)->refresh($this->media());

        $this->assertSame('not_configured', $out['status']);
        Http::assertNothingSent();
    }

    /* ============================ REFRESH RULES ============================ */

    public function test_latest_hoardings_are_fetched_first(): void
    {
        $this->fakeGeoapify();
        $svc = app(MediaInsightsService::class);
        $old = $this->media();
        $mid = $this->media(['latitude' => 19.99, 'longitude' => 73.77]);
        $new = $this->media(['latitude' => 19.95, 'longitude' => 73.80]);

        // Never fetched: latest first, then older.
        $this->assertSame([$new, $mid, $old], $svc->dueForRefresh(100));
        $this->assertSame([$new], $svc->dueForRefresh(1));

        // Never-fetched still come before expired ones; expired are latest first too.
        foreach ([$old, $mid, $new] as $id) {
            $svc->refresh($id);
        }
        MediaInsight::whereIn('media_id', [$old, $new])->update(['places_expires_at' => now()->subMinute()]);
        $newest = $this->media(['latitude' => 19.97, 'longitude' => 73.79]);
        $this->assertSame([$newest, $new, $old], $svc->dueForRefresh(100));
    }

    public function test_moved_or_expired_hoardings_become_due_again(): void
    {
        $this->fakeGeoapify();
        $svc = app(MediaInsightsService::class);
        $moved = $this->media();
        $expired = $this->media(['latitude' => 19.99, 'longitude' => 73.77]);
        $fresh = $this->media(['latitude' => 19.95, 'longitude' => 73.80]);
        foreach ([$moved, $expired, $fresh] as $id) {
            $svc->refresh($id);
        }
        $this->assertSame([], $svc->dueForRefresh(100));

        DB::table('media_management')->where('id', $moved)->update(['latitude' => 20.0200]);
        MediaInsight::where('media_id', $expired)->update(['places_expires_at' => now()->subMinute()]);

        $this->assertEqualsCanonicalizing([$moved, $expired], $svc->dueForRefresh(100));

        // The moved hoarding gets a new lookup for its new location.
        $this->assertSame('success', $svc->refresh($moved)['status']);
        $this->assertSame(2, PlaceResult::count() - 2);
    }

    public function test_repeatedly_failing_hoarding_waits_a_day(): void
    {
        Http::fake(['api.geoapify.com/*' => Http::response([], 500)]);
        $svc = app(MediaInsightsService::class);
        $id = $this->media();

        for ($i = 0; $i < MediaInsightsService::MAX_FAILED_ATTEMPTS; $i++) {
            $svc->refresh($id);
        }

        $this->assertNotContains($id, $svc->dueForRefresh(100));

        MediaInsight::where('media_id', $id)->update(['last_attempt_at' => now()->subDays(2)]);
        $this->assertContains($id, $svc->dueForRefresh(100));
    }

    /* ============================ BATCH / QUEUE ============================ */

    public function test_enrich_command_queues_due_hoardings_within_budget(): void
    {
        Queue::fake();
        foreach (range(1, 5) as $i) {
            $this->media(['latitude' => 19.9 + $i / 100, 'longitude' => 73.7]);
        }
        // 9 credits left → at most 3 requests of up to 3 credits. A fixed --limit
        // leaves out the even daily spread, so only the credit budget caps it.
        $this->spend('geoapify', 2491, now());

        $this->artisan('insights:enrich', ['--limit' => 10])->assertSuccessful();

        Queue::assertPushed(EnrichMediaInsightsJob::class, 3);
        Queue::assertPushedOn('insights', EnrichMediaInsightsJob::class);
    }

    public function test_enrich_command_dry_run_queues_nothing(): void
    {
        Queue::fake();
        $this->media();

        $this->artisan('insights:enrich', ['--dry-run' => true])
            ->expectsOutputToContain('1 hoarding(s) due')
            ->assertSuccessful();

        Queue::assertNothingPushed();
    }

    public function test_job_retries_temporary_failures_but_not_budget_blocks(): void
    {
        $svc = app(MediaInsightsService::class);

        Http::fake(['api.geoapify.com/*' => Http::response([], 503)]);
        $threw = false;
        try {
            (new EnrichMediaInsightsJob($this->media()))->handle($svc);
        } catch (RuntimeException $e) {
            $threw = true;
        }
        $this->assertTrue($threw, 'A 503 should be retried by the queue.');

        $this->spend('geoapify', 2500, now());
        (new EnrichMediaInsightsJob($this->media(['latitude' => 19.99, 'longitude' => 73.77])))->handle($svc);
        $this->assertSame(1, ApiUsageLog::where('status', 'quota_blocked')->where('source', 'scheduler')->count());
    }

    /* ============================ ACCESS ============================ */

    public function test_guests_cannot_refresh(): void
    {
        Http::fake();
        $id = $this->media();

        $this->postJson($this->url("/media-details/{$this->enc($id)}/insights/refresh"))->assertStatus(403);

        Http::assertNothingSent();
        $this->assertSame(0, ApiUsageLog::count());
    }

    public function test_site_admin_refresh_response_has_no_key(): void
    {
        $this->fakeGeoapify();
        $id = $this->media();

        $res = $this->withSession(['site_admin_id' => 1])
            ->postJson($this->url("/media-details/{$this->enc($id)}/insights/refresh"));

        $res->assertOk()->assertJson(['ok' => true, 'status' => 'success']);
        $this->assertStringNotContainsString(self::GEO_KEY, $res->getContent());

        $html = $this->withSession(['site_admin_id' => 1])
            ->getJson($this->url("/media-details/{$this->enc($id)}/insights"))->json('html');
        // No refresh button or credits line on the website: refreshing is in API Request Manager.
        $this->assertStringNotContainsString('Refresh Insights', $html);
        $this->assertStringNotContainsString('credits used', $html);
        $this->assertStringNotContainsString('This hoarding has no latitude/longitude', $html);   // it has one
        $this->assertStringNotContainsString('Powered by Geoapify', $html); // attribution line removed from the panel
        $this->assertStringContainsString('KTHM College', $html);
        $this->assertStringNotContainsString(self::GEO_KEY, $html);
    }

    public function test_panel_admin_can_refresh(): void
    {
        $this->fakeGeoapify();

        $this->withSession(['user_id' => 1])
            ->postJson($this->url("/media-details/{$this->enc($this->media())}/insights/refresh"))
            ->assertOk()
            ->assertJsonPath('status', 'success');
    }

    /* ============================ SERPAPI PROVIDER ============================ */

    public function test_serpapi_provider_still_works_with_its_monthly_budget(): void
    {
        config(['services.insights.places_provider' => 'serpapi']);
        Http::fake([
            'serpapi.com/account.json*' => Http::response(['total_searches_left' => 200, 'api_key' => self::SERP_KEY]),
            'serpapi.com/search.json*'  => Http::response([
                'search_metadata' => ['id' => 'abc', 'status' => 'Success'],
                'local_results'   => [
                    ['title' => 'City Centre Mall', 'place_id' => 'p1', 'type' => 'Shopping mall', 'rating' => 4.4, 'reviews' => 12000,
                        'gps_coordinates' => ['latitude' => 20.0070, 'longitude' => 73.7390]],
                    ['title' => 'KTHM College', 'place_id' => 'p2', 'type' => 'College', 'rating' => 4.1, 'reviews' => 900,
                        'gps_coordinates' => ['latitude' => 20.0050, 'longitude' => 73.7370]],
                    ['title' => 'Hotel Express Inn', 'place_id' => 'p3', 'type' => 'Hotel', 'rating' => 4.3, 'reviews' => 6000,
                        'gps_coordinates' => ['latitude' => 20.0080, 'longitude' => 73.7400]],
                ],
            ]),
        ]);
        $svc = app(MediaInsightsService::class);

        $this->assertSame('success', $svc->refresh($id = $this->media())['status']);
        $this->assertSame('serpapi', ApiUsageLog::where('status', 'success')->value('provider'));
        $this->assertSame('estimated', $svc->forDisplay($id)['points']['premium']['status']);

        $this->spend('serpapi', 250, now());
        $this->assertSame('quota_blocked', $svc->refresh($this->media(['latitude' => 19.99, 'longitude' => 73.77]))['status']);
    }

    /* ============================ VISIBILITY SCORE ============================ */

    public function test_visibility_points_for_lighting_and_road(): void
    {
        // 200 sq ft = 2 points, facing recorded = 1; the rest is lighting + road.
        $score = fn(?string $light, ?string $area, ?int $highway = null) => app(MediaScoringService::class)->visibility([
            'width' => 20, 'height' => 10, 'facing' => 'West Side',
            'illumination_name' => $light, 'areatype_name' => $area, 'highway_id' => $highway,
        ])['score'];

        $this->assertSame(3.0 + 2 + 3, $score('Front Lit', 'Highway'));
        $this->assertSame(3.0 + 2 + 3, $score('Back Lit', 'Urbun'));      // spelt this way in the master
        $this->assertSame(3.0 + 2 + 2, $score('Top Lit', 'Rural'));
        $this->assertSame(3.0 + 1 + 3, $score('Non-Lit', 'Urban'));
        $this->assertSame(3.0 + 1 + 2, $score('Non-Lit', 'Rural'));
        $this->assertSame(3.0 + 1 + 3, $score('Non-Lit', 'Rural', 5));    // rural, but on a highway
        $this->assertSame(3.0, $score(null, null));                       // not recorded = 0
    }

    public function test_scores_saved_with_older_rules_are_recalculated_once(): void
    {
        Http::fake();
        $id = $this->media();   // 200 sq ft, Front Lit, Urban, facing → 2 + 2 + 3 + 1
        $svc = app(MediaInsightsService::class);
        $this->assertSame(8.0, $svc->forDisplay($id)['points']['visibility']['value']);

        // As saved before the rules changed: the old score and no rules version.
        $old = fn() => DB::table('media_insights')->where('media_id', $id)->update(['visibility_score' => 7, 'details' => json_encode(['visibility' => []])]);
        $old();
        $this->assertSame(8.0, $svc->forDisplay($id)['points']['visibility']['value']);
        $svc->forDisplay($id);
        $this->assertSame(1, DB::table('media_insight_history')->where('media_id', $id)->where('field', 'visibility')->count());

        // Super Admin's AI Insights modal shows the new score too.
        $old();
        $this->assertSame(8.0, app(InsightOverrideService::class)->snapshot($id)['calculated']['visibility']);
        Http::assertNothingSent();
    }

    /* ============================ NEARBY LANDMARK SEARCH ============================ */

    public function test_nearby_landmarks_are_offered_without_a_town(): void
    {
        $this->nearbyTowns();

        $all = $this->getJson($this->url('/ajax/nearby-places'))->assertOk();
        $this->assertSame(
            ['Apollo Hospital (Hospital) – Nashik', 'KTHM College (College) – Nashik', 'Phoenix Mall (Mall) – Pune'],
            array_column($all->json('results'), 'text')
        );
        $this->assertSame(['id' => '20.0063,73.7381', 'text' => 'KTHM College (College) – Nashik', 'name' => 'KTHM College',
            'category' => 'College', 'detail' => 'College · Nashik'], $all->json('results.1'));
        $this->assertFalse($all->json('pagination.more'));

        // Typing searches the name, type and town, in any case and word order.
        $this->assertSame(['Phoenix Mall'], $this->nearbyNames('q=phoenix'));
        $this->assertSame(['Apollo Hospital', 'KTHM College'], $this->nearbyNames('q=NASHIK'));
        $this->assertSame(['KTHM College'], $this->nearbyNames('q=nashik++kthm'));
        $this->assertSame([], $this->nearbyNames('q=phoenix+nashik'));
        $this->assertSame([], $this->nearbyNames('q=20.0063'));   // not the coordinates
        $this->assertSame([], $this->nearbyNames('q=airport'));
    }

    public function test_a_town_only_narrows_the_nearby_landmarks(): void
    {
        $this->nearbyTowns();

        $pune = $this->getJson($this->url('/ajax/nearby-places?city_id=2'))->assertOk();
        $this->assertSame(['Phoenix Mall (Mall)'], array_column($pune->json('results'), 'text'));   // one town: no town label
        $this->assertSame(['Mall'], array_column($pune->json('results'), 'detail'));
        $this->assertSame(['Apollo Hospital', 'KTHM College', 'Phoenix Mall'], $this->nearbyNames('city_id[]=1&city_id[]=2'));
        $this->assertSame([], $this->nearbyNames('city_id=99'));
    }

    public function test_a_district_or_state_narrows_the_nearby_landmarks(): void
    {
        $this->nearbyTowns();   // town 1 Nashik, town 2 Pune
        DB::table('cities')->insert(['id' => 3, 'city_name' => 'Sinnar']);
        $this->savedPlaces(3, [
            ['title' => 'Sinnar Arts', 'category' => 'College', 'lat' => 19.8450, 'lng' => 73.9980],
            ['title' => 'Town Hospital', 'category' => 'Hospital', 'lat' => 19.8460, 'lng' => 73.9990],
        ]);
        DB::table('media_management')->whereIn('city_id', [1, 3])->update(['state_id' => 27, 'district_id' => 50]);
        DB::table('media_management')->where('city_id', 2)->update(['state_id' => 27, 'district_id' => 60]);

        // Every college of the district, from all its towns, each with its town.
        $colleges = $this->getJson($this->url('/ajax/nearby-places?state_id=27&district_id=50&q=college'))->assertOk();
        $this->assertSame(['KTHM College (College) – Nashik', 'Sinnar Arts (College) – Sinnar'], array_column($colleges->json('results'), 'text'));
        $this->assertSame(['KTHM College', 'Sinnar Arts'], $this->nearbyNames('district_id=50&q=Collage'));   // as people spell it

        $this->assertSame(['Phoenix Mall'], $this->nearbyNames('state_id=27&district_id=60'));
        $this->assertCount(5, $this->nearbyNames('state_id=27'));
        $this->assertSame(['Sinnar Arts'], $this->nearbyNames('district_id=50&city_id=3&q=college'));   // a town wins over its district

        // No hoardings there: nothing, not every town.
        $this->assertSame([], $this->nearbyNames('district_id=999'));
        $this->assertSame([], $this->nearbyNames('state_id=999'));
        $this->assertCount(5, $this->nearbyNames('state_id=&district_id='));
        $this->assertCount(5, $this->nearbyNames('district_id[]=50'));   // odd input is ignored
    }

    public function test_every_landmark_of_a_district_is_saved_and_found(): void
    {
        $this->nearbyTowns();   // Nashik: KTHM College, Apollo Hospital. Pune: Phoenix Mall.
        $this->districtsOfTheTowns();
        $this->fakeDistrict();

        $this->artisan('insights:district-places')->expectsOutputToContain('Nashik: 7 landmarks (24 credits)')->assertExitCode(0);

        // The landmark types near hoardings, and stations, temples, hotels …, for the whole district; offices last.
        $asked = Http::recorded(fn(HttpRequest $r) => str_contains($r->url(), '/v2/places') && $r['filter'] === 'place:nashik-area')->map(fn($pair) => $pair[0]['categories'])->values();
        $this->assertEqualsCanonicalizing([...explode(',', config('services.geoapify.categories')), 'healthcare', 'airport', 'public_transport.train', 'public_transport.bus', 'religion.place_of_worship',
            'accommodation.hotel', 'service.vehicle.fuel', 'service.financial.bank', 'sport.stadium', 'entertainment.cinema', 'catering.restaurant'], $asked->all());   // clinics are partly filed under healthcare
        $this->assertSame(['office', 'building.commercial'], $asked->slice(-2)->values()->all());

        // Saved once for the district: named places only, and only what the search needs.
        $saved = PlaceResult::where('location_key', 'district:50')->firstOrFail();
        $this->assertSame(['title' => 'Sinnar College', 'category' => 'College', 'town' => 'Sinnar', 'lat' => 19.845, 'lng' => 73.998], $saved->places[0]);
        $this->assertSame(7, $saved->place_count);
        $this->assertStringNotContainsString(self::GEO_KEY, json_encode($saved->toArray()));

        // Counted in the daily credits (1 to find the district, 1 for each of the 23 requests), but not as a hoarding.
        $log = ApiUsageLog::where('location_key', 'district:50')->firstOrFail();
        $this->assertSame(['success', 24, 'district'], [$log->status, (int) $log->credits_consumed, $log->source]);
        $this->assertSame(0, ApiUsageLog::where('source', 'scheduler')->count());

        // All the district's colleges and malls, near a hoarding or not.
        $this->assertSame(['KTHM College', 'Sinnar College'], $this->nearbyNames('state_id=27&district_id=50&q=college'));
        $this->assertSame(['City Mall'], $this->nearbyNames('district_id=50&q=mall'));
        $this->assertSame(['Nashik Airport'], $this->nearbyNames('district_id=50&q=airport'));   // not the army airfield
        // Found by what people call them, also where Geoapify has no religion for a temple.
        foreach (['railway station' => 'Nashik Road', 'temple' => 'Kalaram Mandir', 'mandir' => 'Kalaram Mandir', 'petrol pump' => 'HP'] as $q => $name) {
            $this->assertSame([$name], $this->nearbyNames('district_id=50&q=' . urlencode($q)), $q);
        }
        $this->assertSame(['College · Nashik', 'College · Sinnar'],
            array_column($this->getJson($this->url('/ajax/nearby-places?district_id=50&q=collage'))->json('results'), 'detail'));
        // A town shows its own; the other district and no filter at all are untouched.
        $this->assertSame(['Apollo Hospital', 'City Mall', 'Kalaram Mandir', 'KTHM College', 'Nashik Road'], $this->nearbyNames('city_id=1'));
        $this->assertSame(['Phoenix Mall'], $this->nearbyNames('district_id=60'));
        $this->assertSame(['City Mall', 'Phoenix Mall'], $this->nearbyNames('q=mall'));
    }

    public function test_a_district_is_fetched_again_only_when_its_list_is_old(): void
    {
        $this->nearbyTowns();
        $this->districtsOfTheTowns();
        $this->fakeDistrict();
        $this->artisan('insights:district-places')->assertExitCode(0);

        // Pune was not found (Geoapify answered with another state), so only it is still due.
        $this->assertSame('failed', ApiUsageLog::where('location_key', 'district:60')->value('status'));
        $this->artisan('insights:district-places', ['--dry-run' => true])->expectsOutputToContain('1 district(s) due: Pune')->assertExitCode(0);

        PlaceResult::where('location_key', 'district:50')->update(['expires_at' => now()->subDay()]);
        $this->artisan('insights:district-places', ['--dry-run' => true])->expectsOutputToContain('2 district(s) due')->assertExitCode(0);
    }

    public function test_a_renamed_district_uses_the_entry_that_has_its_places(): void
    {
        $this->nearbyTowns();
        $this->districtsOfTheTowns();
        DB::table('districts')->where('id', 60)->update(['district_name' => 'Osmanabad (Dharashiv)']);
        $area = fn(string $id) => ['result_type' => 'county', 'state' => 'Maharashtra', 'place_id' => $id, 'lat' => 18.2, 'lon' => 76.1];
        $empty = false;
        Http::fake(function (HttpRequest $r) use ($area, &$empty) {
            if (str_contains($r->url(), '/v1/geocode/search')) {
                return Http::response(['results' => str_starts_with($r['text'], 'Osmanabad') ? [$area('old')] : [$area('old'), $area('new')]]);
            }
            $n = $empty ? 0 : ($r['filter'] === 'place:new' ? 30 : 1);

            return Http::response(['features' => $r['categories'] !== 'education.school' ? [] : array_map(fn($i) => ['properties' => [
                'name' => "School $i", 'place_id' => $r['filter'] . $i, 'categories' => ['education.school'], 'city' => 'Tuljapur', 'lat' => 18 + $i / 100, 'lon' => 76]], array_slice(range(1, 30), 0, min($n, $r['limit'])))]);
        });

        $this->artisan('insights:district-places', ['--district' => 'dharashiv'])->expectsOutputToContain('Osmanabad (Dharashiv): 30 landmarks')->assertExitCode(0);
        $this->assertCount(30, PlaceResult::where('location_key', 'district:60')->first()->places);

        // An empty answer is not saved over the list.
        $empty = true;
        $this->artisan('insights:district-places', ['--district' => '60'])->expectsOutputToContain('no landmarks for Osmanabad')->assertExitCode(0);
        $this->assertCount(30, PlaceResult::where('location_key', 'district:60')->first()->places);
    }

    public function test_only_the_chosen_districts_are_fetched(): void
    {
        $this->nearbyTowns();
        $this->districtsOfTheTowns();
        DB::table('districts')->where('id', 60)->update(['district_name' => 'Osmanabad (Dharashiv)']);
        $due = fn(string $text, array $options = []) => $this->artisan('insights:district-places', ['--dry-run' => true] + $options)->expectsOutputToContain($text)->assertExitCode(0);

        $due('2 district(s) due');
        $due('1 district(s) due: Nashik', ['--district' => 'nashik']);
        $due('2 district(s) due', ['--district' => 'Nashik, Osmanabad']);
        $due('1 district(s) due: Osmanabad (Dharashiv)', ['--district' => '60']);
        $due('matches "Goa". There are: ', ['--district' => 'Goa']);

        // The nightly run follows the setting.
        config(['services.geoapify.districts' => 'Osmanabad']);
        $due('1 district(s) due: Osmanabad (Dharashiv)');
        $due('1 district(s) due: Nashik', ['--district' => 'Nashik']);
    }

    public function test_a_district_waits_when_the_daily_credits_do_not_cover_it(): void
    {
        $this->nearbyTowns();
        $this->districtsOfTheTowns();
        $this->fakeDistrict();
        config(['services.geoapify.daily_credit_limit' => 899]);   // a district may need up to 900

        $this->artisan('insights:district-places')->expectsOutputToContain('Not enough Geoapify credits left today')->assertExitCode(0);
        Http::assertNothingSent();
        $this->assertSame(0, PlaceResult::where('location_key', 'like', 'district:%')->count());
    }

    public function test_a_big_district_is_fetched_in_squares_and_saved_in_parts(): void
    {
        $this->nearbyTowns();
        $this->districtsOfTheTowns();
        // 3,200 clinics on a 64 × 50 grid, every 10th just over the border in the next district.
        $clinics = [];
        for ($i = 0; $i < 3200; $i++) {
            $clinics[] = ['properties' => ['name' => "Clinic {$i}", 'place_id' => "c{$i}", 'city' => 'Nashik', 'categories' => ['healthcare.clinic_or_praxis'],
                'state_district' => $i % 10 ? 'Nashik District' : 'Dhule District', 'lat' => 20 + intdiv($i, 64) / 50, 'lon' => 74 + ($i % 64) / 64]];
        }
        $parent = [
            ['properties' => ['name' => 'Clinic Filed Elsewhere', 'place_id' => 'p1', 'city' => 'Nashik', 'categories' => ['healthcare', 'healthcare.clinic_or_praxis'], 'lat' => 20.1, 'lon' => 74.1]],
            ['properties' => ['name' => 'Corner Pharmacy', 'place_id' => 'p2', 'city' => 'Nashik', 'categories' => ['healthcare', 'healthcare.pharmacy'], 'lat' => 20.1, 'lon' => 74.1]],
        ];
        Http::fake(function (HttpRequest $r) use (&$clinics, $parent) {
            if (str_contains($r->url(), '/v1/geocode/search')) {
                return Http::response(['results' => [['result_type' => 'county', 'state' => 'Maharashtra', 'place_id' => 'area', 'lat' => 20.5, 'lon' => 74.5,
                    'bbox' => ['lon1' => 74, 'lat1' => 20, 'lon2' => 75, 'lat2' => 21]]]]);
            }
            if ($r['categories'] === 'healthcare') {
                return Http::response(['features' => $parent]);
            }
            if ($r['categories'] !== 'healthcare.clinic_or_praxis') {
                return Http::response(['features' => []]);
            }
            // Like Geoapify: never more than 500 for one area.
            $box = str_starts_with($r['filter'], 'rect:') ? array_map('floatval', explode(',', substr($r['filter'], 5))) : null;
            $in = array_filter($clinics, fn($c) => $box
                ? $c['properties']['lon'] >= $box[0] && $c['properties']['lat'] >= $box[1] && $c['properties']['lon'] <= $box[2] && $c['properties']['lat'] <= $box[3]
                : $c['properties']['state_district'] === 'Nashik District');

            return Http::response(['features' => array_slice(array_values($in), 0, 500)]);
        });

        $this->artisan('insights:district-places', ['--district' => 50])->expectsOutputToContain('Nashik: 2881 landmarks')->assertExitCode(0);
        $this->assertSame(['Clinic 3199'], $this->nearbyNames('district_id=50&q=clinic+3199'));   // in the last square
        $this->assertSame([], $this->nearbyNames('district_id=50&q=clinic+3190'));                 // over the border
        $this->assertSame(['Clinic Filed Elsewhere'], $this->nearbyNames('district_id=50&q=elsewhere'));
        $this->assertSame([], $this->nearbyNames('district_id=50&q=pharmacy'));

        // Long lists are saved in rows of 3,000 places; a shorter one later leaves nothing of them behind.
        $rows = fn() => PlaceResult::where('location_key', 'like', 'district:%')->orderBy('id')->pluck('place_count', 'location_key')->all();
        foreach ($clinics as &$c) {
            $c['properties']['state_district'] = 'Nashik District';
        }
        unset($c);
        $this->artisan('insights:district-places', ['--district' => 50])->assertExitCode(0);
        $this->assertSame(['district:50' => 3000, 'district:50:2' => 201], $rows());

        $clinics = array_slice($clinics, 0, 40);
        $this->artisan('insights:district-places', ['--district' => 50])->assertExitCode(0);
        $this->assertSame(['district:50' => 41], $rows());
        $this->assertSame([], $this->nearbyNames('district_id=50&q=clinic+3199'));
    }

    /** Town 1 is in Nashik district (50), town 2 in Pune district (60). */
    private function districtsOfTheTowns(): void
    {
        config(['services.geoapify.requests_per_second' => 1000]);   // faked answers: no need to wait
        DB::table('states')->insert(['id' => 27, 'state_name' => 'Maharashtra']);
        DB::table('districts')->insert([['id' => 50, 'state_id' => 27, 'district_name' => 'Nashik'], ['id' => 60, 'state_id' => 27, 'district_name' => 'Pune']]);
        foreach ([1 => 50, 2 => 60] as $town => $district) {
            DB::table('cities')->where('id', $town)->update(['district_id' => $district]);
            DB::table('media_management')->where('city_id', $town)->update(['state_id' => 27, 'district_id' => $district]);
        }
    }

    /** Nashik district: 21 places, 3 of them named. Pune: the name matches only another state. */
    private function fakeDistrict(): void
    {
        $place = fn(string $name, string $category, string $town, float $lat, float $lng) => ['properties' => array_filter(
            ['name' => $name, 'categories' => [strtok($category, '.'), $category], 'city' => $town, 'lat' => $lat, 'lon' => $lng])];
        $features = [$place('Sinnar College', 'education.college', 'Sinnar', 19.845, 73.998), $place('City Mall', 'commercial.shopping_mall', 'Nashik', 19.99, 73.79),
            $place('KTHM College', 'education.college', 'Nashik', 20.0063, 73.7381),   // also near a hoarding: listed once
            $place('Nashik Airport', 'airport.international', 'Ozar', 20.1135, 73.8964), $place('Army Airfield', 'airport.military', 'Nashik', 19.965, 73.8086),
            $place('Nashik Road', 'public_transport.train', 'Nashik', 19.95, 73.84), $place('Kalaram Mandir', 'religion.place_of_worship', 'Nashik', 20.006, 73.795), $place('HP', 'service.vehicle.fuel', 'Sinnar', 19.85, 74.0)];
        for ($i = 0; $i < 18; $i++) {
            $features[] = $place('', 'education.school', 'Nashik', 20 + $i / 100, 73.7);
        }

        Http::fake(function (HttpRequest $r) use ($features) {
            if (str_contains($r->url(), '/v1/geocode/search')) {
                return Http::response(['results' => str_starts_with($r['text'], 'Nashik District, Maharashtra')
                    ? [['result_type' => 'city', 'state' => 'Maharashtra', 'place_id' => 'town'], ['result_type' => 'county', 'state' => 'Maharashtra', 'place_id' => 'nashik-area', 'lat' => 20.1, 'lon' => 74.1]]
                    : [['result_type' => 'county', 'state' => 'Goa', 'place_id' => 'elsewhere']]]);
            }

            return Http::response(['features' => $r['filter'] === 'place:nashik-area'
                ? array_values(array_filter($features, fn($f) => in_array($r['categories'], $f['properties']['categories'], true))) : []]);
        });
    }

    public function test_nearby_landmarks_skip_hoardings_that_are_not_live(): void
    {
        $this->nearbyTowns();
        DB::table('media_management')->where('city_id', 2)->update(['is_active' => 0]);

        $this->assertSame(['Apollo Hospital', 'KTHM College'], $this->nearbyNames(''));
    }

    public function test_all_landmarks_of_a_word_are_offered_and_listed_with_the_hoardings_near_each(): void
    {
        $this->nearbyTowns();
        $this->districtsOfTheTowns();
        // Two more schools in Nashik district: 300 m from the hoarding, and far from any.
        $this->savedPlaces(1, [['title' => 'Near School', 'category' => 'School', 'lat' => self::LAT + 0.0027, 'lng' => self::LNG], ['title' => 'Far School', 'category' => 'School', 'lat' => 20.5, 'lng' => 74.5]]);
        DB::table('media_management')->where('city_id', 1)->update(['state_id' => 27, 'district_id' => 50]);

        // Offered as the first choice, only when a text matches more than one place.
        $all = fn(string $q) => $this->getJson($this->url('/ajax/nearby-places?district_id=50&' . $q))->json('all');
        $this->assertSame(['id' => 'all:school', 'name' => 'All “school”', 'text' => 'Show all 2 for “school”', 'total' => 2], $all('q=School'));
        $this->assertNull($all('q=apollo'));
        $this->assertNull($all('q='));
        $this->assertNull($all('q=school&page=2'));

        // Hoardings near any of them: both Nashik ones (same spot), not Pune's.
        $near = app(LandmarkResults::class);
        $filters = ['district_id' => 50, 'nearby_place' => 'all:school', 'nearby_distance' => 500];
        $nashik = DB::table('media_management')->where('city_id', 1)->pluck('id')->all();
        $this->assertSame($nashik, $near->mediaIdsNear($filters));
        $this->assertSame([], $near->mediaIdsNear(['district_id' => 60] + $filters));
        $this->assertNull($near->mediaIdsNear(['nearby_place' => '20.1,73.1']));   // one landmark: the search's own distance filter

        // Listed with their hoardings and distances, those with hoardings first.
        $media = DB::table('media_management')->where('district_id', 50)->get()->map(fn($m) => (object) ((array) $m + ['media_title' => 'Site ' . $m->id, 'hoarding_code' => 'HD' . $m->id]));
        $panel = $near->panel($filters, $media);
        $this->assertSame(['school', 2, 1, '500 m'], [$panel['term'], $panel['total'], $panel['near'], $panel['distance']]);
        $this->assertSame([['Near School', 2], ['Far School', 0]], array_map(fn($p) => [$p['name'], $p['count']], $panel['places']));
        $this->assertEqualsWithDelta(300, $panel['places'][0]['media'][0]['m'], 2);

        // One landmark is listed the same way; no landmark, no list; odd text is not a landmark filter.
        $one = $near->panel(['nearby_place' => self::LAT . ',' . self::LNG, 'nearby_place_name' => 'KTHM College'], $media);
        $this->assertSame([null, 'KTHM College', 2], [$one['term'], $one['places'][0]['name'], $one['places'][0]['count']]);
        $this->assertNull($near->panel([], $media));

        // 15 km away: within 20 km, not within 10 km; a distance that is not offered means 1 km.
        $away = fn(int $m) => $near->panel(['nearby_place' => (self::LAT + 0.135) . ',' . self::LNG, 'nearby_distance' => $m], $media);
        $this->assertSame([['10 km', 0], ['20 km', 2], ['1 km', 0]], array_map(fn($m) => [$away($m)['distance'], $away($m)['places'][0]['count']], [10000, 20000, 15000]));
        $this->assertEqualsWithDelta(15011, $away(20000)['places'][0]['media'][0]['m'], 5);

        // 25 hoardings are listed under a landmark, only 10 when there are hundreds of landmarks.
        $many = collect(range(1, 40))->map(fn($i) => (object) ['id' => $i, 'latitude' => self::LAT, 'longitude' => self::LNG, 'media_title' => "Site $i"]);
        $this->assertSame([40, 25], [$near->panel($filters, $many)['places'][0]['count'], count($near->panel($filters, $many)['places'][0]['media'])]);
        $this->savedPlaces(1, array_map(fn($i) => ['title' => "Village School $i", 'category' => 'School', 'lat' => 19 + $i / 1000, 'lng' => 74.9], range(1, 400)));
        app(\App\Http\Services\Insights\MediaInsightsService::class)->rebuildPlaceIndex();
        $this->assertCount(10, $near->panel($filters, $many)['places'][0]['media']);
        $this->assertNull(LandmarkResults::term('all:<script>'));
        $this->assertNull(LandmarkResults::term(['all:school']));
        $this->assertSame(['950 m', '1 km', '2.3 km'], array_map([LandmarkResults::class, 'distance'], [950, 1000, 2349]));
    }

    public function test_nearby_landmarks_load_in_pages_without_repeats(): void
    {
        $this->nearbyTowns();
        $places = [];
        foreach (range(1, 120) as $i) {
            $places[] = ['title' => sprintf('School %03d', $i), 'category' => 'School', 'lat' => 20 + $i / 1000, 'lng' => 73.7];
        }
        // The same 120 places seen from a hoarding in each town.
        $this->savedPlaces(1, $places);
        $this->savedPlaces(2, $places);

        $names = [];
        foreach ([1 => true, 2 => true, 3 => false] as $page => $more) {
            $json = $this->getJson($this->url("/ajax/nearby-places?q=school&page={$page}"))->json();
            $this->assertSame($more, $json['pagination']['more']);
            $names = array_merge($names, array_column($json['results'], 'name'));
        }

        $this->assertSame(array_column($places, 'title'), $names);
    }

    public function test_nearby_landmark_search_survives_odd_input(): void
    {
        $this->nearbyTowns();

        $this->assertCount(3, $this->nearbyNames('q[]=x&page=-5&city_id[]=abc'));
    }

    /** Two live hoardings, one in Nashik and one in Pune, with saved places. */
    private function nearbyTowns(): void
    {
        config(['portal_access.gate_enabled' => false]);
        Schema::create('cities', fn(Blueprint $t) => [$t->id(), $t->string('city_name'), $t->unsignedBigInteger('district_id')->nullable()]);
        DB::table('cities')->insert([['id' => 1, 'city_name' => 'Nashik'], ['id' => 2, 'city_name' => 'Pune']]);

        $this->savedPlaces(1, [
            ['title' => 'KTHM College', 'category' => 'College', 'lat' => 20.0063, 'lng' => 73.7381],
            ['title' => 'Apollo Hospital', 'category' => 'Hospital', 'lat' => 20.0040, 'lng' => 73.7360],
            ['title' => null, 'category' => 'Park', 'lat' => 20.0070, 'lng' => 73.7370],
            ['title' => '4', 'category' => 'Commercial Building', 'lat' => 20.0071, 'lng' => 73.7371],   // not a name
        ]);
        $this->savedPlaces(2, [['title' => 'Phoenix Mall', 'category' => 'Mall', 'lat' => 18.5620, 'lng' => 73.9170]]);
    }

    private function savedPlaces(int $cityId, array $places): void
    {
        $result = PlaceResult::create([
            'provider' => 'geoapify', 'location_key' => uniqid('loc', true), 'query' => 'x',
            'latitude' => 20, 'longitude' => 73, 'radius_m' => 1000, 'places' => $places, 'place_count' => count($places),
        ]);
        DB::table('media_insights')->insert(['media_id' => $this->media(['city_id' => $cityId]), 'place_result_id' => $result->id]);
    }

    private function nearbyNames(string $query): array
    {
        return array_column($this->getJson($this->url('/ajax/nearby-places?' . $query))->assertOk()->json('results'), 'name');
    }

    /* ============================ HELPERS ============================ */

    /** Absolute URL on a bare host: APP_URL has a sub-folder the test client would prepend. */
    private function url(string $path): string
    {
        return 'http://localhost' . $path;
    }

    private function enc(int $id): string
    {
        return base64_encode((string) $id);
    }

    private function spend(string $provider, int $credits, $at): void
    {
        ApiUsageLog::create([
            'provider' => $provider, 'status' => 'success', 'credits_consumed' => $credits,
            'source' => 'scheduler', 'requested_at' => $at,
        ]);
    }

    private function feature(?string $name, array $categories, float $lat, float $lng, ?string $id = null): array
    {
        return [
            'type'       => 'Feature',
            'properties' => array_filter([
                'name'          => $name,
                'categories'    => $categories,
                'formatted'     => ($name ?? 'Unnamed') . ', College Road, Nashik, Maharashtra, India',
                'address_line1' => $name,
                'address_line2' => 'College Road, Nashik',
                'lat'           => $lat,
                'lon'           => $lng,
                'place_id'      => $id ?? md5(($name ?? '') . $lat . $lng),
            ], fn($v) => $v !== null),
            'geometry' => ['type' => 'Point', 'coordinates' => [$lng, $lat]],
        ];
    }

    private function fakeGeoapify(): void
    {
        Http::fake(['api.geoapify.com/*' => Http::response($this->geoapifyBody())]);
    }

    /** A Places API FeatureCollection shaped like the documented response. */
    private function geoapifyBody(): array
    {
        return [
            'type'     => 'FeatureCollection',
            'features' => [
                $this->feature('City Centre Mall', ['commercial', 'commercial.shopping_mall'], 20.0080, 73.7400, 'p1'),
                $this->feature('KTHM College', ['education', 'education.college'], 20.0063, 73.7381, 'p2'),
                $this->feature('Apollo Hospital', ['healthcare', 'healthcare.hospital'], 20.0040, 73.7360, 'p3'),
                $this->feature(null, ['leisure', 'leisure.park'], 20.0070, 73.7370, 'p4'),
                $this->feature('Far Temple', ['tourism', 'tourism.sights'], 20.0200, 73.7379, 'p5'),     // ~1.5 km
                $this->feature('KTHM College', ['education', 'education.college'], 20.0063, 73.7381, 'p2'), // duplicate
            ],
        ];
    }

    private function media(array $overrides = []): int
    {
        return DB::table('media_management')->insertGetId(array_merge([
            'category_id' => 1, 'city_id' => 1, 'width' => 20, 'height' => 10, 'area_auto' => null,
            'facing' => 'West Side', 'price' => 30000, 'latitude' => self::LAT, 'longitude' => self::LNG,
            'address' => 'Nashik', 'illumination_id' => 2, 'areatype_id' => 2, 'highway_id' => null,
            'is_active' => 1, 'is_deleted' => 0, 'created_at' => now(), 'updated_at' => now(),
        ], $overrides));
    }

    private function createSchema(): void
    {
        Schema::create('media_management', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('category_id')->nullable();
            $t->unsignedBigInteger('state_id')->nullable();
            $t->unsignedBigInteger('district_id')->nullable();
            $t->unsignedBigInteger('city_id')->nullable();
            $t->decimal('width', 8, 2)->nullable();
            $t->decimal('height', 8, 2)->nullable();
            $t->string('area_auto')->nullable();
            $t->text('facing')->nullable();
            $t->float('price')->nullable();
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->text('address')->nullable();
            $t->unsignedBigInteger('illumination_id')->nullable();
            $t->unsignedBigInteger('areatype_id')->nullable();
            $t->unsignedBigInteger('highway_id')->nullable();
            $t->tinyInteger('is_active')->default(1);
            $t->tinyInteger('is_deleted')->default(0);
            $t->timestamps();
        });
        Schema::create('states', fn(Blueprint $t) => [$t->id(), $t->string('state_name')]);
        Schema::create('districts', fn(Blueprint $t) => [$t->id(), $t->unsignedBigInteger('state_id'), $t->string('district_name')]);
        Schema::create('category', fn(Blueprint $t) => [$t->id(), $t->string('category_name')]);
        Schema::create('illuminations', fn(Blueprint $t) => [$t->id(), $t->string('illumination_name')]);
        Schema::create('areatype', fn(Blueprint $t) => [$t->id(), $t->string('areatype_name')]);
        Schema::create('landmark', fn(Blueprint $t) => [$t->id(), $t->string('landmark_name'), $t->tinyInteger('is_deleted')->default(0)]);
        Schema::create('media_landmark', fn(Blueprint $t) => [$t->id(), $t->unsignedBigInteger('media_id'), $t->unsignedBigInteger('landmark_id')]);
        // Read by the site's global view composers (portal access); unrelated to insights.
        Schema::create('settings', fn(Blueprint $t) => [$t->id(), $t->string('key')->unique(), $t->text('value')->nullable(), $t->string('group')->nullable(), $t->timestamps()]);

        (require database_path('migrations/2026_09_26_100000_create_media_insights_tables.php'))->up();
        // The panel also reads stored traffic, manual values and value history.
        (require database_path('migrations/2026_10_01_100000_create_hoarding_traffic_data_table.php'))->up();
        (require database_path('migrations/2026_12_16_110000_create_media_insight_overrides_and_history.php'))->up();
        (require database_path('migrations/2026_12_16_120000_add_sources_to_media_insight_history.php'))->up();
    }

    private function seedMasters(): void
    {
        DB::table('category')->insert(['id' => 1, 'category_name' => 'Hoardings/Billboards']);
        DB::table('illuminations')->insert([['id' => 1, 'illumination_name' => 'Non-Lit'], ['id' => 2, 'illumination_name' => 'Front Lit']]);
        DB::table('areatype')->insert([['id' => 1, 'areatype_name' => 'Rural'], ['id' => 2, 'areatype_name' => 'Urbun'], ['id' => 3, 'areatype_name' => 'Highway']]);
    }
}
