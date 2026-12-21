<?php

namespace App\Http\Services\Insights;

use App\Http\Repository\Website\HomeRepository;
use Illuminate\Support\Facades\DB;

/**
 * The landmark part of a media search, for /search, the vendor websites and
 * shared shortlists. The "nearby_place" filter is either one landmark
 * ("20.0063,73.7381") or every landmark matching a text ("all:school").
 *
 *  - mediaIdsNear() limits the search to hoardings near any of them;
 *  - panel() lists the landmarks with the hoardings found near each.
 *
 * Saved places and our own coordinates only: never a call to Geoapify / TomTom.
 */
class LandmarkResults
{
    public const ALL = 'all:';

    /** Most landmarks listed on the page, and hoardings listed under one of them. */
    private const MAX_ROWS = 500;
    private const MAX_MEDIA = 25;

    public function __construct(private MediaInsightsService $insights) {}

    /** The text of an "all:school" filter, or null for anything else. */
    public static function term(mixed $place): ?string
    {
        return is_string($place) && preg_match('/^all:([\p{L}\p{M}\p{N} .,\'’&()\/-]{1,100})$/u', trim($place), $m) ? trim($m[1]) : null;
    }

    public static function meters(array $filters): int
    {
        $m = (int) ($filters['nearby_distance'] ?? 0);

        return in_array($m, HomeRepository::NEARBY_DISTANCES, true) ? $m : 1000;
    }

    /**
     * Where to look for landmarks: the chosen town, else district, else state;
     * for a vendor, only where that vendor has media.
     *
     * @return array{0: int[], 1: int[]}|null  town ids and district ids; two empty lists = everywhere, null = nowhere
     */
    public function scope(array $filters): ?array
    {
        $id = fn (string $key) => is_scalar($filters[$key] ?? null) ? (int) $filters[$key] : 0;
        [$vendor, $city, $district, $state] = [$id('vendor_id'), $id('city_id'), $id('district_id'), $id('state_id')];

        if (!$vendor && $city) {
            return [[$city], []];
        }
        if (!$vendor && !$district && !$state) {
            return [[], []];
        }

        $places = DB::table('media_management')->where('is_deleted', 0)->where('is_active', 1)
            ->when($vendor, fn ($q) => $q->where('vendor_id', $vendor)->where('approval_status', 'approved'))
            ->when($city, fn ($q) => $q->where('city_id', $city), fn ($q) => $q->when($district, fn ($q) => $q->where('district_id', $district),
                fn ($q) => $q->when($state, fn ($q) => $q->where('state_id', $state))))
            ->distinct()->get(['city_id', 'district_id']);
        $ids = fn (string $column) => $places->pluck($column)->filter()->unique()->map(fn ($v) => (int) $v)->values()->all();

        $cities = $ids('city_id');
        $districts = match (true) {
            $city > 0     => [],
            $vendor > 0   => $ids('district_id'),
            $district > 0 => [$district],
            default       => DB::table('districts')->where('state_id', $state)->pluck('id')->map(fn ($v) => (int) $v)->all(),
        };

        return $cities || $districts ? [$cities, $districts] : null;
    }

