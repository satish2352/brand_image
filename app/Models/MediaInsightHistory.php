<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/** One Location Insights value change: previous and new value, and who / what changed it. */
class MediaInsightHistory extends Model
{
    use MassPrunable;

    public const RETENTION_MONTHS = 12;

    public const UPDATED_AT = null;

    protected $table = 'media_insight_history';

    protected $guarded = [];

    protected $casts = ['created_at' => 'datetime'];

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subMonths(self::RETENTION_MONTHS));
    }
}
