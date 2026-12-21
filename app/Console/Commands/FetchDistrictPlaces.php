<?php

namespace App\Console\Commands;

use App\Http\Services\Insights\DistrictPlacesService;
use App\Http\Services\Insights\MediaInsightsService;
use App\Models\ApiUsageLog;
use App\Support\CronLog;
use Illuminate\Console\Command;
use Throwable;

/**
 * Saves every landmark of each district that has hoardings, for the "Nearby
 * Landmark" search. Only districts whose list is missing or old (90 days) are
 * fetched, within the daily Geoapify limit; the rest waits for the next day.
 * GEOAPIFY_DISTRICTS in .env limits it to some districts, e.g. on a test server.
 * Runs once a day (routes/console.php); safe by hand.
 */
class FetchDistrictPlaces extends Command
{
    protected $signature = 'insights:district-places
                            {--district= : Only these districts (names or ids, with commas), even if their lists are still fresh}
                            {--dry-run : Only list the districts that are due}';

    protected $description = 'Save all landmarks of every district with hoardings, for the Nearby Landmark search';

    /** Stop after this many failures in a row (Geoapify down). */
    private const MAX_FAILS_IN_A_ROW = 3;

    public function handle(DistrictPlacesService $places, MediaInsightsService $insights): int
    {
        $only = trim((string) $this->option('district'));
        $due = $only !== '' ? $places->districts($only) : $places->due();
        $asked = $only !== '' ? $only : (string) config('services.geoapify.districts');
        if ($asked !== '' && $places->districts($asked)->isEmpty()) {
            $this->warn("No district with active hoardings matches \"{$asked}\". There are: " . ($places->districts()->pluck('district_name')->implode(', ') ?: 'none') . '.');
        }
        $this->info($due->count() . ' district(s) due' . ($this->option('dry-run') ? ': ' . $due->pluck('district_name')->implode(', ') : '.'));

        if ($this->option('dry-run') || $due->isEmpty()) {
            return self::SUCCESS;
        }

        $saved = 0;
        $failed = 0;
        foreach ($due as $district) {
            try {
                $r = $places->refresh($district);
            } catch (Throwable $e) {
                report($e);
                $r = ['status' => ApiUsageLog::FAILED, 'message' => 'Unexpected error; see the application log.'];
            }
            $this->line("  {$district->district_name}: {$r['message']}");

            if ($r['status'] === ApiUsageLog::SUCCESS) {
                $saved++;
                $failed = 0;
                continue;
            }
            // Limit used up, switched off, no key or busy: the rest waits for the next run.
            if ($r['status'] !== ApiUsageLog::FAILED) {
                break;
            }
            if (++$failed >= self::MAX_FAILS_IN_A_ROW) {
                $this->warn(CronLog::STOPPED_MARK . " {$failed} districts failed in a row; stopping this run. Check the request log.");
                break;
            }
        }

        if ($saved) {
            $insights->rebuildPlaceIndex(); // the search shows them at once
        }
        $this->info("{$saved} district(s) saved.");

        return self::SUCCESS;
    }
}
