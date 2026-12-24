<?php

namespace Tests\Feature;

use App\Http\Services\Insights\DistrictPlacesService;
use App\Http\Services\Insights\HoardingTrafficService;
use App\Http\Services\Insights\MediaInsightsService;
use App\Models\ApiUsageLog;
use App\Models\MediaManagement;
use App\Support\ApiControl;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Super Admin API Request Manager: switches, daily limits, run now and the log.
 *
 * Runs against the development MySQL database inside a transaction that is
 * rolled back. Every outgoing HTTP call is faked: nothing reaches Geoapify or TomTom.
 */
class ApiRequestManagerTest extends TestCase
{
    private MediaManagement $media;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'mysql',
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => '3307',
            'database.connections.mysql.database' => 'new_brand_image',
            'database.connections.mysql.username' => 'root',
            'database.connections.mysql.password' => '',
        ]);
        DB::purge('mysql');
        try {
            DB::connection('mysql')->getPdo();
        } catch (\Throwable $e) {
            $this->markTestSkipped('Development MySQL database is not reachable.');
        }

        $template = DB::table('media_management')->where('is_deleted', 0)->first();
        if (!$template) {
            $this->markTestSkipped('Needs at least one media row in the development database.');
        }

        DB::beginTransaction();
        $this->get('/test'); // first request in this test setup never matches a route

        // Start from known settings; keys are fake and HTTP is faked.
        config(['services.tomtom.api_key' => 'test-key', 'services.geoapify.api_key' => 'test-key']);
        ApiControl::save($this->defaults());

        $row = (array) $template;
        unset($row['id'], $row['roadstar_site_id']);
        $this->media = MediaManagement::forceCreate(array_merge($row, [
            'media_title'   => 'API Test Site',
            'hoarding_code' => 'HDAPI' . random_int(10000, 99999),
            'latitude'      => 19.0760 + random_int(1, 999) / 100000,
            'longitude'     => 72.8777,
            'is_active'     => 1,
            'is_deleted'    => 0,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]));
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function defaults(array $over = []): array
    {
        return array_merge([
            'places_provider' => 'geoapify', 'geoapify_enabled' => true, 'tomtom_enabled' => true, 'tomtom_traffic_enabled' => true,
            'geoapify_daily_limit' => 3000, 'tomtom_monthly_limit' => 2400, 'tomtom_traffic_monthly_limit' => 19000,
            'places_auto' => true, 'traffic_auto' => true, 'fetch_on_view' => true, 'places_cache_days' => 8, 'traffic_refresh_days' => 8,
            'geoapify_places' => 60, 'spread_evenly' => true,
            'places_per_day' => 0, 'traffic_per_day' => 0,
        ], $over);
    }

    private function asAdmin(): static
    {
        return $this->withSession(['user_id' => DB::table('users')->value('id') ?? 1, 'name' => 'Test Admin']);
    }

    private function fakeTomTom(): void
    {
        Http::fake(['*' => Http::response(['flowSegmentData' => [
            'frc' => 'FRC2', 'currentSpeed' => 30, 'freeFlowSpeed' => 50, 'currentTravelTime' => 120,
            'freeFlowTravelTime' => 72, 'confidence' => 0.9, 'roadClosure' => false,
        ]], 200)]);
    }

    /** Two districts with hoardings: the test media's, and another one. */
    private function twoDistricts(): array
    {
        $a = DB::table('districts')->find($this->media->district_id);
        $b = DB::table('districts')->where('id', '!=', $a->id)->first();
        MediaManagement::forceCreate(array_merge(collect($this->media->getAttributes())->except('id')->all(), [
            'hoarding_code' => 'HDAPX' . random_int(10000, 99999), 'district_id' => $b->id, 'state_id' => $b->state_id]));

        return [$a, $b];
    }

    public function test_admin_chooses_the_districts_whose_landmarks_are_fetched(): void
    {
        [$a, $b] = $this->twoDistricts();
        $page = route('media.insights.usage');
        $save = fn (array $data) => $this->asAdmin()->from($page)->post(route('media.insights.usage.districts'), $data);
        $automatic = fn () => app(DistrictPlacesService::class)->overview()->where('chosen', true)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $every = app(DistrictPlacesService::class)->districts()->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();

        $this->asAdmin()->get($page)->assertOk()->assertSee('District landmarks')->assertSee($a->district_name)->assertSee($b->district_name)
            ->assertSee(DB::table('states')->where('id', $a->state_id)->value('state_name'));

        // Only the ticked ones, for the daily run too.
        $save(['mode' => 'chosen', 'districts' => [$b->id]])->assertRedirect($page . '#amDistricts')->assertSessionHas('success');
        $this->assertSame([(int) $b->id], $automatic());
        $this->assertSame((string) $b->id, config('services.geoapify.districts'));
        $this->assertSame([], app(DistrictPlacesService::class)->due()->pluck('id')->diff([$b->id])->all());

        // Nothing ticked, or a district without hoardings: refused, nothing changed.
        $save(['mode' => 'chosen'])->assertSessionHasErrors('districts');
        $save(['mode' => 'chosen', 'districts' => [99999999]])->assertSessionHas('error');
        $save(['mode' => 'chosen', 'districts' => ['x']])->assertSessionHasErrors();
        $this->assertSame([(int) $b->id], $automatic());

        // Every district again, also when .env names some: the page decides once it is saved.
        config(['services.geoapify.districts' => 'Nashik']);
        $save(['mode' => 'all'])->assertSessionHas('success');
        $this->assertSame($every, $automatic());

        // The other settings on the page leave the choice alone.
        $save(['mode' => 'chosen', 'districts' => [$a->id, $b->id]]);
        ApiControl::save($this->defaults());
        $this->assertEqualsCanonicalizing([(int) $a->id, (int) $b->id], $automatic());
    }

    public function test_fetch_now_saves_a_districts_landmarks_in_the_background(): void
    {
        config(['cache.stores.file' => ['driver' => 'array'], 'services.geoapify.key' => 'test-key', 'services.geoapify.requests_per_second' => 1000]);
        [$a, $b] = $this->twoDistricts();
        $state = DB::table('states')->where('id', $b->state_id)->value('state_name');
        DB::table('place_results')->where('location_key', 'like', "district:{$b->id}%")->delete();
        DB::table('api_usage_logs')->where('provider', 'geoapify')->where('requested_at', '>=', now()->startOfDay())->delete();   // rolled back; today's limit is free
        $answer = true;
        Http::fake(function ($r) use ($state, &$answer) {
            return match (true) {
                !$answer => Http::response(['message' => 'down'], 400),
                str_contains($r->url(), '/v1/geocode/search') => Http::response(['results' => [['result_type' => 'county', 'state' => $state, 'place_id' => 'here', 'lat' => 20, 'lon' => 74]]]),
                default => Http::response(['features' => $r['categories'] === 'education.school' ? [['properties' => ['name' => 'Fetched School', 'categories' => ['education.school'], 'city' => 'Town', 'lat' => 20.1, 'lon' => 74.1]]] : []]),
            };
        });
        $url = route('media.insights.usage.districts.fetch', $b->id);
        $row = fn () => app(DistrictPlacesService::class)->overview()->firstWhere('id', $b->id);

        $this->postJson($url)->assertStatus(302);   // admins only
        $this->assertNull($row()->fetched_at);

        $this->asAdmin()->postJson($url)->assertOk();
        $this->assertSame([1, false, true], [$row()->landmarks, $row()->running, $row()->ok]);
        $this->assertStringContainsString('1 landmarks', $row()->message);
        $this->asAdmin()->getJson(route('media.insights.usage.districts.status'))->assertOk()->assertExactJson(['running' => false]);
        $this->asAdmin()->get(route('media.insights.usage'))->assertOk()->assertSee($row()->message);

        // Geoapify fails: the reason is shown, the saved list stays.
        $answer = false;
        $this->asAdmin()->postJson($url)->assertOk();
        $this->assertSame([1, false], [$row()->landmarks, $row()->ok]);

        // Not started: another one is going, no hoardings there, Geoapify switched off.
        app(DistrictPlacesService::class)->started($a);
        $this->asAdmin()->getJson(route('media.insights.usage.districts.status'))->assertExactJson(['running' => true]);
        $this->asAdmin()->postJson($url)->assertStatus(422)->assertJsonFragment(['message' => 'Another district is being fetched. Try again when it is done.']);
        \Illuminate\Support\Facades\Cache::flush();
        $this->asAdmin()->postJson(route('media.insights.usage.districts.fetch', 99999999))->assertStatus(422);
        ApiControl::save($this->defaults(['geoapify_enabled' => false]));
        $this->asAdmin()->postJson($url)->assertStatus(422)->assertJsonFragment(['message' => 'Geoapify is turned off. Turn it on first.']);
        $this->asAdmin()->get(route('media.insights.usage'))->assertOk()->assertSee('Geoapify is switched off, so no district can be fetched.');
    }

    public function test_page_needs_admin_and_renders(): void
    {
        $this->get(route('media.insights.usage'))->assertRedirect();

        $this->asAdmin()->get(route('media.insights.usage'))
            ->assertOk()
            ->assertSee('API Request Manager')
            ->assertSee('Geoapify Places')
            ->assertSee('TomTom Traffic')
            ->assertSee('Request log');

        $this->asAdmin()->get(route('media.insights.usage', ['service' => 'tomtom_traffic', 'outcome' => 'disabled', 'per_page' => 25]))->assertOk();
    }

    public function test_admin_saves_switches_and_limits(): void
    {
        $this->asAdmin()->post(route('media.insights.usage.save'), [
            'places_provider' => 'tomtom', 'geoapify_daily_limit' => 1200, 'tomtom_monthly_limit' => 900,
            'tomtom_traffic_monthly_limit' => 300, 'places_cache_days' => 30,
            'traffic_refresh_days' => 7, 'geoapify_places' => 40, 'spread_evenly' => '1', 'tomtom_enabled' => '1', 'places_auto' => '1',
            // geoapify_enabled, tomtom_traffic_enabled, traffic_auto, fetch_on_view unticked
        ])->assertRedirect(route('media.insights.usage'))->assertSessionHas('success');

        $s = ApiControl::settings();
        $this->assertSame('tomtom', $s['places_provider']);
        $this->assertSame([900, 300], [$s['tomtom_monthly_limit'], $s['tomtom_traffic_monthly_limit']]);
        $this->assertSame(300, config('services.tomtom.traffic_monthly_limit'));
        $this->assertSame(40, $s['geoapify_places']);
        $this->assertSame(40, config('services.geoapify.limit'));
        $this->assertTrue($s['spread_evenly']);
        $this->assertFalse($s['geoapify_enabled']);
        $this->assertFalse($s['tomtom_traffic_enabled']);
        $this->assertTrue($s['places_auto']);
        $this->assertFalse($s['traffic_auto']);
        $this->assertFalse(ApiControl::enabled('tomtom_traffic'));
        $this->assertFalse(ApiControl::autoRun('traffic'));
        $this->assertSame('tomtom', config('services.insights.places_provider'));

        $this->asAdmin()->post(route('media.insights.usage.save'), ['places_provider' => 'other', 'geoapify_daily_limit' => -1])
            ->assertSessionHasErrors(['places_provider', 'geoapify_daily_limit']);
    }

    public function test_hoardings_per_day_are_automatic_or_set_by_admin(): void
    {
        config(['services.tomtom.traffic_refresh_days' => 7, 'services.geoapify.cache_days' => 7, 'services.api_control.spread_evenly' => true,
            'services.api_control.per_day' => ['places' => 0, 'traffic' => 0]]);
        $auto = (int) ceil(ApiControl::activeHoardings() / 7);
        $this->assertSame($auto, ApiControl::perDay('traffic'));          // nothing set: follows the hoardings

        // One more active hoarding changes it by itself.
        MediaManagement::forceCreate(array_merge($this->media->getAttributes(), ['id' => null, 'hoarding_code' => 'HDAPI' . random_int(10000, 99999)]));
        config(['services.tomtom.traffic_refresh_days' => 1]);
        $this->assertSame(ApiControl::activeHoardings(), ApiControl::perDay('traffic'));

        $form = ['places_provider' => 'geoapify', 'geoapify_daily_limit' => 3000, 'tomtom_monthly_limit' => 0,
            'tomtom_traffic_monthly_limit' => 19000, 'places_cache_days' => 30,
            'traffic_refresh_days' => 7, 'geoapify_places' => 20];

        // The page shows today's number in the box; saving it unchanged keeps it automatic.
        $this->asAdmin()->get(route('media.insights.usage'))->assertOk()->assertSee('Hoardings updated per day')->assertSee('Automatic today');
        $this->asAdmin()->post(route('media.insights.usage.save'), $form + ['traffic_per_day' => 725, 'traffic_per_day_auto' => 725])->assertSessionHas('success');
        $this->assertSame(0, ApiControl::settings()['traffic_per_day']);

        // A number typed by Super Admin is used as is, and can be changed again.
        $this->asAdmin()->post(route('media.insights.usage.save'), $form + ['places_per_day' => 250, 'places_per_day_auto' => 725,
            'traffic_per_day' => 300, 'traffic_per_day_auto' => 725])->assertSessionHas('success');
        $this->assertSame([250, 300], [ApiControl::perDay('places'), ApiControl::perDay('traffic')]);
        $this->asAdmin()->get(route('media.insights.usage'))->assertSee('value="250"', false)->assertSee('Set by you');

        $this->asAdmin()->post(route('media.insights.usage.save'), $form + ['places_per_day' => 200, 'places_per_day_auto' => -1])->assertSessionHas('success');
        $this->assertSame(200, ApiControl::perDay('places'));

        // Cleared → automatic again.
        $this->asAdmin()->post(route('media.insights.usage.save'), $form + ['places_per_day' => '', 'places_per_day_auto' => -1])->assertSessionHas('success');
        $this->assertSame(0, ApiControl::settings()['places_per_day']);
    }

    public function test_switched_off_traffic_sends_nothing_and_is_logged(): void
    {
        Http::fake();
        ApiControl::save($this->defaults(['tomtom_traffic_enabled' => false]));

        $r = app(HoardingTrafficService::class)->fetchAndStore($this->media->id, 'admin', 1);

        $this->assertSame('disabled', $r['status']);
        Http::assertNothingSent();
        $this->assertDatabaseHas('api_usage_logs', ['provider' => 'tomtom_traffic', 'media_id' => $this->media->id, 'status' => ApiUsageLog::DISABLED, 'credits_consumed' => 0]);
    }

    public function test_switched_off_places_sends_nothing(): void
    {
        Http::fake();
        ApiControl::save($this->defaults(['geoapify_enabled' => false]));

        $r = app(MediaInsightsService::class)->refresh($this->media->id, 1, 'admin');

        $this->assertSame(ApiUsageLog::DISABLED, $r['status']);
        Http::assertNothingSent();
        $this->assertDatabaseHas('api_usage_logs', ['provider' => 'geoapify', 'media_id' => $this->media->id, 'status' => ApiUsageLog::DISABLED]);
    }

    public function test_traffic_request_is_logged_as_one_hit(): void
    {
        $this->fakeTomTom();
        $before = ApiControl::usedToday('tomtom_traffic');

        $r = app(HoardingTrafficService::class)->fetchAndStore($this->media->id, 'admin', 1);

        $this->assertSame('success', $r['status'], $r['message'] ?? '');
        Http::assertSentCount(1);
        $this->assertSame($before + 1, ApiControl::usedToday('tomtom_traffic'));
        $log = ApiUsageLog::where('provider', 'tomtom_traffic')->where('media_id', $this->media->id)->latest('id')->first();
        $this->assertSame(ApiUsageLog::SUCCESS, $log->status);
        $this->assertSame(200, (int) $log->http_status);
        $this->assertStringNotContainsString('test-key', (string) $log->error_message);
    }

    public function test_tomtom_is_limited_per_month_and_spread_over_its_days(): void
    {
        Http::fake();
        $traffic = app(HoardingTrafficService::class);
        $used = fn (int $n, string $service = 'tomtom_traffic') => ApiUsageLog::create(['provider' => $service, 'status' => ApiUsageLog::SUCCESS,
            'credits_consumed' => $n, 'source' => 'scheduler', 'requested_at' => now()]);

        // 1 February 2027 (28 days, nothing used yet): 19,000 a month gives 679 today.
        $this->travelTo(\Carbon\Carbon::create(2027, 2, 1, 10));
        $this->assertSame(['limit' => 19000, 'used' => 0, 'today' => 679, 'used_today' => 0, 'remaining' => 679], $traffic->share());
        $used(679);
        $this->assertSame(0, $traffic->remainingToday());
        $this->assertSame('limit', $traffic->fetchAndStore($this->media->id, 'scheduler')['status']);
        Http::assertNothingSent();
        $this->assertDatabaseHas('api_usage_logs', ['provider' => 'tomtom_traffic', 'media_id' => $this->media->id, 'status' => ApiUsageLog::QUOTA_BLOCKED]);

        // The next day starts with its own share; a quiet month leaves the rest to its last day, never more.
        $this->travelTo(\Carbon\Carbon::create(2027, 2, 2, 10));
        $this->assertSame(679, $traffic->remainingToday());               // (19,000 − 679) ÷ 27
        $this->travelTo(\Carbon\Carbon::create(2027, 2, 28, 10));
        $this->assertSame(18321, $traffic->remainingToday());
        // A new month starts again from its full limit: 19,000 ÷ 31.
        $this->travelTo(\Carbon\Carbon::create(2027, 3, 1, 10));
        $this->assertSame(613, $traffic->remainingToday());

        // TomTom Places has its own month (2,400 here), not shared with traffic.
        config(['services.tomtom.monthly_request_limit' => 2400]);
        $places = app(MediaInsightsService::class)->quota(app(\App\Http\Services\Insights\TomTomPlacesService::class));
        $this->assertSame(['month', 2400, 78, 78], [$places['period'], $places['limit'], $places['today'], $places['remaining']]);   // 2,400 ÷ 31
        $used(78, 'tomtom');
        $this->assertSame(0, app(MediaInsightsService::class)->quota(app(\App\Http\Services\Insights\TomTomPlacesService::class))['remaining']);
        $this->assertSame(613, $traffic->remainingToday());

        // The page shows the month, and no daily TomTom limit is left in its form.
        $this->asAdmin()->get(route('media.insights.usage'))->assertOk()->assertSee('requests this month')->assertSee('20,000 requests a month')
            ->assertSee('name="tomtom_traffic_monthly_limit"', false)->assertDontSee('tomtom_traffic_daily_limit')->assertDontSee('TomTom plan today');
    }

    public function test_run_one_traffic_from_the_page(): void
    {
        $this->fakeTomTom();

        $this->asAdmin()->from(route('media.insights.usage'))
            ->post(route('media.insights.usage.run-one'), ['media' => $this->media->hoarding_code, 'what' => 'traffic'])
            ->assertRedirect(route('media.insights.usage'))
            ->assertSessionHas('success');

        Http::assertSentCount(1);
        $this->assertDatabaseHas('api_usage_logs', ['provider' => 'tomtom_traffic', 'media_id' => $this->media->id, 'source' => 'admin', 'status' => ApiUsageLog::SUCCESS]);

        $this->asAdmin()->from(route('media.insights.usage'))
            ->post(route('media.insights.usage.run-one'), ['media' => 'NO-SUCH-CODE-XYZ', 'what' => 'both'])
            ->assertSessionHas('error');
    }

    public function test_run_now_fetches_up_to_500_in_the_background(): void
    {
        $this->fakeTomTom();
        $page = route('media.insights.usage');
        $run = fn (int $n) => $this->asAdmin()->from($page)->post(route('media.insights.usage.run-traffic'), ['count' => $n]);
        $state = fn () => \Illuminate\Support\Facades\Cache::get('insights:run-now:traffic');
        $before = ApiUsageLog::where('source', 'admin_batch')->count();

        // The page answers at once; the batch runs after the answer and leaves its result.
        $run(3)->assertRedirect($page)->assertSessionHas('success', fn ($m) => str_contains($m, 'Traffic: started for 3 hoardings in the background'));
        Http::assertSentCount(3);
        $this->assertSame(3, ApiUsageLog::where('source', 'admin_batch')->count() - $before);
        $this->assertSame([false, 3, '3 updated'], [$state()['running'], $state()['count'], $state()['result']]);
        $this->asAdmin()->get($page)->assertOk()->assertSee('Last run (3, finished')->assertSee('3 updated');

        // One batch at a time: a second press while one runs is refused and sends nothing.
        \Illuminate\Support\Facades\Cache::put('insights:run-now:traffic', ['running' => true, 'count' => 200, 'started_at' => now()->toIso8601String()], 600);
        $run(5)->assertSessionHas('error', fn ($m) => str_contains($m, 'still going'));
        Http::assertSentCount(3);
        $this->asAdmin()->get($page)->assertSee('Running in the background: 200 hoardings');

        // Up to 500 a press.
        \Illuminate\Support\Facades\Cache::forget('insights:run-now:traffic');
        $run(501)->assertSessionHasErrors('count');
        $this->asAdmin()->get($page)->assertSee('max="500"', false);
    }

    public function test_run_traffic_refuses_when_switched_off(): void
    {
        Http::fake();
        ApiControl::save($this->defaults(['tomtom_traffic_enabled' => false]));

        $this->asAdmin()->from(route('media.insights.usage'))
            ->post(route('media.insights.usage.run-traffic'), ['count' => 5])
            ->assertSessionHas('error');
        Http::assertNothingSent();
    }

    public function test_planner_math_for_7000_and_10000_hoardings(): void
    {
        // 7,000 every 8 days: 875 a day. Geoapify 60 places = 3 credits each.
        $p = ApiControl::plan(7000, 8, 60, 'geoapify');
        $this->assertSame(875, $p['per_day']);
        $this->assertSame(2625, $p['geoapify_credits']);
        $this->assertTrue($p['geoapify_ok']);
        // TomTom Traffic: 875 a day × 31 = 27,125 a month, over its free 20,000.
        $this->assertSame([27125, 0], [$p['tomtom_requests'], $p['tomtom_places']]);
        $this->assertFalse($p['tomtom_ok']);
        $this->assertSame(11, $p['min_days']);                                  // 645 a day fit TomTom's month
        $this->assertTrue(ApiControl::plan(7000, 11, 60, 'geoapify')['tomtom_ok']);

        // 10,000 every 8 days at 60 places is over Geoapify's 3,000 free credits...
        $p = ApiControl::plan(10000, 8, 60, 'geoapify');
        $this->assertSame(3750, $p['geoapify_credits']);
        $this->assertFalse($p['geoapify_ok']);
        $this->assertSame(16, $p['min_days']);                                  // TomTom's month: 645 a day
        // ...but fits with 40 places (2 credits).
        $this->assertTrue(ApiControl::plan(10000, 8, 40, 'geoapify')['geoapify_ok']);

        // Places from TomTom: its own 2,500 a month, so only about 80 hoardings a day.
        $p = ApiControl::plan(2000, 30, 60, 'tomtom');
        $this->assertSame([67, 2077, 2077], [$p['per_day'], $p['tomtom_places'], $p['tomtom_requests']]);
        $this->assertTrue($p['tomtom_ok']);
        $this->assertFalse(ApiControl::plan(3000, 30, 60, 'tomtom')['tomtom_ok']);
    }

    public function test_entered_days_decide_the_hoardings_per_day(): void
    {
        // e.g. 4,612 hoardings, 20 days → 231 a day, the same as the planner shows.
        ApiControl::save($this->defaults(['places_cache_days' => 20, 'traffic_refresh_days' => 20, 'places_per_day' => 0, 'traffic_per_day' => 0]));
        $expected = (int) ceil(ApiControl::activeHoardings() / 20);
        $this->assertSame($expected, ApiControl::perDay('places'));
        $this->assertSame($expected, ApiControl::perDay('traffic'));
        $this->assertSame($expected, ApiControl::plan(ApiControl::activeHoardings(), 20, 60, 'geoapify')['per_day']);
        $this->assertSame(20, (int) config('services.geoapify.cache_days'));
        $this->assertSame(20, (int) config('services.tomtom.traffic_refresh_days'));

        // Typing the automatic number keeps it automatic, so it still follows the hoardings later.
        $form = $this->defaults(['places_cache_days' => 20, 'traffic_refresh_days' => 20, 'places_per_day' => $expected, 'places_per_day_auto' => -1]);
        $this->asAdmin()->post(route('media.insights.usage.save'), $form)->assertSessionHas('success');
        $this->assertSame(0, ApiControl::settings()['places_per_day']);

        // No Auto refresh days setting any more; the TomTom Places limit is hidden while places come from Geoapify.
        $this->asAdmin()->get(route('media.insights.usage'))->assertOk()
            ->assertDontSee('Auto refresh days')->assertDontSee('refresh at most every')
            ->assertDontSee('for="tomtom_monthly_limit"', false)->assertSee('name="tomtom_monthly_limit"', false);
    }

    public function test_hourly_runs_spread_the_cycle_evenly(): void
    {
        $per = (int) ceil(ApiControl::activeHoardings() / 8);
        $this->assertSame($per, ApiControl::scheduleRoom('traffic') + ApiUsageLog::where('provider', 'tomtom_traffic')->where('source', 'scheduler')
            ->where('requested_at', '>=', now()->startOfDay())->where('credits_consumed', '>', 0)->count());

        ApiUsageLog::create(['provider' => 'tomtom_traffic', 'media_id' => $this->media->id, 'status' => ApiUsageLog::SUCCESS,
            'credits_consumed' => 1, 'source' => 'scheduler', 'requested_at' => now()]);
        $room = ApiControl::scheduleRoom('traffic');
        ApiUsageLog::create(['provider' => 'tomtom_traffic', 'media_id' => $this->media->id, 'status' => ApiUsageLog::SUCCESS,
            'credits_consumed' => 1, 'source' => 'viewer', 'requested_at' => now()]);
        $this->assertSame($room, ApiControl::scheduleRoom('traffic'), 'page views do not use the hourly share');

        ApiControl::save($this->defaults(['spread_evenly' => false]));
        $this->assertNull(ApiControl::scheduleRoom('traffic'));
    }

    public function test_run_times_are_set_from_super_admin(): void
    {
        // Saved from the page: nights only (10 PM → 6 AM). Places and traffic always run once a day,
        // at the start of the window, even if another choice is sent.
        $this->asAdmin()->post(route('media.insights.usage.save'), $this->defaults([
            'run_places_every' => 'every3', 'run_traffic_every' => 'hourly', 'run_from_hour' => 22, 'run_to_hour' => 6,
        ]))->assertRedirect();
        $this->assertSame('daily', ApiControl::settings()['run_places_every']);
        $this->assertSame('daily', ApiControl::settings()['run_traffic_every']);
        $this->assertSame('0 22 * * *', ApiControl::runCron('places'));
        $this->assertSame('0 22 * * *', ApiControl::runCron('traffic'));

        $at = fn (int $h) => now()->setTime($h, 0);
        $this->assertTrue(ApiControl::inRunWindow($at(23)));
        $this->assertTrue(ApiControl::inRunWindow($at(3)));
        $this->assertFalse(ApiControl::inRunWindow($at(12)));

        // Any time of day: both runs at midnight, and the one daily run takes all of today's share.
        ApiControl::save($this->defaults(['run_from_hour' => 0, 'run_to_hour' => 24]));
        $this->assertSame('0 0 * * *', ApiControl::runCron('places'));
        $this->assertSame('0 0 * * *', ApiControl::runCron('traffic'));
        $this->assertSame(400, ApiControl::runShare('places', 400, $at(0)));
        $this->assertSame(400, ApiControl::runShare('traffic', 400, $at(0)));

        // The page offers only "Once a day" for both runs.
        $this->asAdmin()->get(route('media.insights.usage'))->assertOk()
            ->assertSee('Daily places run')->assertSee('Daily traffic run')->assertDontSee('Every 2 hours');
    }

    public function test_page_shows_whether_the_server_scheduler_runs(): void
    {
        \Illuminate\Support\Facades\Cache::forget(ApiControl::HEARTBEAT_KEY);
        $this->asAdmin()->get(route('media.insights.usage'))->assertOk()
            ->assertSee('Server scheduler not running')->assertSee('php artisan schedule:run', false)->assertSee('Automatic run times');

        \Illuminate\Support\Facades\Cache::forever(ApiControl::HEARTBEAT_KEY, now()->timestamp);
        $this->asAdmin()->get(route('media.insights.usage'))->assertOk()->assertSee('Server scheduler running');
    }

    public function test_shorter_cycle_makes_older_data_due(): void
    {
        $this->fakeTomTom();
        app(HoardingTrafficService::class)->fetchAndStore($this->media->id, 'admin', 1);
        $traffic = app(HoardingTrafficService::class);
        $this->assertFalse($traffic->dueQuery()->where('m.id', $this->media->id)->exists());

        // Fetched 10 days ago under a 15-day cycle: due now that the cycle is 8 days.
        DB::table('hoarding_traffic_data')->where('media_id', $this->media->id)
            ->update(['traffic_updated_at' => now()->subDays(10), 'next_refresh_at' => now()->addDays(5)]);
        $this->assertTrue($traffic->dueQuery()->where('m.id', $this->media->id)->exists());
    }

    public function test_failed_request_is_retried_then_succeeds(): void
    {
        // Max 1 retry, shortest wait: one HTTP 500, then the real answer.
        config(['services.insights.retry_times' => 1, 'services.insights.retry_sleep_ms' => 1]);
        Http::fakeSequence()
            ->push(['error' => 'down'], 500)
            ->push(['flowSegmentData' => ['frc' => 'FRC2', 'currentSpeed' => 30, 'freeFlowSpeed' => 50,
                'currentTravelTime' => 120, 'freeFlowTravelTime' => 72, 'confidence' => 0.9, 'roadClosure' => false]], 200);

        $r = app(HoardingTrafficService::class)->fetchAndStore($this->media->id, 'admin', 1);

        $this->assertSame('success', $r['status'], $r['message'] ?? '');
        Http::assertSentCount(2);
        // The wait is kept between 200 ms and 10 s, and doubles each time.
        $this->assertSame([1, 200], \App\Support\OutboundRateLimit::retryPolicy());
        $this->assertSame(400, \App\Support\OutboundRateLimit::backoffMs(200, 1));
        $this->assertSame(10000, \App\Support\OutboundRateLimit::backoffMs(8000, 3));
    }

    public function test_bad_key_is_not_retried(): void
    {
        config(['services.insights.retry_times' => 3, 'services.insights.retry_sleep_ms' => 1]);
        Http::fake(['*' => Http::response(['error' => 'forbidden'], 403)]);

        app(HoardingTrafficService::class)->fetchAndStore($this->media->id, 'admin', 1);

        Http::assertSentCount(1);
    }

    public function test_failed_api_request_alerts_admin_once_and_shows_on_dashboard(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        \Illuminate\Support\Facades\Cache::flush();
        config(['mail.admin_email' => 'alerts@example.test', 'services.insights.retry_times' => 0]);
        Http::fake(['*' => Http::response(['error' => 'forbidden'], 403)]);

        app(HoardingTrafficService::class)->fetchAndStore($this->media->id, 'admin', 1);
        app(HoardingTrafficService::class)->fetchAndStore($this->media->id, 'admin', 1);

        // One bell notification for two failures of the same kind.
        $this->assertSame(1, DB::table('panel_notifications')->where('type', 'api_failed')
            ->where('created_at', '>=', now()->subMinute())->count());
        $this->assertStringContainsString('TomTom Traffic failed: API key rejected (HTTP 403)',
            (string) DB::table('panel_notifications')->where('type', 'api_failed')->latest('id')->value('title'));

        // The dashboard warns until the API works again.
        $this->asAdmin()->get(route('dashboard'))->assertOk()
            ->assertSee('Location Insights API problem')->assertSee('API key rejected (HTTP 403)');

        $failures = \App\Support\ApiFailureAlert::recent();
        $this->assertSame('tomtom_traffic', $failures[0]['provider']);
        $this->assertSame(2, $failures[0]['count']);
    }

    public function test_traffic_run_stops_after_repeated_tomtom_errors(): void
    {
        config(['services.insights.retry_times' => 0]);
        Http::fake(['*' => Http::response(['error' => 'server error'], 500)]);

        \Illuminate\Support\Facades\Artisan::call('refresh:hoarding-traffic', ['--limit' => 20]);
        $out = \Illuminate\Support\Facades\Artisan::output();

        $this->assertStringContainsString(\App\Support\CronLog::STOPPED_MARK, $out);
        Http::assertSentCount(\App\Console\Commands\RefreshHoardingTraffic::MAX_FAILS_IN_A_ROW);
    }

    public function test_cron_runs_are_logged_and_failures_alerted(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        \Illuminate\Support\Facades\Cache::forget('cron-log-ready');
        \Illuminate\Support\Facades\Cache::forget('cron-alert:traffic:failed');
        config(['mail.admin_email' => 'alerts@example.test']);
        $log = \App\Models\ScheduledRunLog::class;

        // A good run.
        \App\Support\CronLog::start('traffic', 'refresh:hoarding-traffic');
        \App\Support\CronLog::finish('traffic', true, "TomTom traffic: 0/2000 used\nDone: 3 updated, 0 failed.");
        $ok = $log::where('task', 'traffic')->latest('id')->first();
        $this->assertSame('success', $ok->status);
        $this->assertSame('Done: 3 updated, 0 failed.', $ok->summary());
        $this->assertNull($ok->alerted_at);

        // A failed run: logged, admin bell + email.
        \App\Support\CronLog::start('traffic', 'refresh:hoarding-traffic');
        \App\Support\CronLog::finish('traffic', false, 'Traffic run failed: database went away');
        $bad = $log::where('task', 'traffic')->latest('id')->first();
        $this->assertSame('failed', $bad->status);
        $this->assertNotNull($bad->alerted_at);
        $this->assertSame(1, DB::table('panel_notifications')->where('type', 'cron_failed')->where('created_at', '>=', now()->subMinute())->count());

        // A run that never finished (crash) is closed as failed when the next one starts;
        // the alert is not repeated within 6 hours.
        \App\Support\CronLog::start('traffic', 'refresh:hoarding-traffic');
        $crashed = $log::where('task', 'traffic')->latest('id')->first();
        \App\Support\CronLog::start('traffic', 'refresh:hoarding-traffic');
        $this->assertSame('failed', $crashed->fresh()->status);
        $this->assertStringContainsString('Stopped without finishing', $crashed->fresh()->output);
        $this->assertSame(1, DB::table('panel_notifications')->where('type', 'cron_failed')->where('created_at', '>=', now()->subMinute())->count());

        // "[stopped]" in the output = stopped early.
        \App\Support\CronLog::finish('traffic', true, \App\Support\CronLog::STOPPED_MARK . ' TomTom failed 5 times in a row');
        $this->assertSame('stopped', $log::where('task', 'traffic')->latest('id')->first()->status);

        // Shown to Super Admin.
        $this->asAdmin()->get(route('media.insights.usage'))->assertOk()
            ->assertSee('Automatic run log')->assertSee('Traffic run')->assertSee('Stopped early');
    }

    public function test_admin_sets_insight_values_and_the_website_shows_them(): void
    {
        $enc = base64_encode((string) $this->media->id);
        $panel = fn () => $this->getJson(route('media.insights.show', $enc))->json('html');

        // The media list carries the AI Insights column and modal.
        $this->asAdmin()->get(route('media.list'))->assertOk()->assertSee('AI Insights')->assertSee('iv-open', false);

        $this->asAdmin()->getJson(route('media.insight-values', $enc))->assertOk()
            ->assertJsonStructure(['ok', 'media', 'calculated' => ['traffic', 'visibility', 'premium', 'audience', 'recommendations'],
                'dates' => ['traffic' => ['updated', 'expires'], 'visibility' => ['updated', 'expires'], 'premium' => ['updated', 'expires']],
                'manual', 'history', 'options']);

        // Audience shares must add up to 100.
        $this->asAdmin()->postJson(route('media.insight-values.save', $enc), ['audience' => ['Students' => 60, 'Corporate' => 30]])
            ->assertStatus(422)->assertJson(['ok' => false]);
        $this->asAdmin()->postJson(route('media.insight-values.save', $enc), ['visibility' => 11])->assertStatus(422);

        $this->asAdmin()->postJson(route('media.insight-values.save', $enc), [
            'traffic' => 'Heavy traffic', 'visibility' => '8.5', 'premium' => '',
            'audience' => ['Students' => 60, 'Corporate' => 40],
            'recommendations' => ['FMCG' => 'Strong fit'],
        ])->assertOk()->assertJson(['ok' => true]);

        $html = $panel();
        $this->assertStringContainsString('Heavy traffic', $html);
        $this->assertStringContainsString('8.5', $html);
        $this->assertStringContainsString('Students · 60%', $html);
        $this->assertStringContainsString('Updated by Brand Adda', $html);

        // Every change is kept as previous → new.
        $rows = DB::table('media_insight_history')->where('media_id', $this->media->id)->where('kind', 'manual')->pluck('field')->all();
        $this->assertEqualsCanonicalizing(['traffic', 'visibility', 'audience', 'recommendations'], $rows);
        $vis = DB::table('media_insight_history')->where('media_id', $this->media->id)->where('field', 'visibility')->first();
        $this->assertSame('8.5 / 10', $vis->new_value);
        $this->assertSame('calculated', $vis->old_source);   // visibility is worked out from the media's details
        $this->assertSame('manual', $vis->new_source);
        $this->assertSame('tomtom_traffic', DB::table('media_insight_history')->where('media_id', $this->media->id)->where('field', 'traffic')->value('old_source'));

        // The modal's history shows where each side came from.
        $hist = collect($this->asAdmin()->getJson(route('media.insight-values', $enc))->json('history'))->firstWhere('field', 'Visibility Score');
        $this->assertSame(['Calculated', 'Manual'], [$hist['old_src'], $hist['new_src']]);

        // Clearing all brings the calculated values back on the website.
        $this->asAdmin()->postJson(route('media.insight-values.save', $enc), [])->assertOk();
        $this->assertStringNotContainsString('Updated by Brand Adda', $panel());
    }

    public function test_api_refresh_keeps_previous_and_new_traffic_level(): void
    {
        $flow = fn ($speed) => Http::response(['flowSegmentData' => [
            'frc' => 'FRC2', 'currentSpeed' => $speed, 'freeFlowSpeed' => 50, 'currentTravelTime' => 120,
            'freeFlowTravelTime' => 72, 'confidence' => 0.9, 'roadClosure' => false,
        ]], 200);
        // First refresh: 30 of 50 km/h → Heavy traffic; second: 50 of 50 → Free-flowing.
        Http::fake(['*' => Http::sequence()->pushResponse($flow(30))->pushResponse($flow(50))]);
        app(HoardingTrafficService::class)->fetchAndStore($this->media->id, 'admin', 1);
        app(HoardingTrafficService::class)->fetchAndStore($this->media->id, 'admin', 1);

        $h = DB::table('media_insight_history')->where('media_id', $this->media->id)->where('field', 'traffic')->latest('id')->first();
        $this->assertSame('Heavy traffic', $h->old_value);
        $this->assertSame('Free-flowing traffic', $h->new_value);
        $this->assertSame('auto', $h->kind);
        $this->assertSame('tomtom_traffic', $h->source);
        $this->assertSame(['tomtom_traffic', 'tomtom_traffic'], [$h->old_source, $h->new_source]);

        // The modal shows when the traffic value was updated and when it expires.
        $dates = app(\App\Http\Services\Insights\InsightOverrideService::class)->dates($this->media->id)['traffic'];
        $this->assertSame(now()->format('d M Y'), $dates['updated']);
        $this->assertSame(now()->addDays((int) config('services.tomtom.traffic_refresh_days', 15))->format('d M Y'), $dates['expires']);
        $this->assertFalse($dates['expired']);
    }
}