    /**
     * Hoardings near any landmark of an "all:…" filter; null when the filter is something else.
     *
     * @return int[]|null
     */
    public function mediaIdsNear(array $filters): ?array
    {
        if (self::term($filters['nearby_place'] ?? null) === null) {
            return null;
        }
        $meters = self::meters($filters);
        $landmarks = $this->grid($this->landmarks($filters), $meters);
        if (!$landmarks) {
            return [];
        }

        $media = DB::table('media_management')->where('is_deleted', 0)->where('is_active', 1)
            ->whereNotNull('latitude')->whereNotNull('longitude');
        foreach (['vendor_id', 'state_id', 'district_id'] as $column) {
            $media->when((int) ($filters[$column] ?? 0), fn ($q, $v) => $q->where($column, $v));
        }

        return $media->get(['id', 'latitude', 'longitude'])
            ->filter(fn ($m) => $this->around($landmarks, (float) $m->latitude, (float) $m->longitude, $meters, true))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * The landmarks of the search, each with the found hoardings near it: those
     * with hoardings first, then A–Z. Null without a landmark filter.
     *
     * @param  iterable<object>  $media  every hoarding of the result (id, latitude, longitude, media_title …)
     */
    public function panel(array $filters, iterable $media): ?array
    {
        $landmarks = $this->landmarks($filters);
        if ($landmarks === null) {
            return null;
        }
        $meters = self::meters($filters);
        $points = [];
        foreach ($media as $m) {
            if ((float) $m->latitude && (float) $m->longitude) {
                $points[] = ['lat' => (float) $m->latitude, 'lng' => (float) $m->longitude, 'media' => $m];
            }
        }
        $grid = $this->grid($points, $meters);
        // Hundreds of landmarks: only the nearest 10 hoardings of each, to keep the page light.
        $listed = max(10, min(self::MAX_MEDIA, intdiv(3000, max(1, count($landmarks)))));

        $with = $without = [];
        foreach ($landmarks as $l) {
            $near = $this->around($grid, $l['lat'], $l['lng'], $meters);
            usort($near, fn ($a, $b) => $a[1] <=> $b[1]);
            $l['count'] = count($near);
            $l['media'] = array_map(fn ($n) => [
                'id'    => (int) $n[0]['media']->id,
                'title' => trim((string) ($n[0]['media']->media_title ?: ($n[0]['media']->category_name ?? ''))),
                'code'  => (string) ($n[0]['media']->hoarding_code ?? ''),
                'price' => (float) ($n[0]['media']->price ?? 0),
                'm'     => (int) round($n[1]),
            ], array_slice($near, 0, $listed));
            $near ? $with[] = $l : $without[] = $l;
        }

        return [
            'term'     => self::term($filters['nearby_place']),
            'total'    => count($landmarks),
            'near'     => count($with),
            'distance' => self::distance($meters),
            'meters'   => $meters,
            'places'   => array_slice([...$with, ...$without], 0, self::MAX_ROWS),
        ];
    }

    /** "450 m", "1 km", "2.3 km" */
    public static function distance(int $meters): string
    {
        return $meters < 1000 ? $meters . ' m' : rtrim(rtrim(number_format($meters / 1000, 1), '0'), '.') . ' km';
    }

    /** The landmark(s) the filter asks for; null when there is none. */
    private function landmarks(array $filters): ?array
    {
        $place = trim(is_string($filters['nearby_place'] ?? null) ? $filters['nearby_place'] : '');

        if (preg_match('/^(-?\d{1,3}(?:\.\d+)?),(-?\d{1,3}(?:\.\d+)?)$/', $place, $m)) {
            $name = trim((string) ($filters['nearby_place_name'] ?? '')) ?: 'Selected landmark';

            return [['name' => mb_substr($name, 0, 120), 'detail' => '', 'lat' => (float) $m[1], 'lng' => (float) $m[2]]];
        }
        $term = self::term($place);
        if ($term === null) {
            return null;
        }
        $scope = $this->scope($filters);

        return $scope === null ? [] : $this->insights->matchingPlaces($scope[0], $term, $scope[1]);
    }

    /* ---------------- distances: squares a bit wider than the distance, so only neighbours are compared ---------------- */

    private function square(float $lat, float $lng, int $meters): array
    {
        $size = $meters / 110000;

        return [(int) floor($lat / $size), (int) floor($lng / ($size * 2))];
    }

    private function grid(?array $points, int $meters): array
    {
        $grid = [];
        foreach ($points ?? [] as $p) {
            [$y, $x] = $this->square($p['lat'], $p['lng'], $meters);
            $grid["{$y}:{$x}"][] = $p;
        }

        return $grid;
    }

    /** Points within $meters as [point, metres]; with $any, stops at the first. */
    private function around(array $grid, float $lat, float $lng, int $meters, bool $any = false): array
    {
        [$y, $x] = $this->square($lat, $lng, $meters);
        $found = [];
        for ($dy = -1; $dy <= 1; $dy++) {
            for ($dx = -1; $dx <= 1; $dx++) {
                foreach ($grid[($y + $dy) . ':' . ($x + $dx)] ?? [] as $p) {
                    $m = 6371000 * acos(min(1, cos(deg2rad($lat)) * cos(deg2rad($p['lat'])) * cos(deg2rad($p['lng'] - $lng)) + sin(deg2rad($lat)) * sin(deg2rad($p['lat']))));
                    if ($m <= $meters) {
                        $found[] = [$p, $m];
                        if ($any) {
                            return $found;
                        }
                    }
                }
            }
        }

        return $found;
    }
}
