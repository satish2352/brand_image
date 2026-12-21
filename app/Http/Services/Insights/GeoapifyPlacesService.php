<?php

namespace App\Http\Services\Insights;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Geoapify Places API — https://apidocs.geoapify.com/docs/places/
 *
 *   GET {base}/v2/places
 *     categories  comma-separated category keys (parents include children)
 *     filter      circle:{lon},{lat},{radiusMeters}   ← longitude first
 *     bias        proximity:{lon},{lat}   so the nearest places fill `limit`
 *     limit       1–500
 *     lang        response language
 *     apiKey      from GEOAPIFY_API_KEY
 *
 * Response: GeoJSON FeatureCollection; this reads features[].properties
 * name, categories, formatted, address_line1, address_line2, lat, lon,
 * place_id. A missing field is left out, never filled in.
 *
 * Billing (Geoapify docs): every 20 places returned costs 1 credit. A request
 * returning 0 places is recorded as 1 credit — an assumption, so the budget
 * errs on the side of over-counting. Failed requests are recorded as 0.
 *
 * Geoapify does not document its error status codes; any non-2xx is a
 * failure, 401/403 is reported as a key problem and 429 as a quota/rate limit.
 */
class GeoapifyPlacesService implements PlacesProvider
{
    /* Readable labels for the categories we request, most specific first. */
    private const LABELS = [
        'education.university'        => ['University', 'Education'],
        'education.college'           => ['College', 'Education'],
        'education.school'            => ['School', 'Education'],
        'commercial.shopping_mall'    => ['Shopping Mall', 'Commercial'],
        'commercial.marketplace'      => ['Marketplace', 'Commercial'],
        'building.commercial'         => ['Commercial Building', 'Commercial'],
        'healthcare.hospital'         => ['Hospital', 'Healthcare'],
        'healthcare.clinic_or_praxis' => ['Clinic', 'Healthcare'],
        'leisure.park'                => ['Park', 'Leisure'],
        'tourism.attraction'          => ['Tourist Attraction', 'Tourism'],
        'tourism.sights'              => ['Sight / Landmark', 'Tourism'],
        'office.government'           => ['Government Office', 'Office'],
        'office.it'                   => ['IT Office', 'Office'],
        'office.company'              => ['Company Office', 'Office'],
        'office.financial'            => ['Financial Office', 'Office'],
        'office.coworking'            => ['Coworking', 'Office'],
        'office'                      => ['Office', 'Office'],
    ];

    /* Asked for whole districts only (Nearby Landmark search), on top of the types
       above: the hoardings' own places, and so their scores, stay as they are. */
    private const DISTRICT_CATEGORIES = 'airport,public_transport.train,public_transport.bus,religion.place_of_worship,'
        . 'accommodation.hotel,service.vehicle.fuel,service.financial.bank,sport.stadium,entertainment.cinema,catering.restaurant';

    /* Their labels, most specific first. People search for the words in them. */
    private const DISTRICT_LABELS = [
        'airport'                                => ['Airport', 'Travel'],
        'public_transport.train'                 => ['Railway Station', 'Travel'],
        'public_transport.bus'                   => ['Bus Stand / Stop', 'Travel'],
        'religion.place_of_worship.hinduism'     => ['Temple / Mandir', 'Religion'],
        'religion.place_of_worship.jainism'      => ['Jain Temple / Mandir', 'Religion'],
        'religion.place_of_worship.buddhism'     => ['Buddhist Vihar', 'Religion'],
        'religion.place_of_worship.sikhism'      => ['Gurudwara', 'Religion'],
        'religion.place_of_worship.islam'        => ['Mosque / Dargah', 'Religion'],
        'religion.place_of_worship.christianity' => ['Church', 'Religion'],
        'religion.place_of_worship'              => ['Place of Worship', 'Religion'],
        'accommodation.hotel'                    => ['Hotel', 'Travel'],
        'service.vehicle.fuel'                   => ['Petrol Pump', 'Travel'],
        'service.financial.bank'                 => ['Bank', 'Office'],
        'sport.stadium'                          => ['Stadium / Ground', 'Leisure'],
        'entertainment.cinema'                   => ['Cinema / Theatre', 'Leisure'],
        'catering.restaurant'                    => ['Restaurant', 'Commercial'],
    ];

