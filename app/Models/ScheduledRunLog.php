<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/** One automatic (cron) run: see App\Support\CronLog. */
class ScheduledRunLog extends Model
{
    use MassPrunable;

    public const RETENTION_DAYS = 90;

    public const TASK_LABELS = [
        'places'          => 'Places run',
        'traffic'         => 'Traffic run',
        'district-places' => 'District landmarks run',
        'prune-vendor'    => 'Clean-up: vendor activity log',
        'prune-notify'    => 'Clean-up: notifications',
        'prune-api-log'   => 'Clean-up: API request log',
        'prune-cron-log'  => 'Clean-up: run log and insight history',
    ];

    protected $guarded = [];

    protected $casts = [
        'started_at'  => 'datetime',
        'finished_at' => 'datetime',
        'alerted_at'  => 'datetime',
    ];

    public function prunable(): Builder
    {
        return static::where('started_at', '<', now()->subDays(self::RETENTION_DAYS));
    }

    public function label(): string
    {
        return self::TASK_LABELS[$this->task] ?? $this->task;
    }

    /** Last non-empty line of the output: a one-line summary for the table. */
    public function summary(): string
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->output))));

        return $lines ? end($lines) : '';
    }
}
