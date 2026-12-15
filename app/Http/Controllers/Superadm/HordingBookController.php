<?php

namespace App\Http\Controllers\Superadm;

use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use App\Http\Services\Superadm\HordingBookService;
use Illuminate\Http\Request;
use Throwable;
use Illuminate\Support\Facades\DB;


class HordingBookController extends Controller
{
    public function __construct(private HordingBookService $homeService) {}

    public function index()
    {
        $filters = [];
        // $mediaList = $this->homeService->searchMedia($filters);

        $mediaData = $this->homeService->searchMedia($filters);

        $mediaList  = $mediaData['data'];         // paginator
        $totalCount = $mediaData['total_count']; // integer

        $sizes = $this->homeService->getUniqueSizes();
        $areaTypes = DB::table('areatype')
            ->where('is_active', 1)
            ->where('is_deleted', 0)
            ->get();
        $areaRange = DB::table('media_management')
            ->where('is_deleted', 0)
            ->where('is_active', 1)
            ->selectRaw('
        CAST(MIN(width * height) AS UNSIGNED) as min_area,
        CAST(MAX(width * height) AS UNSIGNED) as max_area
    ')
            ->first();

        $highways = DB::table('highway')->where('is_active', 1)->where('is_deleted', 0)->orderBy('highway_name')->get();
        $landmarks = DB::table('landmark')->where('is_active', 1)->where('is_deleted', 0)->orderBy('landmark_name')->get();

        return view('superadm.admin-booking.search', compact('mediaList', 'filters', 'totalCount', 'sizes', 'areaRange', 'areaTypes', 'highways', 'landmarks'));
    }

    public function search(Request $request)
    {
        if ($request->filled('clear')) {
            return redirect()->route('admin-booking.index');
        }
        $sizes = $this->homeService->getUniqueSizes();
        $filters = $request->only([
            'category_id',
            'state_id',
            'district_id',
            'city_id',
            'area_id',
            'radius_id',
            'from_date',
            'to_date',
            'areatype_id',
            'available_days',
            'size_id',
            'min_area',   // ADD THIS
            'max_area',   // ADD THIS
            'highway_id',     // Highway filter (single/multiple)
            'landmark_ids'    // Landmark filter (multiple)
        ]);

        $mediaData = $this->homeService->searchMedia($filters);
        $mediaList  = $mediaData['data'];         // paginator
        $totalCount = $mediaData['total_count']; // integer
        $areaTypes = DB::table('areatype')
            ->where('is_active', 1)
            ->where('is_deleted', 0)
            ->get();
        $areaRange = DB::table('media_management')
            ->where('is_deleted', 0)
            ->where('is_active', 1)
            ->selectRaw('
        CAST(MIN(width * height) AS UNSIGNED) as min_area,
        CAST(MAX(width * height) AS UNSIGNED) as max_area
    ')
            ->first();
        // AJAX: Search button OR lazy scroll
        if ($request->ajax()) {
            $isSearch = $request->boolean('_search');

            if ($isSearch) {
                // Full search — return JSON with HTML + pagination + meta
                return response()->json([
                    'html'         => view('superadm.admin-booking.admin-media-home-list', ['mediaList' => $mediaList])->render(),
                    'pagination'   => $mediaList->appends($request->except('_search'))->links()->toHtml(),
                    'total_count'  => $totalCount,
                    'last_page'    => $mediaList->lastPage(),
                    'current_page' => $mediaList->currentPage(),
                    'is_empty'     => $mediaList->isEmpty(),
                ]);
            }

            // Lazy scroll — return only the card HTML
            return view('superadm.admin-booking.admin-media-home-list', [
                'mediaList' => $mediaList
            ])->render();
        }

        $highways = DB::table('highway')->where('is_active', 1)->where('is_deleted', 0)->orderBy('highway_name')->get();
        $landmarks = DB::table('landmark')->where('is_active', 1)->where('is_deleted', 0)->orderBy('landmark_name')->get();

        return view('superadm.admin-booking.search', compact('mediaList', 'filters', 'totalCount', 'sizes', 'areaRange', 'areaTypes', 'highways', 'landmarks'));
    }
    public function getMediaDetailsAdmin($mediaId)
    {
        //  Decode ID ONCE
        $decodedId = base64_decode($mediaId, true);

        if ($decodedId === false || !is_numeric($decodedId)) {
            abort(404);
        }

        $media = $this->homeService->getMediaDetailsAdmin((int)$decodedId);

        if (!$media) {
            abort(404);
        }

        //  USE DECODED ID HERE
        $bookedRanges = DB::table('order_items')
            ->where('media_id', $decodedId)
            ->select('from_date', 'to_date')
            ->get();

        return view(
            'superadm.admin-booking.admin-media-details',
            compact('media', 'bookedRanges')
        );
    }


    public function bookMedia(Request $request, HordingBookService $service)
    {
        $request->validate([
            'signup_name'          => 'required|string|min:3|max:255',
            'signup_email'         => 'required|email|max:255',
            // Indian mobile: exactly 10 digits, starting with 6, 7, 8 or 9.
            'signup_mobile_number' => ['required', 'regex:/^[6-9][0-9]{9}$/'],

            'media_id'     => 'required',
            'from_date'    => 'required|date',
            'to_date'      => 'required|date|after_or_equal:from_date',

            'total_amount' => 'required|numeric|min:0',
            'gst_amount'   => 'required|numeric|min:0',
            'grand_total'  => 'required|numeric|min:0',
        ], [
            'signup_mobile_number.required' => 'Mobile number is required',
            'signup_mobile_number.regex'    => 'Enter a valid 10 digit mobile number starting with 6, 7, 8 or 9',
        ]);

        // A vendor's pending or rejected media cannot be booked.
        $bookable = DB::table('media_management')
            ->where('id', (int) base64_decode((string) $request->media_id))
            ->where('is_deleted', 0)
            ->where('is_active', 1)
            ->where(fn ($q) => $q->whereNull('approval_status')->orWhere('approval_status', 'approved'))
            ->exists();
        if (!$bookable) {
            return back()->withInput()->with('error', 'This media is not available for booking (it is inactive or not approved).');
        }

        try {
            $service->handleAdminBooking($request);

            return redirect()
                ->route('admin.booking.list-booking')
                ->with('success', 'Media booked successfully');
        } catch (\Throwable $e) {

            Log::error('Admin Booking Error', [
                'error' => $e->getMessage(),
                'data'  => $request->all()
            ]);

            return redirect()
                ->back()
                ->with('error', 'Something went wrong. Please try again.');
        }
    }

    public function bookingList()
    {
        $payments = $this->homeService->bookingList();
        return view('superadm.admin-booking.list-booking', compact('payments'));
    }

    public function bookingDetailsList($orderId)
    {
        $orderId = base64_decode($orderId);

        $order = $this->homeService->bookingDetailsList($orderId);
        return view('superadm.admin-booking.list-booking-details', compact('order'));
    }
}
