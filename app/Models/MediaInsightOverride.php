<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Location Insights values set by hand; NULL = use the calculated value. */
class MediaInsightOverride extends Model
{
    protected $table = 'media_insight_overrides';

    protected $guarded = [];

    protected $casts = [
        'visibility_score' => 'float',
        'premium_score'    => 'float',
        'audience'         => 'array',
        'recommendations'  => 'array',
    ];
}
