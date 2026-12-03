<?php

namespace App\Http\Controllers\Vendor;

use App\Exports\ShortlistExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Website\CampaignController;
use App\Models\MediaOperationPhoto;
use App\Support\MediaImageUrl;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Share Data to User (formerly Installation Photos): every media the vendor has added, with the installation
 * photos Brand Adda uploaded on the Operations board (newspaper / long / close
 * shot). The Category and Landmark dropdowns (Hospital, School, ...) narrow
 * the list, and the Share button downloads the list
 * (or only the ticked media) as the Excel quotation or the PPT deck.
 */
class InstallationPhotosController extends Controller
{
    private const PER_PAGE = 12;

    public function index(Request $request)
    {
        $vendorId = auth('vendor')->id();
        $filters  = $this->filters($request);

        $media = $this->query($vendorId, $filters)
            ->select(
                'm.id',
                'm.hoarding_code',
                'm.media_code',
                'm.media_title',
                'm.address',
                'm.width',
                'm.height',
                'a.area_name',
                'c.city_name',
                'cat.category_name'
            )
            ->orderByDesc('m.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $ids = $media->getCollection()->pluck('id')->all();

        $photos    = $this->installationPhotos($vendorId, $ids);
        $landmarks = $this->landmarksOf($ids);
        $covers    = $this->coverImages($ids);

        $media->getCollection()->transform(function ($row) use ($photos, $landmarks, $covers) {
            $row->code       = $row->hoarding_code ?: ($row->media_code ?: '#' . $row->id);
            $row->photos     = collect($photos[$row->id] ?? [])->map(fn ($p) => (object) [
                'url'   => Storage::disk('public')->url($p->file),
                'shot'  => MediaOperationPhoto::SHOTS[$p->shot_type] ?? ucfirst((string) $p->shot_type),
                'date'  => $p->photo_date,
            ])->all();
            $row->landmarks  = $landmarks[$row->id] ?? [];
            $row->cover_url  = MediaImageUrl::for($covers[$row->id] ?? null) ?: MediaImageUrl::placeholder();

            return $row;
        });

        return view('vendor.installation-photos.index', [
            'media'        => $media,
            'filters'      => $filters,
            'categories'   => $this->categoryOptions($vendorId),
            'landmarkTabs' => $this->landmarkTabs($vendorId, (int) $filters['category_id']),
            'withPhotos'   => $this->query($vendorId, ['photos' => 'with'] + $filters)->count(),
            'total'        => $this->query($vendorId, ['photos' => ''] + $filters)->count(),
        ]);
    }

    /** Share: the filtered list, or only the ticked media, as Excel or PPT. */
    public function export(Request $request, string $format)
    {
        $vendorId = auth('vendor')->id();
        $filters  = $this->filters($request);

        $request->validate(['ids' => 'nullable|array', 'ids.*' => 'integer']);

        $query = $this->query($vendorId, $filters);
        if ($ticked = array_filter(array_map('intval', (array) $request->input('ids', [])))) {
            $query->whereIn('m.id', $ticked); // still bounded by the vendor's own media
        }
        $mediaIds = $query->orderByDesc('m.id')->limit(500)->pluck('m.id')->map(fn ($id) => (int) $id)->all();

        if (empty($mediaIds)) {
            return back()->with('error', 'There are no media to share for this selection.');
        }

        $fileName = 'Installation_Photos_' . now()->format('d-m-Y');

        if ($format === 'excel') {
            return Excel::download(new ShortlistExport($mediaIds), $fileName . '.xlsx');
        }

        CampaignController::allowLongPptExport();

        $paths = collect($this->installationPhotos($vendorId, $mediaIds))
            ->map(fn ($list) => collect($list)->map(fn ($p) => Storage::disk('public')->path($p->file))->all())
            ->all();

        $file = app(CampaignController::class)->generateInstallationPptFile($mediaIds, $paths);

        return CampaignController::pptDownload($file, $fileName . '.pptx');
    }

    private function filters(Request $request): array
    {
        return [
            'category_id' => (int) $request->query('category_id', 0) ?: '',
            'landmark_id' => (int) $request->query('landmark_id', 0) ?: '',
            'q'           => trim((string) $request->query('q', '')),
            'photos'      => in_array($request->query('photos'), ['with', 'without'], true) ? $request->query('photos') : '',
        ];
    }

    /** The vendor's own live media, narrowed by the filters. */
    private function query(int $vendorId, array $filters): Builder
    {
        $hasPhotos = function ($q) use ($vendorId) {
            $q->select(DB::raw(1))
                ->from('media_operations as o')
                ->join('media_operation_photos as p', 'p.operation_id', '=', 'o.id')
                ->whereColumn('o.media_id', 'm.id')
                ->where('o.vendor_id', $vendorId)
                ->where('p.stage', 'installation');
        };

        return DB::table('media_management as m')
            ->leftJoin('areas as a', 'a.id', '=', 'm.area_id')
            ->leftJoin('cities as c', 'c.id', '=', 'm.city_id')
            ->leftJoin('category as cat', 'cat.id', '=', 'm.category_id')
            ->where('m.vendor_id', $vendorId)
            ->where('m.is_deleted', 0)
            ->when($filters['category_id'] ?? '', fn ($q, $categoryId) => $q->where('m.category_id', $categoryId))
            ->when($filters['landmark_id'] ?? '', fn ($q, $landmarkId) => $q->whereExists(fn ($s) => $s
                ->select(DB::raw(1))->from('media_landmark as ml')
                ->whereColumn('ml.media_id', 'm.id')->where('ml.landmark_id', $landmarkId)))
            ->when($filters['q'] ?? '', function ($q, $term) {
                $like = '%' . addcslashes($term, '%_\\') . '%';
                $q->where(fn ($w) => $w->where('m.hoarding_code', 'like', $like)
                    ->orWhere('m.media_code', 'like', $like)
                    ->orWhere('m.media_title', 'like', $like)
                    ->orWhere('m.address', 'like', $like)
                    ->orWhere('a.area_name', 'like', $like)
                    ->orWhere('c.city_name', 'like', $like));
            })
            ->when(($filters['photos'] ?? '') === 'with', fn ($q) => $q->whereExists($hasPhotos))
            ->when(($filters['photos'] ?? '') === 'without', fn ($q) => $q->whereNotExists($hasPhotos));
    }

    /**
     * Installation photos per media, from the latest booking that has them:
     * media_id => [photo, ...] ordered newspaper, long, close.
     */
    private function installationPhotos(int $vendorId, array $mediaIds): array
    {
        if (empty($mediaIds)) {
            return [];
        }

        $rows = DB::table('media_operation_photos as p')
            ->join('media_operations as o', 'o.id', '=', 'p.operation_id')
            ->where('o.vendor_id', $vendorId)
            ->whereIn('o.media_id', $mediaIds)
            ->where('p.stage', 'installation')
            ->orderByDesc('o.id')
            ->orderByDesc('p.id')
            ->get(['o.id as operation_id', 'o.media_id', 'p.shot_type', 'p.photo_date', 'p.file']);

        $shotOrder = array_flip(array_keys(MediaOperationPhoto::SHOTS));
        $out = [];

        foreach ($rows->groupBy('media_id') as $mediaId => $list) {
            $latestOp = $list->first()->operation_id;
            $out[$mediaId] = $list->where('operation_id', $latestOp)
                ->unique('shot_type')
                ->sortBy(fn ($p) => $shotOrder[$p->shot_type] ?? 99)
                ->values()
                ->all();
        }

        return $out;
    }

    /** media_id => [landmark name, ...] */
    private function landmarksOf(array $mediaIds): array
    {
        if (empty($mediaIds)) {
            return [];
        }

        return DB::table('media_landmark as ml')
            ->join('landmark as l', 'l.id', '=', 'ml.landmark_id')
            ->whereIn('ml.media_id', $mediaIds)
            ->where('l.is_deleted', 0)
            ->orderBy('l.landmark_name')
            ->get(['ml.media_id', 'l.landmark_name'])
            ->groupBy('media_id')
            ->map(fn ($g) => $g->pluck('landmark_name')->all())
            ->all();
    }

    /** media_id => first media picture, shown when there are no installation photos yet. */
    private function coverImages(array $mediaIds): array
    {
        if (empty($mediaIds)) {
            return [];
        }

        return DB::table('media_images')
            ->whereIn('media_id', $mediaIds)
            ->where('is_deleted', 0)
            ->orderBy('id')
            ->get(['media_id', 'images'])
            ->unique('media_id')
            ->pluck('images', 'media_id')
            ->all();
    }

    /** The categories of this vendor's media, with how many media each has. */
    private function categoryOptions(int $vendorId)
    {
        return DB::table('media_management as m')
            ->join('category as cat', 'cat.id', '=', 'm.category_id')
            ->where('m.vendor_id', $vendorId)
            ->where('m.is_deleted', 0)
            ->groupBy('cat.id', 'cat.category_name')
            ->orderBy('cat.category_name')
            ->get(['cat.id', 'cat.category_name', DB::raw('COUNT(m.id) as media_count')]);
    }

    /**
     * The landmarks used on this vendor's media (within the chosen category,
     * if any), with how many media each has.
     */
    private function landmarkTabs(int $vendorId, int $categoryId = 0)
    {
        return DB::table('media_landmark as ml')
            ->join('landmark as l', 'l.id', '=', 'ml.landmark_id')
            ->join('media_management as m', 'm.id', '=', 'ml.media_id')
            ->where('m.vendor_id', $vendorId)
            ->where('m.is_deleted', 0)
            ->where('l.is_deleted', 0)
            ->when($categoryId, fn ($q) => $q->where('m.category_id', $categoryId))
            ->groupBy('l.id', 'l.landmark_name')
            ->orderBy('l.landmark_name')
            ->get(['l.id', 'l.landmark_name', DB::raw('COUNT(DISTINCT m.id) as media_count')]);
    }
}
