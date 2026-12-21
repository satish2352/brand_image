<?php

use App\Support\ApiControl;
use App\Support\CronLog;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Stringable;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| The server needs one cron line:
|   * * * * * php /path/to/artisan schedule:run >> /dev/null 2>&1
|
| Every task below is written to scheduled_run_logs (Super Admin → API Request
| Manager → Automatic run log). A run that fails or stops early alerts Brand
| Adda in the admin bell and by email to ADMIN_EMAIL (at most every 6 hours per
| task). See App\Support\CronLog.
*/
$logged = function (Event $event, string $task, string $command): Event {
    return $event
        ->before(fn () => CronLog::start($task, $command))
        ->onSuccess(fn (Stringable $output) => CronLog::finish($task, true, (string) $output))
        ->onFailure(fn (Stringable $output) => CronLog::finish($task, false, (string) $output));
};

/* Lets the API Request Manager show whether the server scheduler runs. */
Schedule::call(fn () => Cache::forever(ApiControl::HEARTBEAT_KEY, now()->timestamp))
    ->everyMinute()
    ->name('scheduler-heartbeat');

/* ============ MEDIA LOCATION INSIGHTS ============
   Run times are set in Super Admin → API Request Manager (places: once a day;
   traffic: how often), within the hours set there. --sync does the work in this
   process, so the one cron line is all the server needs (no queue worker). Each
   run takes only its share of the day's hoardings and stays within the free
   daily limits.

   runInBackground: the places and traffic runs start together and neither
   holds up the other or the heartbeat. withoutOverlapping(180): a run that is
   still going is not started twice; if a run is killed, its lock frees itself
   after 3 hours instead of blocking the next day's run. */
$logged(Schedule::command('insights:enrich --sync'), 'places', 'insights:enrich --sync')
    ->cron(ApiControl::runCron('places'))
    ->when(fn () => ApiControl::autoRun('places') && ApiControl::inRunWindow())
    ->withoutOverlapping(180)
    ->onOneServer()
    ->runInBackground();

/* ============ DISTRICT LANDMARKS (Nearby Landmark search) ============
   Every landmark of each district with hoardings, from Geoapify. Half an hour
   after the places run, sharing its daily limit; only districts whose list is
   missing or older than 90 days are fetched. */
$logged(Schedule::command('insights:district-places'), 'district-places', 'insights:district-places')
    ->cron(preg_replace('/^0 /', '30 ', ApiControl::runCron('places')))
    ->when(fn () => ApiControl::autoRun('places') && ApiControl::inRunWindow())
    ->withoutOverlapping(180)
    ->onOneServer()
    ->runInBackground();

/* ============ HOARDING TRAFFIC (TomTom Traffic Flow) ============
   Only calls TomTom for hoardings that are due. Capped by the daily limit set
   in the API Request Manager. Stops early after repeated TomTom errors. */
$logged(Schedule::command('refresh:hoarding-traffic'), 'traffic', 'refresh:hoarding-traffic')
    ->cron(ApiControl::runCron('traffic'))
    ->when(fn () => ApiControl::autoRun('traffic') && ApiControl::inRunWindow())
    ->withoutOverlapping(180)
    ->onOneServer()
    ->runInBackground();

/* ============ NIGHTLY CLEAN-UP ============
   Vendor activity log, notifications (admin bell + panels) and the API request
   log keep 6 months; this run log keeps 90 days. Spread out from 2 AM. */
$logged(Schedule::command('model:prune', ['--model' => [\App\Models\VendorActivityLog::class]]), 'prune-vendor', 'model:prune VendorActivityLog')
    ->dailyAt('02:00')->withoutOverlapping(60)->onOneServer();

$logged(Schedule::command('model:prune', [
    '--model' => [\App\Models\Notification::class, \App\Models\PanelNotification::class],
]), 'prune-notify', 'model:prune Notification, PanelNotification')
    ->dailyAt('02:15')->withoutOverlapping(60)->onOneServer();

$logged(Schedule::command('model:prune', ['--model' => [\App\Models\ApiUsageLog::class]]), 'prune-api-log', 'model:prune ApiUsageLog')
    ->dailyAt('02:30')->withoutOverlapping(60)->onOneServer();

$logged(Schedule::command('model:prune', ['--model' => [\App\Models\ScheduledRunLog::class, \App\Models\MediaInsightHistory::class]]), 'prune-cron-log', 'model:prune ScheduledRunLog, MediaInsightHistory')
    ->dailyAt('02:45')->withoutOverlapping(60)->onOneServer();