    public function name(): string
    {
        return 'geoapify';
    }

    public function isConfigured(): bool
    {
        return trim((string) config('services.geoapify.key')) !== '';
    }

    public function categories(): string
    {
        return (string) config('services.geoapify.categories');
    }

    public function signature(): string
    {
        return implode('|', [$this->categories(), $this->limit(), $this->radiusMeters()]);
    }

    public function coordPrecision(): int
    {
        return (int) config('services.geoapify.coord_precision', 3);
    }

    public function radiusMeters(): ?int
    {
        return max(1, (int) config('services.geoapify.radius', 1000));
    }

    public function cacheDays(): int
    {
        return max(1, (int) config('services.geoapify.cache_days', 90));
    }

    public function limit(): int
    {
        return max(1, min(500, (int) config('services.geoapify.limit', 60)));
    }

    public function budget(): array
    {
        return [
            'period'   => 'day',
            'limit'    => max(0, (int) config('services.geoapify.daily_credit_limit', 2500)),
            'max_cost' => (int) ceil($this->limit() / 20),
        ];
    }

    public function fetch(float $lat, float $lng): array
    {
        $res = $this->request('/v2/places', [
            'categories' => $this->categories(),
            'filter'     => sprintf('circle:%s,%s,%d', $lng, $lat, $this->radiusMeters()),
            'bias'       => sprintf('proximity:%s,%s', $lng, $lat),
            'limit'      => $this->limit(),
            'lang'       => config('services.geoapify.lang', 'en'),
        ], 'features');
        $features = $res['rows'];
        unset($res['rows']);

        return $res + [
            'places'      => $res['ok'] ? $this->mapFeatures($features) : [],
            'external_id' => null,
            'credits'     => $res['ok'] ? $this->credits($features) : 0,
        ];
    }

    /* ------------------------ A whole district ------------------------ */

    /** Geoapify gives at most this many places of one type for one area; more pages stay empty. */
    private const AREA_MAX = 500;

    /** How often an area that is full may be cut into four (4 times = 1/16 of the district's width). */
    private const SPLITS = 4;

    /** Most credits one district may cost (1 per 20 places). */
    public const DISTRICT_MAX_COST = 900;

    /** Types Geoapify files partly under their parent only (most clinics): the parent is asked too, keeping just these. */
    private const ALSO_IN_PARENT = ['healthcare.clinic_or_praxis' => 'healthcare'];

    public function districtCategories(): string
    {
        return (string) (config('services.geoapify.district_categories') ?: $this->categories() . ',' . self::DISTRICT_CATEGORIES);
    }

