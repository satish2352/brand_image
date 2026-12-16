<?php

namespace App\Console\Commands;

use App\Http\Services\Insights\MediaInsightsService;
use App\Jobs\EnrichMediaInsightsJob;
use App\Support\CronLog;
use Illuminate\Console\Command;
use Throwable;

/**
 * Queue hoardings that are due a nearby-places refresh.
 *
 * "Due" = never fetched, moved (coordinates changed), provider switched, or
 * past its cache expiry — see MediaInsightsService::dueForRefresh(). Runs
 * from the scheduler (routes/console.php); safe to run by hand.
 *
 * It never queues more than the remaining credit budget can pay for, even
 * assuming every hoarding needs a fresh request (in practice neighbours share
 * a saved location and cost nothing). Each job re-checks the budget under a
 * lock before spending, so the budget holds even if this over-estimates.
 */
class EnrichMediaInsights extends Command
{
    protected $signature = 'insights:enrich
                            {--limit= : Most hoardings to queue this run (default GEOAPIFY_BATCH_SIZE)}
                            {--sync : Process in this process instead of queueing (small runs / no worker)}
                            {--dry-run : Only report what would be queued}';

    protected $description = 'Queue nearby-places refresh for hoardings that are due, within the API credit budget';

    /** Stop the run after this many failed hoardings in a row (provider down), to save the free limit. */
    public const MAX_FAILS_IN_A_ROW = 5;

    /** Set by SIGTERM / SIGINT: finish the current hoarding, then stop cleanly. */
    private bool $shutdown = false;

    public function handle(MediaInsightsService $insights): int
    {
        if (defined('SIGTERM')) {
            $this->trap([SIGTERM, SIGINT], fn () => $this->shutdown = true);
        }

        try {
            return $this->run_($insights);
        } catch (Throwable $e) {
            // Fail cleanly: the run log records it and Brand Adda is alerted.
            report($e);
            $this->error('Places run failed: ' . $e->getMessage());

            return self::FAILURE;
        }
    }

    private function run_(MediaInsightsService $insights): int
    {
        $quota = $insights->quota();

        if (!$quota['configured']) {
            $this->warn(ucfirst($quota['provider']) . ' API key is not configured; nothing queued.');
            return self::SUCCESS;
        }
        if ($quota['paused']) {
            $this->warn(ucfirst($quota['provider']) . ' is paused after a 429 from the provider; try again later.');
            return self::SUCCESS;
        }

        $batch = (int) ($this->option('limit') ?: max((int) config('services.geoapify.batch_size', 500),
            (int) (\App\Support\ApiControl::perDay('places') ?? 0)));
        // Worst case every one of them costs max_cost credits.
        $affordable = intdiv($quota['remaining'], max(1, $quota['max_cost']));
        $take = max(0, min($batch, $affordable));
        // Spread evenly (API Request Manager): about hoardings / refresh-days per day.
        $room = $this->option('limit') ? null : \App\Support\ApiControl::scheduleRoom('places');
        if ($room !== null) {
            $share = \App\Support\ApiControl::runShare('places', $room);
            $this->line("Spread evenly: {$room} more hoarding(s) allowed today; this run takes {$share}.");
            $take = min($take, $share);
        }

        $this->line(sprintf('%s: %d/%d credits used this %s, %d remaining (≤%d per request).',
            ucfirst($quota['provider']), $quota['used'], $quota['limit'], $quota['period'],
            $quota['remaining'], $quota['max_cost']));

        if ($take === 0) {
            $this->warn('Nothing to fetch now: the daily limit or today\'s even share is used up.');
            return self::SUCCESS;
        }

        $ids = $insights->dueForRefresh($take);
        $this->info(count($ids) . ' hoarding(s) due; ' . ($this->option('dry-run') ? 'dry run, nothing queued.' : 'processing.'));

        if ($this->option('dry-run') || !$ids) {
            return self::SUCCESS;
        }

        $inARow = 0;
        foreach ($ids as $id) {
            if ($this->shutdown) {
                $this->warn(CronLog::STOPPED_MARK . ' Shutdown requested; stopped cleanly. The rest is fetched on the next run.');
                break;
            }
            if ($this->option('sync')) {
                try {
                    $r = $insights->refresh($id, null, 'scheduler');
                } catch (Throwable $e) {
                    // One hoarding's error (bad data, DB hiccup) must not end the run.
                    report($e);
                    $r = ['status' => 'failed'];
                }
                $this->line("  #{$id}: {$r['status']}");
                if ($r['status'] === 'quota_blocked') {
                    $this->warn('Budget reached; stopping.');
                    break;
                }
                // Provider down (already retried): stop instead of spending today's limit on errors.
                if (in_array($r['status'], ['quota_exceeded', 'disabled'], true)) {
                    $this->warn(CronLog::STOPPED_MARK . ' ' . ($r['status'] === 'disabled'
                        ? 'Places requests were switched off by Super Admin; stopping.'
                        : 'The provider returned 429 (quota or rate limit); stopping this run.'));
                    break;
                }
                $inARow = $r['status'] === 'failed' ? $inARow + 1 : 0;
                if ($inARow >= self::MAX_FAILS_IN_A_ROW) {
                    $this->warn(CronLog::STOPPED_MARK . " {$inARow} hoardings failed in a row; stopping this run. Check the request log.");
                    break;
                }
            } else {
                EnrichMediaInsightsJob::dispatch($id);
            }
        }

        return self::SUCCESS;
    }
}
