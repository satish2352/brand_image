<?php

namespace App\Http\Controllers;

use App\Http\Services\Insights\InsightOverrideService;
use App\Http\Services\Vendor\VendorInventoryService;
use App\Models\MediaManagement;
use App\Support\VendorAudit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * "AI Insights" modal on the media lists (Super Admin and vendor panel):
 * shows the calculated Location Insights values, lets the user set manual
 * ones (shown on the website instead) and lists the value history.
 *
 * Super Admin: any media, by base64 id. Vendor: own media only, by id.
 */
class InsightValuesController extends Controller
{
    public function __construct(private InsightOverrideService $values) {}

    /* ---------------- Super Admin ---------------- */

    public function adminShow(string $encodedId): JsonResponse
    {
        $media = $this->adminMedia($encodedId);

        return $this->snapshot($media);
    }

    public function adminSave(Request $request, string $encodedId): JsonResponse
    {
        $media = $this->adminMedia($encodedId);
        $adminId = session('user_id') ?? session('id');

        return $this->store($request, $media, 'admin', $adminId ? (int) $adminId : null, (string) (session('name') ?: 'Super Admin'));
    }

    /* ---------------- Vendor panel ---------------- */

    public function vendorShow(int $id, VendorInventoryService $inventory): JsonResponse
    {
        return $this->snapshot($inventory->findOwned(auth('vendor')->id(), $id));
    }

    public function vendorSave(Request $request, int $id, VendorInventoryService $inventory): JsonResponse
    {
        $vendor = auth('vendor')->user();
        $media = $inventory->findOwned($vendor->id, $id);
        $response = $this->store($request, $media, 'vendor', $vendor->id, $vendor->display_name);

        if ($response->getData(true)['ok'] ?? false) {
            VendorAudit::notifyAdmin('insights_updated', 'Location Insights changed by ' . $vendor->display_name,
                ($media->hoarding_code ?: $media->media_code) . ' · ' . $media->media_title,
                route('media.list', ['hoarding_code' => $media->hoarding_code]), $vendor->id, $media->id);
        }

        return $response;
    }

    /* ---------------- shared ---------------- */

    private function snapshot(MediaManagement $media): JsonResponse
    {
        try {
            return response()->json(['ok' => true, 'media' => [
                'code'  => $media->hoarding_code ?: $media->media_code,
                'title' => $media->media_title,
            ]] + $this->values->snapshot($media->id));
        } catch (Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'message' => 'Location Insights are not available right now.'], 503);
        }
    }

    private function store(Request $request, MediaManagement $media, string $type, ?int $byId, string $byName): JsonResponse
    {
        if (!InsightOverrideService::ready()) {
            return response()->json(['ok' => false, 'message' => 'Run the database migration first (php artisan migrate).'], 503);
        }

        try {
            $this->values->save($media->id, $request->only(['traffic', 'visibility', 'premium', 'audience', 'recommendations']), $type, $byId, $byName);
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['ok' => false, 'message' => 'Could not save. Please try again.'], 500);
        }

        return response()->json(['ok' => true, 'message' => 'Saved. The website now shows these values.']
            + $this->values->snapshot($media->id));
    }

    private function adminMedia(string $encodedId): MediaManagement
    {
        $id = (int) base64_decode($encodedId, true);

        return MediaManagement::where('id', $id)->where('is_deleted', 0)->firstOrFail();
    }
}
