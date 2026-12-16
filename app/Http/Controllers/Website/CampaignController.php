<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Services\Website\CampaignService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use App\Exports\CampaignExport;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpPresentation\IOFactory;
use PhpOffice\PhpPresentation\PhpPresentation;
use PhpOffice\PhpPresentation\Style\Alignment;
use PhpOffice\PhpPresentation\Style\Color;
use PhpOffice\PhpPresentation\Style\Fill;

class CampaignController extends Controller
{
    /**
     * A deck made for a vendor carries the vendor's brand instead of Brand Adda's:
     * ['logo' => absolute file path or null, 'name' => company name, 'contact' => email / mobile].
     * Set only while one such deck is being built.
     */
    private ?array $pptBrand = null;

    protected $campaignService;

    public function __construct(CampaignService $campaignService)
    {
        $this->campaignService = $campaignService;
    }

    public function store(Request $request)
    {
        try {
            $request->validate([
                'campaign_name' => 'required|string|max:255',
            ]);

            $this->campaignService->saveCampaign(
                Auth::guard('website')->id(),
                $request->campaign_name
            );

            //  MAIL CALL (after response — does not block user)
            $userId = Auth::guard('website')->id();
            $campaignService = $this->campaignService;

            dispatch(function () use ($userId, $campaignService) {
                try {
                    $campaignService->sendCampaignMailToAdmin($userId);
                } catch (\Exception $mailEx) {
                    Log::error('Campaign mail failed: ' . $mailEx->getMessage());
                }
            })->afterResponse();

            return redirect()
                ->route('campaigns.open')
                ->with('success', 'Campaign created successfully');
        } catch (\Exception $e) {
            Log::error($e->getMessage());
            return back()->with('error', $e->getMessage());
        }
    }
    public function isCampaignBooked($items)
    {
        foreach ($items as $row) {

            $exists = DB::table('media_booked_date')
                ->where('media_id', $row->media_id)
                ->where('is_deleted', 0)
                ->where('is_active', 1)
                ->where(function ($q) use ($row) {
                    $q->whereBetween('from_date', [$row->from_date, $row->to_date])
                        ->orWhereBetween('to_date', [$row->from_date, $row->to_date])
                        ->orWhere(function ($q2) use ($row) {
                            $q2->where('from_date', '<=', $row->from_date)
                                ->where('to_date', '>=', $row->to_date);
                        });
                })
                ->exists();

            if ($exists) {
                return true;
            }
        }

        return false;
    }
    public function openCampaigns(Request $request)
    {
        $campaigns = $this->campaignService->getOpenCampaigns(
            Auth::guard('website')->id(),
            $request
        );

        $bookedStatus = [];

        foreach ($campaigns as $campaignId => $items) {
            $bookedStatus[$campaignId] =
                $this->campaignService->isCampaignBooked($items);
        }


        return view('website.campaign-list', [
            'campaigns' => $campaigns,
            'type'      => 'open',
            'bookedStatus' => $bookedStatus
        ]);
    }
    // 🔵 BOOKED (Order placed)
    public function bookedCampaigns(Request $request)
    {
        $campaigns = $this->campaignService->getBookedCampaigns(
            Auth::guard('website')->id(),
            $request
        );

        return view('website.campaign-list', [
            'campaigns' => $campaigns,
            'type'      => 'booked',
        ]);
    }

    // ⚫ PAST (Expired)
    public function pastCampaigns(Request $request)
    {
        $campaigns = $this->campaignService->getPastCampaigns(
            Auth::guard('website')->id(),
            $request
        );

        return view('website.campaign-list', [
            'campaigns' => $campaigns,
            'type'      => 'past',
        ]);
    }

    public function getCampaignList(Request $request)
    {
        $userId = Auth::guard('website')->id();
        $type   = $request->get('type', 'active');

        $campaigns = $this->campaignService->getCampaignList(
            $userId,
            $request
        );

        $today = now()->startOfDay();

        $filteredCampaigns = [];

        foreach ($campaigns as $campaignId => $items) {

            // campaign cha last to_date
            $lastToDate = collect($items)->max('to_date');

            if (!$lastToDate) {
                continue;
            }

            $lastToDate = \Carbon\Carbon::parse($lastToDate);

            //  FILTER HERE
            if ($type === 'active' && $lastToDate->gte($today)) {
                $filteredCampaigns[$campaignId] = $items;
            }

            if ($type === 'past' && $lastToDate->lt($today)) {
                $filteredCampaigns[$campaignId] = $items;
            }
        }

        return view('website.campaign-list', [
            'campaigns' => collect($filteredCampaigns),
            'type'      => $type,
        ]);
    }

    public function viewDetails($cartItemId)
    {
        try {

            $cartItemId = base64_decode($cartItemId); //  DECRYPT HERE

            $campaign = $this->campaignService->getCampaignDetailsByCartItem(
                Auth::guard('website')->id(),
                $cartItemId
            );

            return view('website.campaign-details', compact('campaign'));
        } catch (\Exception $e) {
            Log::error('Campaign Details Error', ['message' => $e->getMessage()]);
            return redirect()->back()->with('error', 'Unable to load campaign details.');
        }
    }
    public function exportExcel($campaignId)
    {
        $campaignId = base64_decode($campaignId);

        if (!$campaignId || !is_numeric($campaignId)) {
            abort(404);
        }

        $campaignId = (int) $campaignId;
        $userId = Auth::guard('website')->id();

        $campaign = DB::table('campaign')->where('id', $campaignId)->first();

        if (!$campaign || (int) $campaign->user_id !== $userId) {
            abort(403);
        }

        $fileName = preg_replace('/[^A-Za-z0-9_-]/', '_', $campaign->campaign_name)
            . '_' . now()->format('d-m-Y') . '.xlsx';

        return Excel::download(
            new CampaignExport($userId, $campaignId),
            $fileName
        );
    }



    public function exportPpt($campaignId)
    {
        $campaignId = base64_decode($campaignId);

        if (!$campaignId || !is_numeric($campaignId)) {
            abort(404);
        }

        $campaignId = (int) $campaignId;
        $userId = Auth::guard('website')->id();

        $campaign = DB::table('campaign')->where('id', $campaignId)->first();

        if (!$campaign || (int) $campaign->user_id !== $userId) {
            abort(403);
        }

        self::allowLongPptExport();

        $file = $this->generatePptFile($campaignId);

        $fileName = preg_replace(
            '/[^A-Za-z0-9_-]/',
            '_',
            $campaign->campaign_name
        ) . '_' . now()->format('d-m-Y') . '.pptx';

        return self::pptDownload($file, $fileName);
    }