    /**
     * Every named place of districtCategories() inside a district's boundary.
     * `cut` is true when DISTRICT_MAX_COST ended it early.
     *
     * @return array{ok: bool, http_status: ?int, places: array, lat: ?float, lng: ?float, error: ?string, credits: int, duration_ms: int, quota_exceeded: bool, cut: bool}
     */
    public function district(string $district, string $state): array
    {
        $out = ['places' => [], 'lat' => null, 'lng' => null, 'credits' => 0, 'duration_ms' => 0, 'cut' => false];
        $ask = function (string $path, array $query, string $listKey) use (&$out): ?array {
            $res = $this->request($path, $query, $listKey, 45);   // a whole district takes Geoapify several seconds
            $rows = $res['rows'];
            unset($res['rows']);
            $out = array_merge($out, $res, [
                'credits'     => $out['credits'] + ($res['ok'] ? $this->credits($rows) : 0),
                'duration_ms' => $out['duration_ms'] + $res['duration_ms'],
            ]);

            return $res['ok'] ? $rows : null;
        };

        $known = [];
        foreach (self::districtNames($district) as $name) {
            $found = $ask('/v1/geocode/search', [
                'text' => "{$name} District, {$state}, India", 'filter' => 'countrycode:in', 'format' => 'json', 'limit' => 3,
            ], 'results');
            if ($found === null) {
                return $out;
            }
            foreach ($found as $r) {
                if (!empty($r['place_id']) && in_array($r['result_type'] ?? '', ['county', 'state_district'], true)
                    && strcasecmp((string) ($r['state'] ?? ''), $state) === 0) {
                    $known[$r['place_id']] ??= $r;
                }
            }
        }
        if (!$known) {
            return array_merge($out, ['ok' => false, 'error' => "Geoapify does not know a district called {$district} in {$state}."]);
        }

        // A renamed district is there twice, and the old entry has next to no places
        // ("Osmanabad" beside "Dharashiv District"): take the first that has them.
        $area = reset($known);
        $most = -1;
        foreach (count($known) > 1 ? $known : [] as $r) {
            $rows = $ask('/v2/places', ['categories' => 'education.school', 'filter' => 'place:' . $r['place_id'], 'limit' => 20], 'features');
            if ($rows === null) {
                return $out;
            }
            if (count($rows) > $most) {
                [$area, $most] = [$r, count($rows)];
            }
            if ($most >= 20) {
                break;
            }
        }
        $out['lat'] = (float) ($area['lat'] ?? 0);
        $out['lng'] = (float) ($area['lon'] ?? 0);

        // Offices last: only they can be missing if a very big district reaches the credit limit.
        [$offices, $landmarks] = collect(explode(',', $this->districtCategories()))->map(fn ($c) => trim($c))->filter()
            ->partition(fn ($c) => str_starts_with($c, 'office') || str_starts_with($c, 'building.'));

        $types = $landmarks->concat($offices)->flatMap(fn ($c) => isset(self::ALSO_IN_PARENT[$c])
            ? [[$c, null], [self::ALSO_IN_PARENT[$c], $c]] : [[$c, null]]);

        $features = [];
        foreach ($types as [$category, $only]) {
            // The district itself, then, while an area is full, its four quarters.
            $areas = [['place:' . $area['place_id'], $area['bbox'] ?? null, 0]];
            $inside = null;
            while ($areas) {
                if ($out['credits'] + self::AREA_MAX / 20 > self::DISTRICT_MAX_COST) {
                    $out['cut'] = true;
                    break 2;
                }
                [$filter, $box, $depth] = array_shift($areas);
                $rows = $ask('/v2/places', ['categories' => $category, 'filter' => $filter, 'limit' => self::AREA_MAX,
                    'lang' => config('services.geoapify.lang', 'en')], 'features');
                if ($rows === null) {
                    return $out;
                }
                $full = count($rows) >= self::AREA_MAX;
                if ($depth === 0) {
                    $inside = $full ? $this->districtOf($rows) : null;
                } else { // a square also covers the neighbours
                    $rows = array_filter($rows, fn ($r) => ($r['properties'][$inside[0]] ?? null) === $inside[1]);
                }
                foreach ($rows as $row) {
                    $p = $row['properties'] ?? [];
                    if ($only && !in_array($only, (array) ($p['categories'] ?? []), true)) {
                        continue;
                    }
                    $features[$p['place_id'] ?? ($p['name'] ?? '') . '|' . ($p['lat'] ?? '') . '|' . ($p['lon'] ?? '')] = $row;
                }
                if ($full && is_array($box) && $depth < self::SPLITS && $inside) {
                    [$w, $s, $e, $n] = [$box['lon1'], $box['lat1'], $box['lon2'], $box['lat2']];
                    [$x, $y] = [($w + $e) / 2, ($s + $n) / 2];
                    foreach ([[$w, $s, $x, $y], [$x, $s, $e, $y], [$w, $y, $x, $n], [$x, $y, $e, $n]] as [$a, $b, $c, $d]) {
                        $areas[] = [sprintf('rect:%.6F,%.6F,%.6F,%.6F', $a, $b, $c, $d), ['lon1' => $a, 'lat1' => $b, 'lon2' => $c, 'lat2' => $d], $depth + 1];
                    }
                }
            }
        }
        $out['places'] = $this->mapDistrict($features);
        if (!$out['places']) { // no district is empty: do not keep this answer for months
            return array_merge($out, ['ok' => false, 'error' => "Geoapify returned no landmarks for {$district}."]);
        }

        return $out;
    }

