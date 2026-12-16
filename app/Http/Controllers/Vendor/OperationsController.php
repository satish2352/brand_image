<?php

namespace App\Http\Controllers\Vendor;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Website\CampaignController;
use App\Http\Services\Vendor\VendorOperationsService;
use App\Models\MediaOperationPhoto;
use App\Support\VendorAudit;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Operations Module (PRD 2.8) — vendor side. The vendor works the same board as
 * Brand Adda (Super Admin, Superadm\OperationsController) for their own bookings:
 * upload the installation / monitoring / end-date photos, share them with the
 * user (WhatsApp / email), mark the media removed and export the photos as PPT.
 * Brand Adda is notified of every upload and removal.
 */
class OperationsController extends Controller
{
    public function __construct(private VendorOperationsService $ops)
    {
    }

    public function index(Request $request)
    {
        $vendor = auth('vendor')->user();
        $stage  = in_array($request->stage, VendorOperationsService::STAGE_ORDER, true) ? $request->stage : null;

        $operations = $this->ops->operations($vendor->id);
        $counts = array_fill_keys(VendorOperationsService::STAGE_ORDER, 0);
        $counts['pending'] = $this->ops->pendingMediaQuery($vendor->id)->count();
        foreach ($operations as $op) {
            $counts[$op->effective_stage]++;
        }

        // Default tab: the first stage with work in it, after Pending Media.
        if (!$stage) {
            $stage = collect(['installation', 'monitoring', 'end_date'])->first(fn ($s) => $counts[$s] > 0) ?? 'installation';
        }

        if ($term = trim((string) $request->q)) {
            $operations = $operations->filter(fn ($op) => stripos(implode(' ', [
                $op->order_no, $op->hoarding_code, $op->media_code, $op->media_title, $op->area_name,
                $op->user_name, $op->user_mobile, $op->user_email, $op->vendor_name ?? '',
            ]), $term) !== false);
        }

        $all = $stage === 'pending' ? collect() : $operations->where('effective_stage', $stage)->values();

        // The list pages 10 at a time; a linked booking (?op=) opens even if it is on another page.
        $perPage = 10;
        $pageNo = max(1, (int) $request->query('page', 1));
        $list = new \Illuminate\Pagination\LengthAwarePaginator(
            $all->forPage($pageNo, $perPage)->values(), $all->count(), $perPage, $pageNo,
            ['path' => $request->url(), 'query' => $request->except('op')]
        );

        $selected = null;
        $photos = [];
        if ($stage !== 'pending') {
            // Only a booking that was clicked (?op=); without one the stage shows its bookings as a table.
            $selected = $request->op ? $all->firstWhere('id', (int) $request->op) : null;
            if ($selected) {
                $photos = $this->ops->photosByStage($this->ops->findOwned($vendor->id, $selected->id));
            }
        }

        return view('vendor.operations.index', [
            'stage'        => $stage,
            'stageLabels'  => VendorOperationsService::STAGE_LABELS,
            'counts'       => $counts,
            'list'         => $list,
            'pendingMedia' => $stage === 'pending' ? $this->ops->pendingMediaPage($vendor->id, $request->q) : collect(), // server-side pages
            'selected'     => $selected,
            'photos'       => $photos,
            'shots'        => MediaOperationPhoto::SHOTS,
            'monitorDate'  => $request->date ?: now()->toDateString(),
        ]);
    }