    public function generatePptBinary(int $campaignId): string
    {
        return $this->pptBinaryFromFile($this->generatePptFile($campaignId));
    }

    /** Build the campaign deck into a temp file and return its path. */
    public function generatePptFile(int $campaignId): string
    {
        /* ================= CAMPAIGN ================= */
        $campaign = DB::table('campaign')
            ->where('id', $campaignId)
            ->first();

        if (!$campaign) {
            throw new \Exception('Campaign not found');
        }

        /* ================= ITEMS ================= */
        $items = $this->pptItemsQuery()
            ->join('cart_items as ci', 'ci.media_id', '=', 'm.id')
            ->addSelect('ci.from_date', 'ci.to_date')
            ->where('ci.campaign_id', $campaignId)
            ->where('ci.cart_type', 'CAMPAIGN')
            ->get();

        return $this->buildPpt(['Campaign ', 'Name'], $campaign->campaign_name, $items);
    }

    /**
     * The same deck for a shortlist ticked on /search or the Map — no campaign
     * behind it, so no booking dates, and the hoardings come in the order the
     * team picked them.
     */
    public function generateShortlistPptBinary(array $mediaIds): string
    {
        return $this->pptBinaryFromFile($this->generateShortlistPptFile($mediaIds));
    }

    /** Build the shortlist deck into a temp file and return its path. */
    public function generateShortlistPptFile(array $mediaIds): string
    {
        $items = $this->pptItemsQuery()
            ->addSelect(DB::raw('NULL as from_date'), DB::raw('NULL as to_date'), 'm.id as media_id')
            ->whereIn('m.id', $mediaIds)
            ->get();

        $order = array_flip(array_values($mediaIds));
        $items = $items->sortBy(fn ($item) => $order[$item->media_id] ?? PHP_INT_MAX)->values();

        return $this->buildPpt(
            ['Media ', 'Shortlist'],
            count($mediaIds) . ' Hoarding' . (count($mediaIds) === 1 ? '' : 's') . ' - ' . now()->format('d M Y'),
            $items,
            true
        );
    }

    /**
     * The vendor panel's Installation Photos deck: same slides as the
     * shortlist, but each site shows its installation photos (newspaper,
     * long and close shot) instead of the media's own pictures. A site
     * without installation photos falls back to its media pictures.
     *
     * @param int[]                      $mediaIds
     * @param array<int, list<string>>   $photoPaths media_id => absolute photo file paths
     */
    public function generateInstallationPptFile(array $mediaIds, array $photoPaths): string
    {
        $items = $this->pptItemsQuery()
            ->addSelect(DB::raw('NULL as from_date'), DB::raw('NULL as to_date'), 'm.id as media_id')
            ->whereIn('m.id', $mediaIds)
            ->get();

        $order = array_flip(array_values($mediaIds));
        $items = $items->sortBy(fn ($item) => $order[$item->media_id] ?? PHP_INT_MAX)->values()
            ->map(function ($item) use ($photoPaths) {
                $item->ppt_paths = $photoPaths[$item->media_id] ?? [];

                return $item;
            });

        return $this->buildPpt(
            ['Installation ', 'Photos'],
            count($mediaIds) . ' Site' . (count($mediaIds) === 1 ? '' : 's') . ' - ' . now()->format('d M Y'),
            $items
        );
    }

    /**
     * Operations deck for one booking: a slide per photo set (Installation,
     * each Monitoring date, End Date), its three shots on the left and the
     * site details on the right, the stage named in the slide's title.
     *
     * @param list<array{label:string, paths:list<string>}> $slides from VendorOperationsService::pptSlides()
     */
    public function generateOperationPptFile(int $mediaId, string $subtitle, array $slides, ?array $brand = null): string
    {
        return $this->generateOperationsPptFile([['media_id' => $mediaId, 'slides' => $slides, 'brand' => $brand]], $subtitle, $brand);
    }

    /**
     * Operations deck for several bookings, media by media: each entry's photo
     * sets follow one another. An entry's 'brand' (the vendor's logo, name and
     * contact) goes on its own slides; $coverBrand on the title slide. Any brand
     * given leaves out the Brand Adda welcome / thank-you artwork.
     *
     * @param list<array{media_id:int, slides:list<array{label:string, paths:list<string>}>, brand:?array}> $entries
     */
    public function generateOperationsPptFile(array $entries, string $subtitle, ?array $coverBrand = null): string
    {
        $bases = [];
        $items = collect();
        $anyBrand = false;

        foreach ($entries as $entry) {
            $mediaId = (int) $entry['media_id'];
            $bases[$mediaId] ??= $this->pptItemsQuery()
                ->addSelect(DB::raw('NULL as from_date'), DB::raw('NULL as to_date'), 'm.id as media_id')
                ->where('m.id', $mediaId)
                ->first();
            $base = $bases[$mediaId];
            if (!$base) {
                continue;
            }
            $anyBrand = $anyBrand || !empty($entry['brand']);

            foreach ($entry['slides'] as $s) {
                $item = clone $base;
                $item->media_title = trim(($base->media_title ?: $base->hoarding_code) . (!empty($s['booking']) ? ' – ' . $s['booking'] : ''));
                $item->ppt_heading = $s['label']; // e.g. "Installation Photos · 28 Nov 2026", across the top of the slide
                $item->ppt_paths   = $s['paths'];
                $item->ppt_captions = $s['captions'] ?? [];
                $item->ppt_brand   = $entry['brand'] ?? null;
                $items->push($item);
            }
        }

        // Vendor-branded: a cover without a logo when the bookings belong to several vendors.
        $this->pptBrand = $coverBrand ?? ($anyBrand ? ['logo' => null, 'name' => '', 'contact' => ''] : null);

        try {
            return $this->buildPpt(['Operation ', 'Photos'], $subtitle, $items);
        } finally {
            $this->pptBrand = null;
        }
    }

