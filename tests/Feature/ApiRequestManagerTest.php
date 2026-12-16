<?php

namespace Tests\Feature;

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
            'geoapify_daily_limit' => 3000, 'tomtom_daily_limit' => 2000, 'tomtom_traffic_daily_limit' => 2000, 'tomtom_plan_daily_limit' => 2500,
            'places_auto' => true, 'traffic_auto' => true, 'fetch_on_view' => true, 'places_cache_days' => 8, 'traffic_refresh_days' => 8,
            'geoapify_places' => 60, 'spread_evenly' => true, 'auto_cycle' => false, // these tests set the days by hand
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
            'places_provider' => 'tomtom', 'geoapify_daily_limit' => 1200, 'tomtom_daily_limit' => 900,
            'tomtom_traffic_daily_limit' => 300, 'tomtom_plan_daily_limit' => 1000, 'places_cache_days' => 30,
            'traffic_refresh_days' => 7, 'geoapify_places' => 40, 'spread_evenly' => '1', 'tomtom_enabled' => '1', 'places_auto' => '1',
            // geoapify_enabled, tomtom_traffic_enabled, traffic_auto, fetch_on_view unticked
        ])->assertRedirect(route('media.insights.usage'))->assertSessionHas('success');

        $s = ApiControl::settings();
        $this->assertSame('tomtom', $s['places_provider']);
        $this->assertSame(300, $s['tomtom_traffic_daily_limit']);
        $this->assertSame(1000, $s['tomtom_plan_daily_limit']);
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
            'services.api_control.per_day' => ['places' => 0, 'traffic' => 0], 'services.api_control.entered_days' => ['places' => 7, 'traffic' => 7]]);
        $auto = (int) ceil(ApiControl::activeHoardings() / 7);
        $this->assertSame($auto, ApiControl::perDay('traffic'));          // nothing set: follows the hoardings

        // One more active hoarding changes it by itself.
        MediaManagement::forceCreate(array_merge($this->media->getAttributes(), ['id' => null, 'hoarding_code' => 'HDAPI' . random_int(10000, 99999)]));
        config(['services.api_control.entered_days.traffic' => 1]);
        $this->assertSame(ApiControl::activeHoardings(), ApiControl::perDay('traffic'));

        $form = ['places_provider' => 'geoapify', 'geoapify_daily_limit' => 3000, 'tomtom_daily_limit' => 0,
            'tomtom_traffic_daily_limit' => 2000, 'tomtom_plan_daily_limit' => 2500, 'places_cache_days' => 30,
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

    public function test_shared_tomtom_plan_blocks_traffic(): void
    {
        Http::fake();
        $used = ApiControl::usedToday('tomtom') + ApiControl::usedToday('tomtom_traffic');
        ApiUsageLog::create(['provider' => 'tomtom', 'status' => ApiUsageLog::SUCCESS, 'credits_consumed' => 5, 'source' => 'scheduler', 'requested_at' => now()]);
        ApiControl::save($this->defaults(['tomtom_plan_daily_limit' => $used + 5]));

        $this->assertSame(0, ApiControl::tomTomShared()['remaining']);
        $r = app(HoardingTrafficService::class)->fetchAndStore($this->media->id, 'scheduler');

        $this->assertSame('limit', $r['status']);
        Http::assertNothingSent();
        $this->assertDatabaseHas('api_usage_logs', ['provider' => 'tomtom_traffic', 'media_id' => $this->media->id, 'status' => ApiUsageLog::QUOTA_BLOCKED]);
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
        $this->assertSame(875, $p['tomtom_requests']);
        $this->assertTrue($p['geoapify_ok'] && $p['tomtom_ok']);

        // 10,000 every 8 days at 60 places is over Geoapify's 3,000 free credits...
        $p = ApiControl::plan(10000, 8, 60, 'geoapify');
        $this->assertSame(3750, $p['geoapify_credits']);
        $this->assertFalse($p['geoapify_ok']);
        $this->assertSame(10, $p['min_days']);
        // ...but fits with 40 places (2 credits).
        $this->assertTrue(ApiControl::plan(10000, 8, 40, 'geoapify')['geoapify_ok']);

        // Places from TomTom: places + traffic share 2,500.
        $p = ApiControl::plan(10000, 8, 60, 'tomtom');
        $this->assertSame(2500, $p['tomtom_requests']);
        $this->assertTrue($p['tomtom_ok']);
        $this->assertFalse(ApiControl::plan(10000, 7, 60, 'tomtom')['tomtom_ok']);
    }

    public function test_automatic_per_day_follows_the_entered_days_even_with_auto_on(): void
    {
        // e.g. 4,612 hoardings, 20 days entered → 231 a day, even while Auto refresh days is on.
        ApiControl::save($this->defaults(['auto_cycle' => true, 'places_cache_days' => 20, 'traffic_refresh_days' => 20,
            'places_per_day' => 0, 'traffic_per_day' => 0]));
        ApiControl::apply();
        $expected = (int) ceil(ApiControl::activeHoardings() / 20);
        $this->assertSame($expected, ApiControl::perDay('places'));
        $this->assertSame($expected, ApiControl::perDay('traffic'));
        $this->assertSame($expected, ApiControl::plan(ApiControl::activeHoardings(), 20, 60, 'geoapify')['per_day']);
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

    public function test_auto_refresh_days_follow_the_hoarding_count(): void
    {
        $s = ApiControl::settings();
        $s = array_merge($s, ['places_provider' => 'geoapify', 'geoapify_places' => 60, 'geoapify_daily_limit' => 2500,
            'tomtom_traffic_daily_limit' => 2000, 'tomtom_plan_daily_limit' => 2500]);

        // 60 places = 3 credits; 80% of 2,500 = 2,000 credits a day for the hourly runs.
        $a = ApiControl::autoCycle($s, 4596);
        $this->assertSame(8, $a['places_days']);
        $this->assertLessThanOrEqual(2000, $a['places_units']);
        $b = ApiControl::autoCycle($s, 15000);
        $c = ApiControl::autoCycle($s, 20000);
        $this->assertSame(25, $b['places_days']);
        $this->assertSame(34, $c['places_days']);                // more hoardings -> longer cycle
        $this->assertLessThanOrEqual(2000, $c['places_units']);   // still inside the free plan
        $this->assertSame(14, $c['traffic_days']);                // 80% of 2,000 traffic requests
        $this->assertTrue($c['places_fits'] && $c['traffic_fits']);

        // A tiny traffic limit cannot cover 15,000 hoardings even in a year: flagged.
        $this->assertFalse(ApiControl::autoCycle(array_merge($s, ['tomtom_traffic_daily_limit' => 50]), 15000)['traffic_fits']);

        // Saved with Auto on, the hourly runs use the worked-out days, and the page explains them.
        \Illuminate\Support\Facades\Cache::forget('api_control.active_hoardings');
        ApiControl::save($this->defaults(['auto_cycle' => true, 'places_cache_days' => 99, 'traffic_refresh_days' => 99]));
        $now = ApiControl::autoCycle(ApiControl::settings());
        $this->assertSame($now['places_days'], (int) config('services.geoapify.cache_days'));
        $this->assertSame($now['traffic_days'], (int) config('services.tomtom.traffic_refresh_days'));
        $this->asAdmin()->get(route('media.insights.usage'))->assertOk()->assertSee('Auto is on')->assertSee('Auto refresh days');

        // Auto off: the hand-set days apply again.
        ApiControl::save($this->defaults(['auto_cycle' => false, 'places_cache_days' => 12]));
        $this->assertSame(12, (int) config('services.geoapify.cache_days'));
    }

    public function test_auto_refreshes_at_most_once_a_week_on_the_free_plans(): void
    {
        $s = array_merge(ApiControl::settings(), ['places_provider' => 'geoapify', 'geoapify_places' => 20, 'geoapify_daily_limit' => 2500,
            'tomtom_traffic_daily_limit' => 2000, 'tomtom_plan_daily_limit' => 2500, 'auto_min_days' => 7]);

        // 4,601 hoardings would fit in 3 days (places) / 4 days (traffic), but Auto waits a week.
        $now = ApiControl::autoCycle($s, 4601);
        $this->assertSame(7, $now['places_days']);
        $this->assertSame(7, $now['traffic_days']);
        $this->assertSame(658, $now['places_per_day']);                 // 4,601 / 7, one credit each: far under 3,000 free
        $this->assertTrue($now['places_fits'] && $now['traffic_fits']);

        // Many hoardings: the free limits need more than a week, so the cycle grows by itself.
        $big = ApiControl::autoCycle($s, 20000);
        $this->assertSame(11, $big['places_days']);
        $this->assertSame(14, $big['traffic_days']);
        $this->assertLessThanOrEqual(2000, $big['places_units']);

        // Saved from the page: every 10 days instead.
        $this->asAdmin()->post(route('media.insights.usage.save'), $this->defaults(['auto_cycle' => 1, 'auto_min_days' => 10, 'geoapify_places' => 20]))
            ->assertRedirect();
        $this->assertSame(10, ApiControl::settings()['auto_min_days']);
        $this->assertGreaterThanOrEqual(10, (int) config('services.geoapify.cache_days'));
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