    /** The vendor uploads an installation / monitoring / end-date photo for their own booking. */
    public function uploadPhoto(Request $request, int $operationId)
    {
        $vendor = auth('vendor')->user();
        $op     = $this->ops->findOwned($vendor->id, $operationId);

        $data = $request->validate([
            'stage'      => 'required|in:installation,monitoring,end_date',
            'shot_type'  => 'required|in:' . implode(',', array_keys(MediaOperationPhoto::SHOTS)),
            'photo_date' => 'required_if:stage,monitoring|nullable|date',
            'photo'      => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
        ], [
            'photo.required'         => 'Choose a photo to upload.',
            'photo.max'              => 'Each photo must be under 5 MB.',
            'photo_date.required_if' => 'Pick the date the user requested monitoring photos for.',
        ]);

        if ($op->stage === 'completed') {
            return back()->with('error', 'This booking is completed; photos can no longer be changed.');
        }

        $this->ops->uploadPhoto($vendor, $op, $data['stage'], $data['shot_type'], $data['photo_date'] ?? null, $request->file('photo'));

        $media  = $op->media;
        $detail = $this->ops->detail($vendor->id, $op->id);
        $shot   = MediaOperationPhoto::SHOTS[$data['shot_type']];
        $logDetails = ['Booking number' => $detail->order_no, 'Shot' => $shot];
        if ($data['stage'] === 'monitoring') {
            $logDetails['Requested date'] = Carbon::parse($data['photo_date'])->format('d M Y');
        }

        VendorAudit::vendorDid($vendor, VendorOperationsService::STAGE_LABELS[$data['stage']] . ' Photo Uploaded', $logDetails, $media, $op->order_id);
        VendorAudit::notifyAdmin($data['stage'] . '_photos',
            VendorOperationsService::STAGE_LABELS[$data['stage']] . ' photo uploaded by ' . $vendor->vendor_name,
            $detail->order_no . ' · ' . $media->display_code . ' · ' . $shot,
            route('admin.vendor.operations', ['vendor_id' => $vendor->id, 'stage' => $data['stage'], 'op' => $op->id]), $vendor->id, $media->id, $op->order_id);

        return redirect()->route('vendor.operations', array_filter([
            'stage' => $returnStage = $request->input('return_stage', $data['stage']),
            'op'    => $op->id,
            'date'  => $data['photo_date'] ?? null,
            'tab'   => $data['stage'] !== $returnStage ? $data['stage'] : null,
        ]))->withFragment('ops-photos')
            ->with('ops_focus', true)
            ->with('success', $shot . ' uploaded.');
    }

    /** The vendor records that the flex was removed (End Date Pics stage only, as in Super Admin). */
    public function complete(Request $request, int $operationId)
    {
        $vendor = auth('vendor')->user();
        $op     = $this->ops->findOwned($vendor->id, $operationId);

        $data = $request->validate([
            'confirm'      => 'accepted',
            'removal_note' => 'nullable|string|max:500',
        ], ['confirm.accepted' => 'Tick the box to confirm the flex / advertisement has been removed.']);

        $stageBefore = $this->ops->detail($vendor->id, $op->id)?->effective_stage ?? $op->stage;
        if ($stageBefore !== 'end_date') {
            throw ValidationException::withMessages([
                'complete' => $stageBefore === 'completed' ? 'This booking is already completed.' : 'A booking can be marked completed from the End Date Pics stage.',
            ]);
        }

        $this->ops->complete($vendor, $op, $data['removal_note'] ?? null);

        $detail = $this->ops->detail($vendor->id, $op->id);
        $media  = $op->media;
        VendorAudit::vendorDid($vendor, 'Media Removal Completed', [
            'Booking number'  => $detail->order_no,
            'Completion date' => now()->format('d M Y, h:i A'),
        ] + (($data['removal_note'] ?? null) ? ['Note' => $data['removal_note']] : []), $media, $op->order_id);
        VendorAudit::notifyAdmin('media_removed', 'Media removal completed by ' . $vendor->vendor_name . ' – ' . $media->display_code,
            $detail->order_no, route('admin.vendor.operations', ['vendor_id' => $vendor->id, 'stage' => 'completed', 'op' => $op->id]),
            $vendor->id, $media->id, $op->order_id);

        return redirect()->route('vendor.operations', ['stage' => 'completed', 'op' => $op->id])
            ->with('success', 'Marked as completed. The media is free again after its booking dates.');
    }

    /** Download this booking's operation photos as a PPT deck. */
    public function exportPpt(int $operationId)
    {
        $vendor = auth('vendor')->user();
        $deck   = $this->ops->buildPpt($this->ops->findOwned($vendor->id, $operationId), $vendor); // the vendor's own logo

        if (!$deck) {
            return back()->with('error', 'No photos have been uploaded for this booking yet.');
        }

        return CampaignController::pptDownload($deck[0], $deck[1]);
    }