    /** Everything a media slide shows, keyed off media_management as m. */
    private function pptItemsQuery(): \Illuminate\Database\Query\Builder
    {
        return DB::table('media_management as m')
            ->leftJoin('areas as a', 'a.id', '=', 'm.area_id')
            ->leftJoin('cities as c', 'c.id', '=', 'm.city_id')
            ->leftJoin('illuminations as i', 'i.id', '=', 'm.illumination_id')
            ->leftJoin('category as cat', 'cat.id', '=', 'm.category_id')
            ->leftJoin('highway as hw', 'hw.id', '=', 'm.highway_id')
            ->leftJoin(DB::raw("
                (
                    SELECT media_id, GROUP_CONCAT(images) AS all_images
                    FROM media_images
                    WHERE is_deleted = 0
                    GROUP BY media_id
                ) mi
            "), 'mi.media_id', '=', 'm.id')
            ->select(
                'm.media_title',
                'm.hoarding_code',
                'm.width',
                'm.height',
                'm.price',
                'a.area_name',
                'a.common_stdiciar_name',
                'c.city_name',
                'i.illumination_name',
                'hw.highway_name',
                DB::raw('(SELECT GROUP_CONCAT(l.landmark_name SEPARATOR ", ") FROM media_landmark ml JOIN landmark l ON l.id = ml.landmark_id WHERE ml.media_id = m.id AND l.is_deleted = 0) as landmark_names'),
                'cat.category_name as media_type',
                'mi.all_images'
            );
    }

    /**
     * @param array{0:string,1:string} $heading  Navy word, orange word.
     * @param bool $shortlist  The slimmer client deck: one picture per site
     *                         rather than four.
     */
    private function buildPpt(array $heading, string $subtitleText, \Illuminate\Support\Collection $items, bool $shortlist = false): string
    {
        // VERY IMPORTANT: Clean output buffers
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        /* ================= INIT PPT ================= */
        $ppt = new PhpPresentation();

        $ppt->getLayout()->setDocumentLayout(
            \PhpOffice\PhpPresentation\DocumentLayout::LAYOUT_SCREEN_16X9
        );

        // Temp files created while converting media images. Declared out here,
        // not inside the item loop, so every one of them is cleaned up at the
        // end rather than only the last item's.
        $tempPaths = [];


        /* =====================================================
        SLIDE 1 : WELCOME — the designed cover, full bleed
        ===================================================== */
        // A vendor's deck has no Brand Adda welcome / thank-you artwork: it opens on the title slide.
        if (!$this->pptBrand) {
            $this->pptFullBleed(
                $ppt->getActiveSlide(),
                public_path('assets/img/brand_adda_welcome.png')
            );
        }

        /* =====================================================
        SLIDE 2 : CAMPAIGN NAME
        ===================================================== */
        $cover = $this->pptBrand ? $ppt->getActiveSlide() : $ppt->createSlide();

        $this->pptChrome($cover);

        $title = $cover->createRichTextShape()
            ->setOffsetX(self::PPT_MARGIN)
            ->setOffsetY(170)
            ->setWidth(self::PPT_W - (2 * self::PPT_MARGIN))
            ->setHeight(70);

        $title->getActiveParagraph()->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Two-tone, as the format sheet has it: navy word, orange word.
        $title->createTextRun($heading[0])
            ->getFont()->setSize(40)->setBold(true)
            ->setColor(new Color(self::PPT_NAVY_HEX));

        $title->createTextRun($heading[1])
            ->getFont()->setSize(40)->setBold(true)
            ->setColor(new Color(self::PPT_ORANGE_HEX));

        $subtitle = $cover->createRichTextShape()
            ->setOffsetX(self::PPT_MARGIN)
            ->setOffsetY(262)
            ->setWidth(self::PPT_W - (2 * self::PPT_MARGIN))
            ->setHeight(40);

        $subtitle->getActiveParagraph()->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $subtitle->createTextRun('# ' . $subtitleText . ' #')
            ->getFont()->setSize(18)->setBold(true)->setItalic(true)
            ->setColor(new Color(self::PPT_NAVY_HEX));

        /* =====================================================
        MEDIA SLIDES — picture left, SITE DETAILS right
        ===================================================== */
        foreach ($items as $item) {

            $slide = $ppt->createSlide();

            $this->pptChrome($slide, $item->ppt_brand ?? null); // a vendor's slides carry that vendor's logo

            // Operations deck: which photos these are, and their date, across the top right.
            if (!empty($item->ppt_heading)) {
                [$stageText, $dateText] = array_pad(explode(' · ', $item->ppt_heading, 2), 2, '');
                $band = $slide->createRichTextShape()
                    ->setOffsetX(280)
                    ->setOffsetY(20)
                    ->setWidth(self::PPT_W - self::PPT_MARGIN - 280)
                    ->setHeight(44);
                $band->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $band->createTextRun(mb_strtoupper($stageText))
                    ->getFont()->setSize(18)->setBold(true)->setColor(new Color(self::PPT_ORANGE_HEX));
                if ($dateText !== '') {
                    $band->createTextRun('   ' . $dateText)
                        ->getFont()->setSize(14)->setBold(true)->setColor(new Color(self::PPT_NAVY_HEX));
                }
            }

            /* ---------- PICTURES : LEFT ---------- */
            $images = [];

            // Installation deck: the operation photos come first, as full paths.
            $captions = [];
            foreach ($item->ppt_paths ?? [] as $pi => $path) {
                $prepared = $this->pptImageFromPath($path, $tempPaths);

                if ($prepared !== null) {
                    $images[] = $prepared;
                    $captions[] = $item->ppt_captions[$pi] ?? null;
                }

                if (count($images) === 4) {
                    break;
                }
            }

            foreach ($images === [] ? explode(',', (string) $item->all_images) : [] as $stored) {
                $prepared = $this->pptImage($stored, $tempPaths);

                if ($prepared !== null) {
                    $images[] = $prepared;
                }

                // Four is all the space can show: one hero plus a strip of three.
                // The shortlist deck shows just the one.
                if (count($images) === ($shortlist ? 1 : 4)) {
                    break;
                }
            }

            if ($images !== [] && !empty($item->ppt_captions) && array_filter($captions)) {
                // Operation photos: each shot in its own framed box with its title, the
                // same boxes on every slide, so photos of any shape line up.
                $this->pptTitledPhotos($slide, $images, $captions);
            } elseif ($images === []) {
                $placeholder = $slide->createRichTextShape()
                    ->setOffsetX(self::PPT_PIC_X)
                    ->setOffsetY(self::PPT_CONTENT_Y)
                    ->setWidth(self::PPT_PIC_W)
                    ->setHeight(self::PPT_CONTENT_H);

                $placeholder->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->setStartColor(new Color('FFF2F2F2'));

                $placeholder->getActiveParagraph()->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER);

                $placeholder->createTextRun('NO IMAGES AVAILABLE')
                    ->getFont()->setSize(16)->setBold(true)
                    ->setColor(new Color('FF8A8A8A'));
            } else {
                // One picture fills the space. More than one and the first keeps
                // the top of it, with the rest as a strip underneath.
                $heroHeight = count($images) > 1
                    ? self::PPT_HERO_H
                    : self::PPT_CONTENT_H;

                $this->pptPlaceImage(
                    $slide,
                    array_shift($images),
                    self::PPT_PIC_X,
                    self::PPT_CONTENT_Y,
                    self::PPT_PIC_W,
                    $heroHeight
                );

                $thumbGap   = 8;
                $thumbWidth = (int) floor((self::PPT_PIC_W - (2 * $thumbGap)) / 3);
                $thumbY     = self::PPT_CONTENT_Y + self::PPT_HERO_H + 12;
                $thumbH     = self::PPT_CONTENT_Y + self::PPT_CONTENT_H - $thumbY;

                foreach (array_values($images) as $index => $thumb) {
                    $this->pptPlaceImage(
                        $slide,
                        $thumb,
                        self::PPT_PIC_X + ($index * ($thumbWidth + $thumbGap)),
                        $thumbY,
                        $thumbWidth,
                        $thumbH
                    );
                }
            }

            /* ---------- SITE DETAILS : RIGHT ---------- */
            $this->pptSiteDetails($slide, $item, $tempPaths);
        }

        /* =====================================================
        LAST SLIDE : THANK YOU — the designed closer, full bleed
        ===================================================== */
        if (!$this->pptBrand) {
            $this->pptFullBleed(
                $ppt->createSlide(),
                public_path('assets/img/brand_adda_thankyou.png')
            );
        }
        /* ================= RETURN BINARY ================= */
        // Written straight to disk rather than through an output buffer: a
        // deck of several hundred slides runs to 100 MB+, and buffering it
        // held two copies in memory at once.
        $file = $this->pptTempFile();

        IOFactory::createWriter($ppt, 'PowerPoint2007')->save($file);

        foreach ($tempPaths as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        return $file;
    }

    /**
     * The right-hand side of a media slide (campaign and shortlist decks
     * alike): the painted panel of site details, led by the media title in
     * its own grey strip — wrapped onto more lines when it is long.
     */
    private function pptSiteDetails(\PhpOffice\PhpPresentation\Slide $slide, object $item, array &$tempPaths): void
    {
        $location = $item->common_stdiciar_name
            ?: implode(', ', array_filter([$item->area_name, $item->city_name]));

        $rows = [
            'Media Title' => $item->media_title ?: '-',
            'Code'        => $item->hoarding_code ?: '-',
            'Location'    => $location ?: '-',
            'Size'        => $this->pptSize($item),
            'Media type'  => $item->media_type ?: '-',
            'Lighting'    => $item->illumination_name ?: '-',
            'Landmarks'   => $item->landmark_names ?: '-',
        ];

        $panel = $this->pptDetailsPanel($rows, $tempPaths);

        if ($panel !== null) {
            $slide->createDrawingShape()
                ->setPath($panel)
                ->setResizeProportional(false)
                ->setWidth(self::PPT_DETAIL_W)
                ->setHeight(self::PPT_CONTENT_H)
                ->setOffsetX(self::PPT_DETAIL_X)
                ->setOffsetY(self::PPT_CONTENT_Y);
        }
    }

    /** Send a built deck as a download and delete it afterwards. */
    public static function pptDownload(string $file, string $fileName)
    {
        return response()->download($file, $fileName, [
            'Content-Type'  => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'Cache-Control' => 'no-store, no-cache',
        ])->deleteFileAfterSend(true);
    }

    /** Somewhere to write a finished deck before it is sent. */
    private function pptTempFile(): string
    {
        $dir = storage_path('app/ppt/out');

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        // Anything left behind by an aborted download, a day on.
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*.pptx') ?: [] as $old) {
            if (@filemtime($old) < time() - 86400) {
                @unlink($old);
            }
        }

        // Cached photos and panels no export has used for 60 days - hoardings
        // since edited or removed. Anything still used is touched on each hit.
        foreach (glob(storage_path('app/ppt/assets') . DIRECTORY_SEPARATOR . '*') ?: [] as $old) {
            if (@filemtime($old) < time() - (60 * 86400)) {
                @unlink($old);
            }
        }

        return $dir . DIRECTORY_SEPARATOR . 'deck_' . bin2hex(random_bytes(8)) . '.pptx';
    }

    /** Lift the limits a large deck needs. Called by the download actions only. */
    public static function allowLongPptExport(): void
    {
        @set_time_limit(600);
        @ini_set('memory_limit', '1024M');
    }

    /** Read a built deck into memory and remove the file — for callers that need the bytes. */
    private function pptBinaryFromFile(string $file): string
    {
        $binary = (string) file_get_contents($file);
        @unlink($file);

        return $binary;
    }

    /* =========================================================
       PPT LAYOUT
       Slide is 960 x 540 px. The media slides give the left 70%
       (0 - 672) to the pictures and the right 30% to the details.
       ========================================================= */


    /* =========================================================
       PPT LAYOUT — follows the Brand Adda PPT format sheet.
       Slide is 960 x 540 px. The welcome and thank-you slides are
       the supplied artwork, full bleed. Everything between them is
       white, with the logo top-left and a footer rule, and splits
       into a picture on the left and SITE DETAILS on the right.
       ========================================================= */

    private const PPT_W      = 960;
    private const PPT_H      = 540;
    private const PPT_MARGIN = 44;

    private const PPT_NAVY_HEX   = 'FF142A4F';
    private const PPT_ORANGE_HEX = 'FFFD5F00';

    /** The band both columns sit in. */
    private const PPT_CONTENT_Y = 76;
    private const PPT_CONTENT_H = 372;

    /** Picture column, left. */
    private const PPT_PIC_X = 44;
    private const PPT_PIC_W = 526;

    /** Height the first picture keeps when a thumbnail strip sits below it. */
    private const PPT_HERO_H = 278;

    /** SITE DETAILS column, right. 610 + 306 = 916, the footer rule's end. */
    private const PPT_DETAIL_X = 610;
    private const PPT_DETAIL_W = 306;

    /** Longest edge a picture keeps once it is in the deck. */
    private const PPT_IMAGE_MAX_EDGE = 1400;

    /** JPEG quality for everything this class re-encodes. */
    private const PPT_JPEG_QUALITY = 82;

    /** Pixel size of cached full-slide artwork — 16:9, sharp on a projector. */
    private const PPT_BACKDROP_W = 1440;
    private const PPT_BACKDROP_H = 810;

    /**
     * A whole slide of supplied artwork — the welcome and thank-you pages.
     *
     * Shrunk and cached first: the originals run to several MB and
     * PhpPresentation stores a separate copy of every drawing it is given.
     */
    private function pptFullBleed(\PhpOffice\PhpPresentation\Slide $slide, string $artwork): void
    {
        $file = $this->pptSlideArtwork($artwork);

        if ($file === null) {
            return;
        }

        $slide->createDrawingShape()
            ->setPath($file)
            ->setResizeProportional(false)
            ->setWidth(self::PPT_W)
            ->setHeight(self::PPT_H)
            ->setOffsetX(0)
            ->setOffsetY(0);
    }

    /**
     * The furniture every middle slide carries: white ground, logo top-left,
     * footer rule and the two footer lines.
     *
     * Painted once into a cached file and placed as a single picture. As one
     * drawing rather than five shapes it keeps the file small, and the footer
     * cannot drift out of line from slide to slide.
     */
    private function pptChrome(\PhpOffice\PhpPresentation\Slide $slide, ?array $brand = null): void
    {
        $file = $this->pptChromeFile($brand ?? $this->pptBrand);

        if ($file === null) {
            return;
        }

        $slide->createDrawingShape()
            ->setPath($file)
            ->setResizeProportional(false)
            ->setWidth(self::PPT_W)
            ->setHeight(self::PPT_H)
            ->setOffsetX(0)
            ->setOffsetY(0);
    }

    /** Build (or reuse) the white slide furniture. */
    private function pptChromeFile(?array $brand = null): ?string
    {
        // The .png rather than the .webp twin: PowerPoint before 365 cannot
        // draw WebP, and a logo that fails to render is worse than no logo.
        $logo  = $brand ? (string) ($brand['logo'] ?? '') : public_path('assets/img/logo/brand_adda.png');
        $footLeft  = $brand ? (string) ($brand['name'] ?? '') : 'brand-adda.co.in';
        $footRight = $brand ? (string) ($brand['contact'] ?? '') : "Maharashtra's Outdoor Media Platform";

        $cached = $this->pptCachePath('chrome', [
            $logo,
            is_file($logo) ? (string) @filemtime($logo) : 'no-logo',
            $footLeft,
            $footRight,
        ]);

        if ($cached === null) {
            return null;
        }

        if (is_file($cached)) {
            return $cached;
        }

        $w = self::PPT_BACKDROP_W;
        $h = self::PPT_BACKDROP_H;
        $r = $h / self::PPT_H;          // slide px -> artwork px

        $canvas = imagecreatetruecolor($w, $h);

        imagefilledrectangle($canvas, 0, 0, $w, $h, imagecolorallocate($canvas, 255, 255, 255));
        imagealphablending($canvas, true);

        $orange = imagecolorallocate($canvas, ...self::PPT_ORANGE);
        $navy   = imagecolorallocate($canvas, ...self::PPT_NAVY);

        if (is_file($logo)) {
            $mark = @imagecreatefromstring((string) @file_get_contents($logo));

            if ($mark !== false) {
                $logoH = (int) round(($brand ? 44 : 34) * $r);
                $logoW = (int) round($logoH * (imagesx($mark) / imagesy($mark)));
                if ($logoW > (int) round(220 * $r)) { // a very wide logo is kept inside the top-left corner
                    $logoW = (int) round(220 * $r);
                    $logoH = (int) round($logoW * (imagesy($mark) / imagesx($mark)));
                }

                imagecopyresampled(
                    $canvas,
                    $mark,
                    (int) round(self::PPT_MARGIN * $r),
                    (int) round(16 * $r),
                    0,
                    0,
                    $logoW,
                    $logoH,
                    imagesx($mark),
                    imagesy($mark)
                );

                imagedestroy($mark);
            }
        }

        /* ---------- footer ---------- */
        $ruleY = (int) round(497 * $r);

        imagefilledrectangle(
            $canvas,
            (int) round(self::PPT_MARGIN * $r),
            $ruleY,
            (int) round((self::PPT_W - self::PPT_MARGIN) * $r),
            $ruleY + max(1, (int) round(1.2 * $r)),
            $orange
        );

        $textFont = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf');

        if (is_file($textFont)) {
            $size     = 8 * $r;
            $baseline = (int) round(518 * $r);

            imagettftext($canvas, $size, 0, (int) round(self::PPT_MARGIN * $r), $baseline, $navy, $textFont, $footLeft);

            $tag = $footRight;
            $box = imagettfbbox($size, 0, $textFont, $tag);

            imagettftext(
                $canvas,
                $size,
                0,
                (int) round((self::PPT_W - self::PPT_MARGIN) * $r) - ($box[2] - $box[0]),
                $baseline,
                $navy,
                $textFont,
                $tag
            );
        }

        $written = @imagejpeg($canvas, $cached, self::PPT_JPEG_QUALITY);
        imagedestroy($canvas);

        return $written ? $cached : null;
    }

    /** Shrink a full-slide artwork file once and keep the result. */
    private function pptSlideArtwork(string $artwork): ?string
    {
        if (!is_file($artwork)) {
            Log::warning('Campaign PPT: slide artwork missing', ['path' => $artwork]);
            return null;
        }

        $cached = $this->pptCachePath(
            'slide_' . pathinfo($artwork, PATHINFO_FILENAME),
            [(string) @filemtime($artwork)]
        );

        if ($cached === null) {
            return null;
        }

        if (is_file($cached)) {
            return $cached;
        }

        $source = @imagecreatefromstring((string) @file_get_contents($artwork));

        if ($source === false) {
            return null;
        }

        $canvas = imagecreatetruecolor(self::PPT_BACKDROP_W, self::PPT_BACKDROP_H);

        imagefilledrectangle(
            $canvas,
            0,
            0,
            self::PPT_BACKDROP_W,
            self::PPT_BACKDROP_H,
            imagecolorallocate($canvas, 255, 255, 255)
        );

        imagecopyresampled(
            $canvas,
            $source,
            0,
            0,
            0,
            0,
            self::PPT_BACKDROP_W,
            self::PPT_BACKDROP_H,
            imagesx($source),
            imagesy($source)
        );

        imagedestroy($source);

        $written = @imagejpeg($canvas, $cached, self::PPT_JPEG_QUALITY);
        imagedestroy($canvas);

        return $written ? $cached : null;
    }

    /**
     * Where a cached slide asset lives. Keyed on what it was built from, so
     * replacing the artwork rebuilds it by itself.
     *
     * @param list<string> $parts
     */
    private function pptCachePath(string $name, array $parts): ?string
    {
        $dir = storage_path('app/ppt');

        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return null;
        }

        $key = md5(implode('|', array_merge($parts, [
            self::PPT_BACKDROP_W . 'x' . self::PPT_BACKDROP_H,
        ])));

        return $dir . DIRECTORY_SEPARATOR . $name . '_' . $key . '.jpg';
    }

