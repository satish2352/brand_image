<?php

namespace App\Http\Services\Insights;

use App\Models\HoardingTrafficData;
use App\Models\MediaInsight;
use App\Models\MediaInsightHistory;
use App\Models\MediaInsightOverride;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Location Insights values set by hand, and the history of every value.
 *
 * Super Admin (any media) and the media's vendor (own media) can replace a
 * calculated value from the media list. The website then shows the manual
 * value; clearing it brings the calculated one back. Every change, manual or
 * from a Geoapify / TomTom refresh, is kept as previous → new in
 * media_insight_history.
 */
class InsightOverrideService
{
    public const FIELDS = [
        'traffic'         => 'Estimated Daily Traffic',
        'visibility'      => 'Visibility Score',
        'premium'         => 'Premium Location Rating',
        'audience'        => 'Audience Type',
        'recommendations' => 'AI-Based Recommendations',
    ];

    public const TRAFFIC_LEVELS = ['Free-flowing traffic', 'Moderate traffic', 'Heavy traffic', 'Very heavy traffic', 'Road closed'];

    public const AUDIENCE_TYPES = ['Students', 'Corporate', 'Family', 'Premium', 'Other'];

    public const FITS = ['Strong fit', 'Moderate fit', 'Low fit'];

    /** Where a value came from, shown next to it in the history. */
    public const VALUE_SOURCES = [
        'geoapify'       => 'Geoapify',
        'tomtom'         => 'TomTom',
        'serpapi'        => 'Google Maps',
        'tomtom_traffic' => 'TomTom Traffic',
        'calculated'     => 'Calculated',
        'manual'         => 'Manual',
    ];

    public const SOURCE_LABELS = [
        'geoapify'       => 'Geoapify refresh',
        'tomtom'         => 'TomTom Places refresh',
        'serpapi'        => 'Google Maps refresh',
        'tomtom_traffic' => 'TomTom Traffic refresh',
        'recalculated'   => 'Recalculated (media details or scoring rules changed)',
        'admin'          => 'Brand Adda',
        'vendor'         => 'Vendor',
    ];

    /** Traffic level from TomTom speeds: current speed against free-flow speed. */
    public static function trafficLevel(?float $current, ?float $free, bool $closed): ?string
    {
        if ($closed) {
            return 'Road closed';
        }
        if ($current === null || !$free) {
            return null;
        }
        $ratio = $current / $free;

        return match (true) {
            $ratio >= 0.85 => 'Free-flowing traffic',
            $ratio >= 0.65 => 'Moderate traffic',
            $ratio >= 0.40 => 'Heavy traffic',
            default        => 'Very heavy traffic',
        };
    }

    /* ============================ READ ============================ */

    public function override(int $mediaId): ?MediaInsightOverride
    {
        try {
            return self::ready() ? MediaInsightOverride::where('media_id', $mediaId)->first() : null;
        } catch (Throwable $e) {
            Log::warning('Insight override unavailable: ' . $e->getMessage());

            return null;
        }
    }

    /** The calculated values (what Geoapify / TomTom and the rules give), in the override shape. */
    public function calculated(int $mediaId): array
    {
        $insight = MediaInsight::where('media_id', $mediaId)->first();
        $flow = app(HoardingTrafficService::class)->forDisplay($mediaId);
        $t = $flow['traffic'] ?? null;

        return [
            'traffic'         => $flow['traffic_data_available'] && $t
                ? self::trafficLevel($t['current_speed'] !== null ? (float) $t['current_speed'] : null,
                    $t['free_flow_speed'] !== null ? (float) $t['free_flow_speed'] : null, (bool) $t['road_closure'])
                : null,
            'visibility'      => $insight?->visibility_score !== null ? (float) $insight->visibility_score : null,
            'premium'         => $insight?->premium_score !== null ? (float) $insight->premium_score : null,
            'audience'        => self::audienceMap($insight?->audience),
            'recommendations' => self::recommendationMap($insight?->recommendations),
        ];
    }

    /** Manual values in the same shape (null = not set). */
    public function manual(?MediaInsightOverride $o): array
    {
        return [
            'traffic'         => $o?->traffic_level,
            'visibility'      => $o?->visibility_score,
            'premium'         => $o?->premium_score,
            'audience'        => $o?->audience ?: null,
            'recommendations' => $o?->recommendations ?: null,
        ];
    }