    /** Every name in a district's name: "Osmanabad (Dharashiv)", "Aurangabad / Chhatrapati Sambhajinagar". */
    public static function districtNames(string $district): array
    {
        return array_values(array_filter(array_map(fn ($n) => trim($n, ' )'), preg_split('#[/(]#', $district))));
    }

    /**
     * How the places of a district name it, e.g. ['state_district', 'Pune District'].
     *
     * @return array{0: string, 1: string}|null
     */
    private function districtOf(array $features): ?array
    {
        foreach (['state_district', 'county'] as $field) {
            $names = array_count_values(array_filter(array_map(fn ($f) => (string) ($f['properties'][$field] ?? ''), $features)));
            arsort($names);
            if ($names && reset($names) >= count($features) * 0.9) {
                return [$field, (string) array_key_first($names)];
            }
        }

        return null;
    }

    /** Only what the landmark search needs: name, type, town and position. */
    private function mapDistrict(array $features): array
    {
        $places = [];
        foreach ($features as $feature) {
            $p = $feature['properties'] ?? [];
            $name = trim((string) ($p['name'] ?? ''));
            if ($name === '' || !is_numeric($p['lat'] ?? null) || !is_numeric($p['lon'] ?? null)) {
                continue;
            }
            // Airports for passengers only, not army, private or gliding airfields.
            $kinds = (array) ($p['categories'] ?? []);
            if (array_intersect(['airport.military', 'airport.private', 'airport.gliding'], $kinds) && !in_array('airport.international', $kinds, true)) {
                continue;
            }
            $label = $this->label($kinds, self::DISTRICT_LABELS + self::LABELS)[0];
            if ($label === 'Place of Worship' && preg_match('/mandir|temple|मंदिर/iu', $name)) { // its religion is not filled in
                $label = 'Temple / Mandir';
            }
            $town = $p['city'] ?? $p['town'] ?? $p['village'] ?? preg_replace('/ Subdistrict$/', '', (string) ($p['county'] ?? ''));
            $places[] = [
                'title'    => $name,
                'category' => $label,
                'town'     => trim((string) $town),
                'lat'      => (float) $p['lat'],
                'lng'      => (float) $p['lon'],
            ];
        }

        return $places;
    }

    /** 1 credit per 20 places returned; an empty result costs 1. */
    private function credits(array $features): int
    {
        return max(1, (int) ceil(count($features) / 20));
    }