    /**
     * A reusable per-hoarding asset (resized photo, details panel), kept under
     * storage/app/ppt/assets. Named by a hash of what it was built from.
     *
     * @param list<string> $parts
     */
    private function pptAssetPath(string $kind, array $parts, string $ext): ?string
    {
        $dir = storage_path('app/ppt/assets');

        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return null;
        }

        return $dir . DIRECTORY_SEPARATOR . $kind . '_' . md5(implode('|', $parts)) . '.' . $ext;
    }

    /**
     * Size as the format sheet writes it — "20 x 20 Feet" — falling back to the
     * total area for panelled media, which has no single face.
     */
    private function pptSize(object $item): string
    {
        $width  = (float) ($item->width ?? 0);
        $height = (float) ($item->height ?? 0);

        $trim = static fn(float $n): string => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');

        if ($width > 0 && $height > 0) {
            return $trim($width) . ' x ' . $trim($height) . ' Feet';
        }

        $area = (float) ($item->area_auto ?? 0);

        return $area > 0 ? $trim($area) . ' sq.ft' : '-';
    }
    private function pptImage(string $stored, array &$tempPaths): ?array
    {
        $stored = trim($stored);

        if ($stored === '' || str_contains($stored, '..')) {
            return null;
        }

        return $this->pptImageFromPath(storage_path('app/public/upload/images/media/' . basename($stored)), $tempPaths);
    }

    /** Prepare any image file on disk for a slide (resized, JPEG/PNG), or null. */
    private function pptImageFromPath(string $source, array &$tempPaths): ?array
    {
        $stored = $source;

        if (!is_file($source) || !is_readable($source)) {
            return null;
        }

        $info = @getimagesize($source);

        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            return null;
        }

        [$width, $height] = $info;

        $scale = min(1.0, self::PPT_IMAGE_MAX_EDGE / max($width, $height));

        // Already a format PowerPoint reads, and no bigger than the deck needs.
        if ($scale >= 1.0 && in_array($info['mime'] ?? '', ['image/jpeg', 'image/png'], true)) {
            return ['path' => $source, 'width' => $width, 'height' => $height];
        }

        $targetWidth  = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        // Resized once and kept: a big shortlist reuses the same photos export
        // after export, and decoding them is most of the cost of a slide.
        // Keyed on the source file, so replacing a photo rebuilds its copy.
        $cached = $this->pptAssetPath('img', [
            basename($stored),
            (string) @filemtime($source),
            (string) @filesize($source),
            (string) self::PPT_IMAGE_MAX_EDGE,
        ], 'jpg');

        if ($cached !== null && is_file($cached)) {
            @touch($cached); // still in use - keep it out of the clean-up
            return ['path' => $cached, 'width' => $targetWidth, 'height' => $targetHeight];
        }

        $image = @imagecreatefromstring((string) @file_get_contents($source));

        if ($image === false) {
            return null;
        }

        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);

        // Flatten onto white: a transparent PNG would otherwise come out with
        // black behind it once it is a JPEG.
        imagefilledrectangle(
            $canvas,
            0,
            0,
            $targetWidth,
            $targetHeight,
            imagecolorallocate($canvas, 255, 255, 255)
        );

        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        imagedestroy($image);

        $path = $cached;

        if ($path === null) {
            // No cache folder: fall back to a one-off temp file.
            $path = storage_path('app/temp_ppt_' . md5($stored) . '.jpg');
            $tempPaths[] = $path;
        }

        $written = @imagejpeg($canvas, $path, self::PPT_JPEG_QUALITY);
        imagedestroy($canvas);

        if (!$written) {
            return null;
        }

        return ['path' => $path, 'width' => $targetWidth, 'height' => $targetHeight];
    }

    /* =========================================================
       SITE DETAILS PANEL
       Drawn with GD and placed as one picture. PhpPresentation can
       only write plain rectangles, so the rounded pills and the
       round icon badges the design asks for are not expressible as
       PowerPoint shapes — they are painted here instead.
       ========================================================= */

    /** Rendered at this multiple of the slide size, so it stays sharp. */
    private const PPT_PANEL_SCALE = 3;

    /** Bump when the panel drawing changes, so cached panels are rebuilt. */
    private const PPT_PANEL_VERSION = '3';

    private const PPT_ORANGE = [253, 95, 0];      // sampled from the logo
    private const PPT_NAVY   = [20, 42, 79];      // headings, values, footer
    private const PPT_LABEL  = [98, 105, 115];    // grey, for the labels
    private const PPT_PILL   = [242, 242, 242];   // the row's light ground
    private const PPT_RULE   = [222, 224, 228];   // divider between icon and label

    /** Font Awesome Solid glyph per row, keyed on the label. */
    private const PPT_ROW_ICONS = [
        'Media Title' => 0xf108, // desktop — the site's own name
        'Code'       => 0xf292, // hashtag
        'Location'   => 0xf3c5, // location-dot
        'Area'       => 0xf279, // map
        'City'       => 0xf1ad, // building
        'Size'       => 0xf31e, // expand
        'Media type' => 0xf03e, // image
        'Price'      => 0xf156, // rupee-sign
        'From Date'  => 0xf073, // calendar
        'To Date'    => 0xf073, // calendar
        'Lighting'   => 0xf0eb, // lightbulb
        'Highway'    => 0xf018, // road
        'Landmarks'  => 0xf207, // bus
    ];

    /**
     * Paint the SITE DETAILS panel and return the file to place on the slide.
     *
     * @param  array<string,string> $rows       label => value, in display order
     * @param  list<string>         $tempPaths  collects temp files to delete
     */
    private function pptDetailsPanel(array $rows, array &$tempPaths, int $height = self::PPT_CONTENT_H): ?string
    {
        $iconFont  = public_path('asset/css/icons/font-awesome/webfonts/fa-solid-900.ttf');
        $textFont  = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf');
        $boldFont  = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');

        foreach ([$iconFont, $textFont, $boldFont] as $font) {
            if (!is_file($font)) {
                Log::warning('Campaign PPT: details panel font missing', ['font' => $font]);
                return null;
            }
        }

        // Same rows, same picture: reuse the one painted last time. The
        // version bumps whenever the drawing code below changes.
        $cached = $this->pptAssetPath('panel', [self::PPT_PANEL_VERSION, $height, serialize($rows)], 'png');

        if ($cached !== null && is_file($cached)) {
            @touch($cached); // still in use - keep it out of the clean-up
            return $cached;
        }

        $s = self::PPT_PANEL_SCALE;
        $w = self::PPT_DETAIL_W * $s;
        $h = $height * $s;

        $canvas = imagecreatetruecolor($w, $h);

        // The slide is white, so the panel is painted on white rather than left
        // transparent — it keeps the rounded pills free of fringing.
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefilledrectangle($canvas, 0, 0, $w, $h, imagecolorallocate($canvas, 255, 255, 255));
        imagealphablending($canvas, true);

        $orange = imagecolorallocate($canvas, ...self::PPT_ORANGE);
        $navy   = imagecolorallocate($canvas, ...self::PPT_NAVY);
        $grey   = imagecolorallocate($canvas, ...self::PPT_LABEL);
        $pill   = imagecolorallocate($canvas, ...self::PPT_PILL);
        $rule   = imagecolorallocate($canvas, ...self::PPT_RULE);
        $white  = imagecolorallocate($canvas, 255, 255, 255);

        /* ---------- heading ---------- */
        $headFont = 13 * $s;
        $badge    = 9 * $s;

        imagefilledellipse($canvas, $badge, $badge, $badge * 2, $badge * 2, $orange);
        $this->pptGlyph($canvas, $iconFont, 0xf3c5, 8 * $s, $badge, $badge, $white);

        $headX = 26 * $s;
        $headY = 14 * $s;

        imagettftext($canvas, $headFont, 0, $headX, $headY, $navy, $boldFont, 'SITE');

        $siteBox   = imagettfbbox($headFont, 0, $boldFont, 'SITE ');
        $siteWidth = $siteBox[2] - $siteBox[0];

        imagettftext($canvas, $headFont, 0, $headX + $siteWidth, $headY, $orange, $boldFont, 'DETAILS');

        // Orange rule under SITE only, as the format sheet has it.
        imagefilledrectangle(
            $canvas,
            $headX,
            $headY + (3 * $s),
            $headX + $siteWidth - (4 * $s),
            $headY + (4 * $s),
            $orange
        );

        /* ---------- rows ---------- */
        $top   = 26 * $s;
        $font  = 7.5 * $s;

        // Columns, measured off the format sheet: icon, a hairline divider,
        // then the label, the colon and the value.
        $iconX    = 10 * $s;
        $ruleX    = 20 * $s;
        $labelX   = 27 * $s;

        $widest = 0;

        foreach (array_keys($rows) as $label) {
            $box    = imagettfbbox($font, 0, $textFont, $label);
            $widest = max($widest, $box[2] - $box[0]);
        }

        $colonX = $labelX + $widest + (5 * $s);
        $valueX = $colonX + (6 * $s);
        $valueW = $w - $valueX - (5 * $s);

        // Long values (a site's title, mostly) wrap onto extra lines rather
        // than being clipped, and their row grows by exactly the extra lines'
        // height, taken evenly from the rest.
        $wrapped = [];
        $extra   = [];

        foreach ($rows as $label => $value) {
            [$lines, $size]  = $wrapped[$label] = $this->pptWrapText((string) $value, $boldFont, $font, $valueW);
            $extra[$label]   = (int) round((count($lines) - 1) * $size * 1.55);
        }

        $unit   = ($h - $top - array_sum($extra)) / max(1, count($rows));
        $gap    = (int) round($unit * 0.16);
        $radius = (int) round(($unit * 0.84 / 2) * 0.55);
        $rowTop = $top;

        foreach ($rows as $label => $value) {
            [$valueLines, $valueSize] = $wrapped[$label];

            $pitch  = (int) round($unit) + $extra[$label];
            $midY   = $rowTop + (int) round($pitch / 2);
            $halfH  = (int) round(($pitch - $gap) / 2);

            // Icon, label and colon line up with the first line of the value.
            $lineH     = $valueSize * 1.55;
            $firstLine = $midY - (int) round((count($valueLines) - 1) * $lineH / 2);
            $baseline  = $firstLine + (int) round($font * 0.36);

            $this->pptRoundedRect(
                $canvas,
                0,
                $midY - $halfH,
                $w - 1,
                $midY + $halfH,
                min($radius, (int) round($halfH * 0.55)),
                $pill
            );

            // Plain orange glyph, no badge — the format sheet keeps the circles
            // for the heading only.
            $this->pptGlyph(
                $canvas,
                $iconFont,
                self::PPT_ROW_ICONS[$label] ?? 0xf111,
                8 * $s,
                $iconX,
                $firstLine,
                $orange
            );

            imagefilledrectangle(
                $canvas,
                $ruleX,
                $midY - (int) round($halfH * 0.5),
                $ruleX + max(1, (int) round(0.4 * $s)),
                $midY + (int) round($halfH * 0.5),
                $rule
            );


            imagettftext($canvas, $font, 0, $labelX, $baseline, $grey, $textFont, $label);
            imagettftext($canvas, $font, 0, $colonX, $baseline, $grey, $textFont, ':');

            foreach ($valueLines as $i => $valueText) {
                imagettftext(
                    $canvas,
                    $valueSize,
                    0,
                    $valueX,
                    $firstLine + (int) round($i * $lineH + $valueSize * 0.36),
                    $navy,
                    $boldFont,
                    $valueText
                );
            }

            $rowTop += $pitch;
        }

        $path = $cached;

        if ($path === null) {
            $path = storage_path('app/temp_ppt_panel_' . md5($height . serialize($rows)) . '.png');
            $tempPaths[] = $path;
        }

        // Level 6, not 9: the same file size for this flat artwork at a third
        // of the encoding time, which adds up over hundreds of slides.
        $written = @imagepng($canvas, $path, 6);

        imagedestroy($canvas);

        return $written ? $path : null;
    }

    /**
     * Word-wrap text to the given width, up to $maxLines lines. If it still
     * will not fit, try once more a size smaller, then clip the last line
     * with an ellipsis.
     *
     * @return array{0:list<string>,1:float} the lines to draw and the size to draw them at
     */
    private function pptWrapText(string $text, string $font, float $size, int $maxWidth, int $maxLines = 3): array
    {
        $width = static fn(string $t, float $s): int => (int) (
            ($box = imagettfbbox($s, 0, $font, $t)) ? $box[2] - $box[0] : 0
        );

        $text = trim(preg_replace('/\s+/u', ' ', $text));

        foreach ([$size, $size * 0.88] as $try) {
            $lines = [];
            $line  = '';

            foreach (explode(' ', $text) as $word) {
                $candidate = $line === '' ? $word : $line . ' ' . $word;

                if ($width($candidate, $try) <= $maxWidth) {
                    $line = $candidate;
                    continue;
                }

                if ($line !== '') {
                    $lines[] = $line;
                }

                // A single word wider than the panel is broken mid-word.
                while ($width($word, $try) > $maxWidth && mb_strlen($word) > 1) {
                    $cut = mb_strlen($word) - 1;

                    while ($cut > 1 && $width(mb_substr($word, 0, $cut), $try) > $maxWidth) {
                        $cut--;
                    }

                    $lines[] = mb_substr($word, 0, $cut);
                    $word    = mb_substr($word, $cut);
                }

                $line = $word;
            }

            $lines[] = $line;

            if (count($lines) <= $maxLines) {
                return [$lines, $try];
            }
        }

        $lines = array_slice($lines, 0, $maxLines);
        $last  = $lines[$maxLines - 1];

        while ($last !== '' && $width($last . '…', $try) > $maxWidth) {
            $last = mb_substr($last, 0, -1);
        }

        $lines[$maxLines - 1] = rtrim($last) . '…';

        return [$lines, $try];
    }

    /** One Font Awesome glyph, centred on the given point. */
    private function pptGlyph(
        \GdImage $canvas,
        string $font,
        int $codepoint,
        float $size,
        int $centreX,
        int $centreY,
        int $colour
    ): void {
        $char = mb_chr($codepoint, 'UTF-8');

        if ($char === false) {
            return;
        }

        $box = imagettfbbox($size, 0, $font, $char);

        if ($box === false) {
            return;
        }

        imagettftext(
            $canvas,
            $size,
            0,
            $centreX - (int) round(($box[2] + $box[0]) / 2),
            $centreY - (int) round(($box[5] + $box[1]) / 2),
            $colour,
            $font,
            $char
        );
    }

    /** A filled rounded rectangle — GD has no primitive for one. */
    private function pptRoundedRect(
        \GdImage $canvas,
        int $left,
        int $top,
        int $right,
        int $bottom,
        int $radius,
        int $colour
    ): void {
        $radius = max(0, min($radius, (int) floor(($right - $left) / 2), (int) floor(($bottom - $top) / 2)));

        if ($radius === 0) {
            imagefilledrectangle($canvas, $left, $top, $right, $bottom, $colour);
            return;
        }

        imagefilledrectangle($canvas, $left + $radius, $top, $right - $radius, $bottom, $colour);
        imagefilledrectangle($canvas, $left, $top + $radius, $right, $bottom - $radius, $colour);

        $diameter = $radius * 2;

        imagefilledellipse($canvas, $left + $radius, $top + $radius, $diameter, $diameter, $colour);
        imagefilledellipse($canvas, $right - $radius, $top + $radius, $diameter, $diameter, $colour);
        imagefilledellipse($canvas, $left + $radius, $bottom - $radius, $diameter, $diameter, $colour);
        imagefilledellipse($canvas, $right - $radius, $bottom - $radius, $diameter, $diameter, $colour);
    }

    /**
     * Draw a picture inside a box without stretching it: scaled to fit, then
     * centred on whatever space is left over.
     *
     * @param array{path:string,width:int,height:int} $image
     */
    /**
     * Operation photos: the first shot large across the top, the other two side
     * by side under it. Every shot sits in a framed box of fixed size with its
     * title ("Newspaper Shot", "Long Shot", "Close Shot") in a strip above it,
     * and is fitted and centred inside the box, so tall phone screenshots and
     * wide photos line up the same on every slide.
     */
    private function pptTitledPhotos(\PhpOffice\PhpPresentation\Slide $slide, array $images, array $captions): void
    {
        $x = self::PPT_PIC_X;
        $w = self::PPT_PIC_W;
        $y = self::PPT_CONTENT_Y;
        $bottom = self::PPT_CONTENT_Y + self::PPT_CONTENT_H;
        $capH = 22;
        $gap = 10;
        $count = min(3, count($images));

        $boxes = match ($count) {
            1 => [[$x, $y, $w, $bottom - $y]],
            2 => [[$x, $y, (int) floor(($w - $gap) / 2), $bottom - $y],
                  [$x + (int) floor(($w - $gap) / 2) + $gap, $y, (int) floor(($w - $gap) / 2), $bottom - $y]],
            default => (function () use ($x, $y, $w, $bottom, $gap) {
                $topH = (int) round(($bottom - $y - $gap) * 0.56);
                $half = (int) floor(($w - $gap) / 2);
                $row2 = $y + $topH + $gap;

                return [[$x, $y, $w, $topH], [$x, $row2, $half, $bottom - $row2], [$x + $half + $gap, $row2, $half, $bottom - $row2]];
            })(),
        };

        foreach (array_slice(array_values($images), 0, $count) as $i => $image) {
            [$bx, $by, $bw, $bh] = $boxes[$i];

            // Title strip.
            $cap = $slide->createRichTextShape()->setOffsetX($bx)->setOffsetY($by)->setWidth($bw)->setHeight($capH);
            $cap->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FF1E293B'));
            $cap->setInsetLeft(8)->setInsetTop(3)->setInsetBottom(2);
            $cap->getActiveParagraph()->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $cap->createTextRun(mb_strtoupper((string) ($captions[$i] ?? ('Photo ' . ($i + 1)))))
                ->getFont()->setSize(10)->setBold(true)->setColor(new Color('FFFFFFFF'));

            // Frame, then the photo fitted and centred inside it.
            $frame = $slide->createRichTextShape()->setOffsetX($bx)->setOffsetY($by + $capH)->setWidth($bw)->setHeight($bh - $capH);
            $frame->getFill()->setFillType(Fill::FILL_SOLID)->setStartColor(new Color('FFF1F5F9'));
            $frame->getBorder()->setLineStyle(\PhpOffice\PhpPresentation\Style\Border::LINE_SINGLE)
                ->setLineWidth(1)->setColor(new Color('FFCBD5E1'));

            $pad = 6;
            $this->pptPlaceImage($slide, $image, $bx + $pad, $by + $capH + $pad, $bw - 2 * $pad, $bh - $capH - 2 * $pad);
        }
    }

    private function pptPlaceImage(
        \PhpOffice\PhpPresentation\Slide $slide,
        array $image,
        int $boxX,
        int $boxY,
        int $boxWidth,
        int $boxHeight
    ): void {
        $scale = min($boxWidth / $image['width'], $boxHeight / $image['height']);

        $drawWidth  = max(1, (int) round($image['width'] * $scale));
        $drawHeight = max(1, (int) round($image['height'] * $scale));

        try {
            $slide->createDrawingShape()
                ->setPath($image['path'])
                ->setResizeProportional(false)
                ->setWidth($drawWidth)
                ->setHeight($drawHeight)
                ->setOffsetX($boxX + (int) round(($boxWidth - $drawWidth) / 2))
                ->setOffsetY($boxY + (int) round(($boxHeight - $drawHeight) / 2));
        } catch (\Throwable $e) {
            // A single unreadable picture must not cost the whole deck.
            Log::warning('Campaign PPT: could not place image', [
                'path'    => $image['path'],
                'message' => $e->getMessage(),
            ]);
        }
    }
}