    public function history(int $mediaId, int $limit = 60): array
    {
        if (!self::ready()) {
            return [];
        }

        $insight = MediaInsight::where('media_id', $mediaId)->first();
        // Rows saved before sources were recorded: work them out from the change itself.
        // The first manual change of a value always replaced the calculated one.
        $firstManual = MediaInsightHistory::where('media_id', $mediaId)->where('kind', 'manual')
            ->selectRaw('field, MIN(id) as id')->groupBy('field')->pluck('id', 'field');
        $guess = function (MediaInsightHistory $h, string $side) use ($insight, $firstManual): ?string {
            if ($h->kind === 'auto') {
                return $h->source === 'recalculated' ? self::calculatedSource($h->field, $insight) : $h->source;
            }
            $backToCalc = str_contains((string) $h->new_value, '(back to calculated)');

            return $side === 'new'
                ? ($backToCalc ? self::calculatedSource($h->field, $insight) : 'manual')
                : ((int) ($firstManual[$h->field] ?? 0) === (int) $h->id ? self::calculatedSource($h->field, $insight) : null);
        };

        return MediaInsightHistory::where('media_id', $mediaId)->orderByDesc('created_at')->orderByDesc('id')
            ->limit($limit)->get()
            ->map(fn (MediaInsightHistory $h) => [
                'at'    => $h->created_at?->format('d M Y, h:i A'),
                'field' => self::FIELDS[$h->field] ?? $h->field,
                'old'   => $h->old_value ?? '—',
                'new'   => $h->new_value ?? '—',
                'old_src' => self::VALUE_SOURCES[$h->old_source ?? $guess($h, 'old') ?? ''] ?? null,
                'new_src' => self::VALUE_SOURCES[$h->new_source ?? $guess($h, 'new') ?? ''] ?? null,
                'kind'  => $h->kind,
                'by'    => self::SOURCE_LABELS[$h->source] ?? $h->source,
                'name'  => $h->changed_by_name,
            ])->all();
    }

    /** Everything the media list modal shows. */
    public function snapshot(int $mediaId): array
    {
        app(MediaInsightsService::class)->applyCurrentRules($mediaId);
        $o = $this->override($mediaId);

        return [
            'calculated' => $this->calculated($mediaId),
            'dates'      => $this->dates($mediaId),
            'manual'     => $this->manual($o),
            'updated'    => $o ? ['at' => $o->updated_at?->format('d M Y, h:i A'), 'by' => $o->updated_by_name] : null,
            'history'    => $this->history($mediaId),
            'options'    => [
                'traffic_levels' => self::TRAFFIC_LEVELS,
                'audience_types' => self::AUDIENCE_TYPES,
                'fits'           => self::FITS,
                'sectors'        => MediaScoringService::SECTOR_LABELS,
            ],
        ];
    }

    /**
     * When each calculated value was last updated and when it expires, i.e.
     * when the daily run fetches it again:
     *  - traffic: TomTom Traffic, kept services.tomtom.traffic_refresh_days;
     *  - premium / audience / recommendations: nearby places (Geoapify /
     *    TomTom), kept until places_expires_at (the provider's cache days);
     *  - visibility: the media's own details, no expiry (recalculated when
     *    the media is edited).
     */
    public function dates(int $mediaId): array
    {
        $fmt = fn ($d) => $d?->format('d M Y');
        $insight = MediaInsight::where('media_id', $mediaId)->first();
        $traffic = HoardingTrafficData::where('media_id', $mediaId)->first();
        $trafficAt = $traffic?->traffic_updated_at;
        $places = ['updated' => $fmt($insight?->places_fetched_at), 'expires' => $fmt($insight?->places_expires_at),
            'expired' => (bool) $insight?->places_expires_at?->isPast()];

        return [
            'traffic' => ['updated' => $fmt($trafficAt),
                'expires' => $fmt($trafficAt?->copy()->addDays(max(1, (int) config('services.tomtom.traffic_refresh_days', 15)))),
                'expired' => (bool) $trafficAt?->copy()->addDays(max(1, (int) config('services.tomtom.traffic_refresh_days', 15)))->isPast()],
            'visibility'      => ['updated' => $fmt($insight?->calculated_at), 'expires' => null, 'expired' => false,
                'note' => 'No expiry: recalculated when the media details change'],
            'premium'         => $places,
            'audience'        => $places,
            'recommendations' => $places,
        ];
    }

