<?php

namespace App\Http\Repository\Superadm;

use App\Models\MediaManagement;
use Illuminate\Support\Facades\DB;

class MediaManagementRepository
{

    public function getAll($filters = [])
    {
        // Rows per page from the list's "Show" dropdown; anything else falls back to the default.
        $perPage = in_array((int) ($filters['per_page'] ?? 0), [10, 20, 50, 100], true)
            ? (int) $filters['per_page']
            : config('fileConstants.PAGINATION', 1);

        $query = DB::table('media_management as m')
            ->leftJoin('states as s', 's.id', '=', 'm.state_id')
            ->leftJoin('districts as d', 'd.id', '=', 'm.district_id')
            ->leftJoin('cities as cty', 'cty.id', '=', 'm.city_id')
            ->leftJoin('areas as a', 'a.id', '=', 'm.area_id')
            ->leftJoin('category as c', 'c.id', '=', 'm.category_id')
            ->leftJoin('vendors as v', 'v.id', '=', 'm.vendor_id')
            ->select([
                'm.id',
                'm.media_code',
                'm.hoarding_code',
                'm.media_title',
                'm.price',
                'm.is_active',
                'm.is_available',
                'v.vendor_name',
                'c.category_name',
                's.state_name',
                'd.district_name',
                'cty.city_name',
                'a.area_name'
            ])
            ->where('m.is_deleted', 0);

        $this->applyFilters($query, $filters);

        return $query->orderBy('m.id', 'desc')->paginate($perPage);
    }

    /**
     * Every id the Media List would show for these filters, across all pages —
     * what "Select all" on that list acts on.
     */
    public function getFilteredIds($filters = [])
    {
        $query = DB::table('media_management as m')->where('m.is_deleted', 0);

        $this->applyFilters($query, $filters);

        return $query->pluck('m.id')->all();
    }

    private function applyFilters($query, $filters)
    {
        // Approved media only: a vendor's pending or rejected submission is handled in
        // Vendor Approvals, not here. (Brand Adda's own media has no approval status.)
        $query->where(fn ($q) => $q->whereNull('m.approval_status')->orWhere('m.approval_status', 'approved'));

        // 🔍 FILTERS
        if (!empty($filters['vendor_id'])) {
            $query->where('m.vendor_id', $filters['vendor_id']);
        }
        if (!empty($filters['category_id'])) {
            $query->where('m.category_id', $filters['category_id']);
        }
        if (!empty($filters['district_id'])) {
            $query->where('m.district_id', $filters['district_id']);
        }

        // if (!empty($filters['city_id'])) {
        //     $query->where('m.city_id', $filters['city_id']);
        // }
        if (!empty($filters['city_id'])) {
            $query->where('m.city_id', (int)$filters['city_id']);
        }
        if (!empty($filters['month'])) {
            $query->whereMonth('m.created_at', $filters['month']);
        }
        if (!empty($filters['year'])) {
            $query->whereYear('m.created_at', $filters['year']);
        }

        if (!empty($filters['from_date']) && !empty($filters['to_date'])) {
            $query->whereBetween(DB::raw('DATE(m.created_at)'), [
                $filters['from_date'],
                $filters['to_date']
            ]);
        }

        // 🔍 SEARCH BY HOARDING CODE (admin can paste a code, e.g. HD000007)
        if (!empty($filters['hoarding_code'])) {
            $query->where('m.hoarding_code', 'like', '%' . trim($filters['hoarding_code']) . '%');
        }
    }

    public function store(array $data)
    {
        return MediaManagement::create($data);
    }
    public function update($id, array $data)
    {
        return MediaManagement::where('id', $id)->update($data);
    }
    public function find($id)
    {
        return MediaManagement::findOrFail($id);
    }
    public function toggleStatus($id)
    {
        $media = $this->find($id);
        $media->update(['is_active' => !$media->is_active]);
    }
    /**
     * Flags a set of hoardings as bookable (1) or Not Available (0).
     */
    public function setAvailability(array $ids, int $isAvailable)
    {
        return MediaManagement::whereIn('id', $ids)
            ->where('is_deleted', 0)
            ->update(['is_available' => $isAvailable]);
    }
    public function softDelete($id)
    {
        return MediaManagement::where('id', $id)->update([
            'is_deleted' => 1,
            'is_active'  => 0
        ]);
    }
    public function getDetailsById($id)
    {
        return DB::table('media_management as mm')
            ->leftJoin('states as st', 'st.id', '=', 'mm.state_id')
            ->leftJoin('districts as dt', 'dt.id', '=', 'mm.district_id')
            ->leftJoin('cities as ct', 'ct.id', '=', 'mm.city_id')
            ->leftJoin('areas as ar', 'ar.id', '=', 'mm.area_id')
            ->leftJoin('category as cat', 'cat.id', '=', 'mm.category_id')
            ->leftJoin('vendors as vd', 'vd.id', '=', 'mm.vendor_id')
            ->leftJoin('illuminations as il', 'il.id', '=', 'mm.illumination_id')
            ->leftJoin('areatype as art', 'art.id', '=', 'mm.areatype_id')
            ->leftJoin('radius_master as rm', 'rm.id', '=', 'mm.radius_id')
            ->leftJoin('highway as hw', 'hw.id', '=', 'mm.highway_id')
            ->leftJoin('media_images as mi', function ($join) {
                $join->on('mi.media_id', '=', 'mm.id')
                    ->where('mi.is_deleted', 0);
            })
            ->where('mm.id', $id)
            ->where('mm.is_deleted', 0)
            ->select(
                'mm.*',
                // 'mm.area_type',
                'art.areatype_name',
                'cat.category_name',
                'st.state_name',
                'dt.district_name',
                'ct.city_name',
                'ar.area_name',
                'vd.vendor_name',
                'il.illumination_name',
                'rm.radius',
                'hw.highway_name',
                'mi.id as image_id',
                'mi.images as image_name'
            )
            ->get();
    }
}