    /** Export PPT for this vendor's stage list (as searched), or only the ticked bookings, with the vendor's logo. */
    public function exportListPpt(Request $request)
    {
        $vendor = auth('vendor')->user();
        $stage  = in_array($request->stage, ['installation', 'monitoring', 'end_date', 'completed'], true) ? $request->stage : 'completed';
        $ids    = array_filter(array_map('intval', (array) $request->input('ids', [])));

        $rows = $this->ops->search($this->ops->operations($vendor->id), $request->q) // only this vendor's bookings
            ->where('effective_stage', $stage)
            ->when($ids, fn ($c) => $c->whereIn('id', $ids));

        $deck = $this->ops->buildListPpt($rows, VendorOperationsService::STAGE_LABELS[$stage]);

        if (!$deck) {
            return back()->with('error', 'None of these bookings has photos to export yet.');
        }

        return CampaignController::pptDownload($deck[0], $deck[1]);
    }

    /** Share a complete set of 3 photos with the user (or anyone else), by WhatsApp or email. */
    public function share(Request $request, int $operationId)
    {
        $vendor = auth('vendor')->user();
        $op     = $this->ops->findOwned($vendor->id, $operationId);

        $data = $request->validate([
            'stage'      => 'required|in:installation,monitoring,end_date',
            'photo_date' => 'required_if:stage,monitoring|nullable|date',
            // No channel = "Save & Move On" (a booking with no user to share with).
            'channel'    => 'nullable|in:email,whatsapp',
            'to_email'   => 'nullable|required_if:channel,email|email|max:255',
            'to_mobile'  => ['nullable', 'required_if:channel,whatsapp', 'regex:/^\+?[0-9 ()-]{10,18}$/'],
        ], [
            'to_email.required_if'  => 'Enter the email address to send the photos to.',
            'to_mobile.required_if' => 'Enter the mobile number to WhatsApp the photos to.',
            'to_mobile.regex'       => 'Enter a valid mobile number.',
        ]);
        $channel = $data['channel'] ?? 'email';
        $to      = $channel === 'whatsapp' ? ($data['to_mobile'] ?? null) : ($data['to_email'] ?? null);

        try {
            $this->ops->share($vendor, $op, $data['stage'], $data['photo_date'] ?? null, $channel, $to);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Vendor photo share failed: ' . $e->getMessage());
            return back()->with('error', 'The email could not be sent. Please try again.');
        }

        $detail = $this->ops->detail($vendor->id, $op->id);
        $sentTo = $to ?: ($channel === 'whatsapp' ? $detail->user_mobile : $detail->user_email);
        $shared = (bool) $sentTo; // a booking with no user (vendor / admin booked dates) is only recorded
        VendorAudit::vendorDid($vendor, $shared ? 'Photos Shared with User' : 'Photos Recorded', [
            'Booking number' => $detail->order_no,
            'Stage'          => VendorOperationsService::STAGE_LABELS[$data['stage']],
            'Sent to'        => $shared ? ($channel === 'whatsapp' ? 'WhatsApp ' : '') . $sentTo : 'No user to share with (saved and moved on)',
        ], $op->media, $op->order_id);
        VendorAudit::notifyAdmin('photos_shared', ($shared ? 'Photos shared by ' : 'Photos saved by ') . $vendor->vendor_name,
            VendorOperationsService::STAGE_LABELS[$data['stage']] . ' · ' . $detail->order_no . ' · ' . $op->media->display_code,
            route('admin.vendor.operations', ['vendor_id' => $vendor->id, 'stage' => $op->fresh()->stage, 'op' => $op->id]), $vendor->id, $op->media_id);

        return redirect()->route('vendor.operations', array_filter([
            'stage' => $this->ops->detail($vendor->id, $op->id)->effective_stage,
            'op'    => $op->id,
            'date'  => $data['stage'] === 'monitoring' ? ($data['photo_date'] ?? null) : null,
            'tab'   => $data['stage'],
        ]))->withFragment('ops-photos')
            ->with('ops_focus', true)
            ->with('success', !$shared
                ? 'Photos saved and the booking moved on (this booking has no user, so nothing was sent).'
                : ($channel === 'whatsapp'
                    ? 'Photos marked as shared on WhatsApp with ' . $sentTo . '. Send the message in the WhatsApp tab that opened.'
                    : 'Photos emailed to ' . $sentTo . '.'));
    }
}