    /* ============================ SAVE (manual) ============================ */

    /**
     * Save the manual values. An empty input clears that value (back to the
     * calculated one). Audience shares, when given, must add up to 100.
     *
     * @param string $byType admin | vendor
     */
    public function save(int $mediaId, array $in, string $byType, ?int $byId, string $byName): MediaInsightOverride
    {
        $new = $this->clean($in);
        $o = MediaInsightOverride::firstOrNew(['media_id' => $mediaId]);
        $old = $this->manual($o->exists ? $o : null);
        $calc = $this->calculated($mediaId);
        $insight = MediaInsight::where('media_id', $mediaId)->first();

        foreach (array_keys(self::FIELDS) as $f) {
            $calcSource = self::calculatedSource($f, $insight);
            // What the website showed before and shows now.
            $before = $old[$f] ?? $calc[$f];
            $after = $new[$f] ?? $calc[$f];
            if (self::text($f, $before) !== self::text($f, $after) || ($old[$f] === null) !== ($new[$f] === null)) {
                self::record($mediaId, $f, $before, $after, 'manual', $byType, $byId, $byName,
                    $new[$f] === null ? ' (back to calculated)' : '',
                    $old[$f] !== null ? 'manual' : $calcSource,
                    $new[$f] !== null ? 'manual' : $calcSource);
            }
        }

        $o->fill([
            'traffic_level'    => $new['traffic'],
            'visibility_score' => $new['visibility'],
            'premium_score'    => $new['premium'],
            'audience'         => $new['audience'],
            'recommendations'  => $new['recommendations'],
            'updated_by_type'  => $byType,
            'updated_by_id'    => $byId,
            'updated_by_name'  => mb_substr($byName, 0, 120),
        ])->save();

        return $o;
    }

    private function clean(array $in): array
    {
        $errors = [];
        $num = function (string $f) use ($in, &$errors) {
            $v = trim((string) ($in[$f] ?? ''));
            if ($v === '') {
                return null;
            }
            if (!is_numeric($v) || $v < 0 || $v > 10) {
                $errors[$f] = self::FIELDS[$f] . ' must be a number from 0 to 10.';

                return null;
            }

            return round((float) $v, 1);
        };

        $traffic = trim((string) ($in['traffic'] ?? ''));
        if ($traffic !== '' && !in_array($traffic, self::TRAFFIC_LEVELS, true)) {
            $errors['traffic'] = 'Choose a traffic level from the list.';
        }

        $audience = [];
        foreach (self::AUDIENCE_TYPES as $type) {
            $v = trim((string) ($in['audience'][$type] ?? ''));
            if ($v === '') {
                continue;
            }
            if (!ctype_digit($v) || (int) $v > 100) {
                $errors['audience'] = 'Audience shares must be whole numbers from 0 to 100.';
                continue;
            }
            if ((int) $v > 0) {
                $audience[$type] = (int) $v;
            }
        }
        if ($audience && array_sum($audience) !== 100 && !isset($errors['audience'])) {
            $errors['audience'] = 'Audience shares must add up to 100% (now ' . array_sum($audience) . '%).';
        }
        arsort($audience);

        $recs = [];
        foreach (array_keys(MediaScoringService::SECTOR_LABELS) as $sector) {
            $v = trim((string) ($in['recommendations'][$sector] ?? ''));
            if ($v === '') {
                continue;
            }
            if (!in_array($v, self::FITS, true)) {
                $errors['recommendations'] = 'Choose Strong, Moderate or Low fit.';
                continue;
            }
            $recs[$sector] = $v;
        }

        $clean = [
            'traffic'         => $traffic !== '' ? $traffic : null,
            'visibility'      => $num('visibility'),
            'premium'         => $num('premium'),
            'audience'        => $audience ?: null,
            'recommendations' => $recs ?: null,
        ];

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $clean;
    }

    /* ============================ HISTORY ============================ */