    /**
     * One GET request. `rows` holds the list under $listKey when it worked.
     *
     * @return array{ok: bool, http_status: ?int, rows: array, error: ?string, duration_ms: int, quota_exceeded: bool}
     */
    private function request(string $path, array $query, string $listKey, int $minTimeout = 0): array
    {
        $started = microtime(true);
        $result = ['ok' => false, 'http_status' => null, 'rows' => [], 'error' => null, 'duration_ms' => 0, 'quota_exceeded' => false];

        try {
            // Rate-limited per second across every page and run; network errors and 5xx retried (OutboundRateLimit).
            $response = \App\Support\OutboundRateLimit::send('geoapify', (int) config('services.geoapify.requests_per_second', 4),
                fn () => Http::timeout(max($minTimeout, (int) config('services.geoapify.timeout', 15)))
                    ->acceptJson()
                    ->get($this->url($path), $query + ['apiKey' => config('services.geoapify.key')]));

            $result['http_status'] = $response->status();
            $json = $response->json();

            if ($response->status() === 429) {
                $result['quota_exceeded'] = true;
                $result['error'] = 'Geoapify request limit or daily quota exceeded (HTTP 429).';
            } elseif (in_array($response->status(), [401, 403], true)) {
                $result['error'] = 'Geoapify rejected the API key (HTTP ' . $response->status() . ').';
            } elseif (!$response->successful()) {
                $detail = is_array($json) ? ($json['message'] ?? $json['error'] ?? null) : null;
                $result['error'] = 'Geoapify returned HTTP ' . $response->status() . ($detail ? ': ' . $detail : '.');
            } elseif (!is_array($json) || !isset($json[$listKey]) || !is_array($json[$listKey])) {
                $result['error'] = "Geoapify returned an unexpected response (no {$listKey} list).";
            } else {
                $result['ok'] = true;
                $result['rows'] = $json[$listKey];
            }
        } catch (ConnectionException $e) {
            $result['error'] = 'Could not reach Geoapify (timeout or network error).';
            Log::warning('Geoapify connection failed: ' . $this->scrub($e->getMessage()));
        } catch (Throwable $e) {
            $result['error'] = 'Unexpected error while calling Geoapify.';
            Log::error('Geoapify call failed: ' . $this->scrub($e->getMessage()));
        }

        $result['error']       = $result['error'] !== null ? $this->scrub($result['error']) : null;
        $result['duration_ms'] = (int) round((microtime(true) - $started) * 1000);

        return $result;
    }
    /** Keep only fields that are present; drop exact duplicates by place_id. */
    public function mapFeatures(array $features): array
    {
        $places = [];
        $seen = [];

        foreach ($features as $feature) {
            $p = is_array($feature) ? ($feature['properties'] ?? null) : null;
            if (!is_array($p)) {
                continue;
            }

            $lat = $p['lat'] ?? data_get($feature, 'geometry.coordinates.1');
            $lng = $p['lon'] ?? data_get($feature, 'geometry.coordinates.0');
            $cats = isset($p['categories']) && is_array($p['categories']) ? array_values($p['categories']) : [];
            [$label, $group] = $this->label($cats);

            $name = isset($p['name']) && trim((string) $p['name']) !== '' ? trim((string) $p['name']) : null;

            $place = array_filter([
                'title'      => $name,
                'place_id'   => isset($p['place_id']) ? (string) $p['place_id'] : null,
                'category'   => $label,
                'group'      => $group,
                'categories' => $cats ?: null,
                'address'    => $p['formatted'] ?? (isset($p['address_line2']) ? $p['address_line2'] : null),
                'lat'        => is_numeric($lat) ? (float) $lat : null,
                'lng'        => is_numeric($lng) ? (float) $lng : null,
            ], fn($v) => $v !== null);

            $key = $place['place_id'] ?? (($name ?? '') . '|' . ($place['lat'] ?? '') . '|' . ($place['lng'] ?? ''));
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $places[] = $place;
        }

        return $places;
    }

    /** Most specific label we know for a place's category keys. */
    private function label(array $categories, array $labels = self::LABELS): array
    {
        foreach ($labels as $key => $label) {
            foreach ($categories as $c) {
                if ($c === $key || str_starts_with($c, $key . '.')) {
                    return $label;
                }
            }
        }

        $first = $categories[0] ?? null;

        return $first
            ? [ucwords(str_replace('_', ' ', substr(strrchr('.' . $first, '.'), 1))), ucfirst(strtok($first, '.'))]
            : [null, null];
    }

    public function remoteQuotaExhausted(): bool
    {
        // Geoapify has no free usage endpoint; our daily budget and 429
        // handling are the controls.
        return false;
    }

    public function accountUsage(): ?array
    {
        return null;
    }

    public function attribution(): ?array
    {
        // Required on the free plan near map/places information.
        return ['text' => 'Powered by Geoapify', 'url' => 'https://www.geoapify.com/'];
    }

    private function url(string $path): string
    {
        return rtrim((string) config('services.geoapify.base_url', 'https://api.geoapify.com'), '/') . $path;
    }

    public function scrub(string $text): string
    {
        $key = (string) config('services.geoapify.key');

        $text = $key !== '' ? str_replace($key, '[redacted]', $text) : $text;

        return preg_replace('/apiKey=[^&\s"]+/i', 'apiKey=[redacted]', $text);
    }
}