    /**
     * Keep previous → new for one value. Never throws: history must not stop
     * a refresh or a save.
     */
    public static function record(int $mediaId, string $field, mixed $old, mixed $new, string $kind, string $source,
                                  ?int $byId = null, ?string $byName = null, string $suffix = '',
                                  ?string $oldSource = null, ?string $newSource = null): void
    {
        try {
            if (!self::ready()) {
                return;
            }
            $oldText = self::text($field, $old);
            $newText = self::text($field, $new);
            if ($oldText === $newText && $suffix === '') {
                return;
            }

            $row = [
                'media_id'        => $mediaId,
                'field'           => $field,
                'old_value'       => $oldText,
                'new_value'       => $newText !== null ? $newText . $suffix : ($suffix !== '' ? trim($suffix, ' ()') : null),
                'kind'            => $kind,
                'source'          => $source,
                'changed_by_id'   => $byId,
                'changed_by_name' => $byName ? mb_substr($byName, 0, 120) : null,
                'created_at'      => now(),
            ];
            if (self::hasSources()) {
                $row += ['old_source' => $oldSource, 'new_source' => $newSource];
            }
            MediaInsightHistory::create($row);
        } catch (Throwable $e) {
            Log::warning("Insight history not saved for media {$mediaId}: " . $e->getMessage());
        }
    }

    /** Compare calculated values before and after a refresh, and keep what changed. */
    public static function recordCalculated(int $mediaId, ?MediaInsight $before, MediaInsight $after, string $source): void
    {
        if (!$before) {
            return; // first calculation: nothing to compare with
        }
        $pairs = [
            'visibility'      => [$before->visibility_score, $after->visibility_score],
            'premium'         => [$before->premium_score, $after->premium_score],
            'audience'        => [self::audienceMap($before->audience), self::audienceMap($after->audience)],
            'recommendations' => [self::recommendationMap($before->recommendations), self::recommendationMap($after->recommendations)],
        ];
        foreach ($pairs as $field => [$old, $new]) {
            self::record($mediaId, $field, $old, $new, 'auto', $source, null, null, '',
                self::calculatedSource($field, $before), self::calculatedSource($field, $after));
        }
    }

    /**
     * Where a calculated value comes from: traffic from TomTom Traffic, the
     * place-based values from the places provider (Geoapify / TomTom / Google
     * Maps), visibility from the media's own details.
     */
    public static function calculatedSource(string $field, ?MediaInsight $insight): string
    {
        return match ($field) {
            'traffic'    => 'tomtom_traffic',
            'visibility' => 'calculated',
            default      => in_array($insight?->places_provider, ['geoapify', 'tomtom', 'serpapi'], true)
                ? $insight->places_provider : 'calculated',
        };
    }

    /** False before the old_source / new_source migration has run. */
    private static function hasSources(): bool
    {
        static $has = null;

        return $has ??= Schema::hasColumn('media_insight_history', 'old_source');
    }

    /** Readable value for the history table. */
    public static function text(string $field, mixed $v): ?string
    {
        if ($v === null || $v === [] || $v === '') {
            return null;
        }

        return match ($field) {
            'visibility', 'premium' => rtrim(rtrim(number_format((float) $v, 1), '0'), '.') . ' / 10',
            'audience'        => implode(', ', array_map(fn ($t, $s) => $s !== null ? "{$t} {$s}%" : $t, array_keys($v), $v)),
            'recommendations' => implode(', ', array_map(fn ($s, $f) => "{$s}: {$f}", array_keys($v), $v)),
            default           => (string) $v,
        };
    }

    public static function audienceMap(?array $audience): ?array
    {
        $map = [];
        foreach ($audience['types'] ?? [] as $t) {
            $map[$t['type']] = $t['share'] ?? null;
        }

        return $map ?: null;
    }

    public static function recommendationMap(?array $recs): ?array
    {
        $map = [];
        foreach ($recs['items'] ?? [] as $r) {
            $map[$r['sector']] = $r['fit'];
        }

        return $map ?: null;
    }

    /** False before the migration has run. */
    public static function ready(): bool
    {
        static $ready = null;

        return $ready ??= Schema::hasTable('media_insight_overrides') && Schema::hasTable('media_insight_history');
    }
}
