<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Superadm\LoginController;
use App\Http\Controllers\Superadm\DashboardController;
use App\Http\Controllers\Superadm\MediaUtilisationReportController;
use App\Http\Controllers\Superadm\RevenueReportController;
use App\Http\Controllers\Superadm\RevenueGraphController;
use App\Http\Controllers\Superadm\Master\VendorController;
use App\Http\Controllers\Superadm\Master\IlluminationController;
use App\Http\Controllers\Superadm\Master\AreaTypeController;
use App\Http\Controllers\Superadm\Master\LandmarkController;
use App\Http\Controllers\Superadm\Master\HighwayController;
use App\Http\Controllers\Superadm\Master\CategoryController;
use App\Http\Controllers\Superadm\Master\AreaController;
use App\Http\Controllers\Superadm\Master\CityController;
use App\Http\Controllers\Superadm\Master\RadiusController;
use App\Http\Controllers\Superadm\MediaManagementController;
use App\Http\Controllers\Superadm\MediaImportExportController;
use App\Http\Controllers\Superadm\ChangePasswordController;
use App\Http\Controllers\Website\CartController;
use App\Http\Controllers\Website\CheckoutController;
use App\Http\Controllers\Superadm\HomeSliderController;
// website
use App\Http\Controllers\Website\HomeController;
use App\Http\Controllers\Website\AuthController;
use App\Http\Controllers\Website\CampaignController;
use App\Http\Controllers\Website\ContactController;
use App\Http\Controllers\Superadm\WebsiteUserController;
use App\Http\Controllers\Superadm\ContactUsController;
use App\Http\Controllers\Superadm\UserPaymentController;
use App\Http\Controllers\Website\GoogleAuthController;
use App\Http\Controllers\Website\SharedLinkController;
use App\Http\Controllers\Website\MediaInsightsController;
use App\Http\Controllers\Superadm\InsightsUsageController;
use App\Http\Controllers\Website\SearchSessionController;
use App\Http\Controllers\Website\RequirementController;
use App\Http\Controllers\Superadm\PortalAccessController;
use App\Http\Controllers\Superadm\MediaRequirementController;
use App\Http\Controllers\Superadm\SearchAccessController;
use App\Http\Controllers\Website\PaymentHistoryController;
use App\Http\Controllers\Website\ProfileController;
use App\Http\Controllers\Superadm\CampaingController;
use App\Http\Controllers\Superadm\HordingBookController;
use App\Http\Controllers\Superadm\AdminNotificationController;
use App\Http\Controllers\Common\LocationController;
use App\Http\Controllers\Website\ExploreController;

Route::get('/clear-cache', function () {
    Artisan::call('optimize:clear');
    Artisan::call('config:clear');
    Artisan::call('cache:clear');
    Artisan::call('view:clear');

    return "<h3> All caches cleared successfully!</h3>";
})->middleware(['SuperAdmin'])->name('clear.cache');

Route::get('/test', function () {
    return 'API WORKING';
});

Route::post('/payment/webhook/razorpay', [CheckoutController::class, 'razorpayWebhook']);
// Route::any('/payment/webhook/razorpay', [CheckoutController::class, 'razorpayWebhook']);


Route::get('login', [LoginController::class, 'loginsuper'])->name('login');
Route::post('superlogin', [LoginController::class, 'validateSuperLogin'])->name('superlogin');

/* ============================================
   PUBLIC AJAX - NO MIDDLEWARE REQUIRED
=============================================== */
Route::get('/ajax/get-states', [LocationController::class, 'getStates'])->name('ajax.states');
Route::post('/ajax/get-districts', [LocationController::class, 'getDistricts'])->name('ajax.districts');
Route::post('/ajax/get-cities', [LocationController::class, 'getCities'])->name('ajax.cities');
Route::post('/ajax/get-areas', [LocationController::class, 'getAreas'])->name('ajax.areas');

Route::group(['middleware' => ['SuperAdmin']], function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/admin/change-password', [ChangePasswordController::class, 'index'])->name('admin.change-password');
    Route::post('/admin/update-password', [ChangePasswordController::class, 'updatePassword'])->name('admin.update-password');
    Route::post('/admin/notifications/mark-read', [DashboardController::class, 'markNotificationsRead'])
        ->name('admin.notifications.markRead');

    /* AREA MANAGEMENT */
    Route::prefix('area')->group(function () {
        Route::get('list', [AreaController::class, 'index'])->name('area.list');
        Route::get('add', [AreaController::class, 'create'])->name('area.create');
        Route::post('add', [AreaController::class, 'store'])->name('area.store');
        Route::get('edit/{encodedId}', [AreaController::class, 'edit'])->name('area.edit');
        Route::post('update/{encodedId}', [AreaController::class, 'update'])->name('area.update');
        Route::post('delete', [AreaController::class, 'delete'])->name('area.delete');
        Route::post('update-status', [AreaController::class, 'updateStatus'])->name('area.updatestatus');
        Route::get('/area/view/{id}', [AreaController::class, 'view'])->name('area.view');
    });
    /* CITY MANAGEMENT */
    Route::prefix('city')->group(function () {
        Route::get('list', [CityController::class, 'index'])->name('city.list');
        Route::get('add', [CityController::class, 'create'])->name('city.create');
        Route::post('add', [CityController::class, 'store'])->name('city.store');
        Route::get('edit/{encodedId}', [CityController::class, 'edit'])->name('city.edit');
        Route::post('update/{encodedId}', [CityController::class, 'update'])->name('city.update');
        Route::post('delete', [CityController::class, 'delete'])->name('city.delete');
        Route::post('update-status', [CityController::class, 'updateStatus'])->name('city.updatestatus');
    });
    /* CATEGORY MANAGEMENT */
    Route::prefix('category')->group(function () {
        Route::get('list', [CategoryController::class, 'index'])->name('category.list');
        Route::get('add', [CategoryController::class, 'create'])->name('category.create');
        Route::post('add', [CategoryController::class, 'store'])->name('category.store');
        Route::get('edit/{encodedId}', [CategoryController::class, 'edit'])->name('category.edit');
        Route::post('update/{encodedId}', [CategoryController::class, 'update'])->name('category.update');
        Route::post('delete', [CategoryController::class, 'delete'])->name('category.delete');
        Route::post('update-status', [CategoryController::class, 'updateStatus'])->name('category.updatestatus');
    });
    Route::prefix('media')->group(function () {
        Route::get('list', [MediaManagementController::class, 'index'])->name('media.list');
        Route::get('add', [MediaManagementController::class, 'create'])->name('media.create');
        Route::post('add', [MediaManagementController::class, 'store'])->name('media.store');
        Route::get('edit/{encodedId}', [MediaManagementController::class, 'edit'])->name('media.edit');
        Route::post('update/{encodedId}', [MediaManagementController::class, 'update'])->name('media.update');
        Route::post('delete', [MediaManagementController::class, 'delete'])->name('media.delete');
        Route::post('status', [MediaManagementController::class, 'updateStatus'])->name('media.status');
        Route::post('availability', [MediaManagementController::class, 'updateAvailability'])->name('media.availability');
        Route::get('view/{encodedId}', [MediaManagementController::class, 'view'])->name('media.view');
        Route::post('image/delete', [MediaManagementController::class, 'deleteImage'])->name('media.image.delete');
        Route::post('image/upload', [MediaManagementController::class, 'uploadImage'])->name('media.image.upload');
        Route::get('view-details/{encodedId}', [MediaManagementController::class, 'viewDetails'])->name('media.viewdetails');
        /* AI INSIGHTS MODAL — calculated values, manual values (shown on the website) and value history */
        Route::get('{encodedId}/insight-values', [\App\Http\Controllers\InsightValuesController::class, 'adminShow'])->name('media.insight-values');
        Route::post('{encodedId}/insight-values', [\App\Http\Controllers\InsightValuesController::class, 'adminSave'])->middleware('throttle:30,1')->name('media.insight-values.save');

        /* NEARBY-PLACES API USAGE — Geoapify / SerpApi credits vs budget, coverage, log */
        Route::get('insights-usage', [InsightsUsageController::class, 'index'])->name('media.insights.usage');
        /* API REQUEST MANAGER — switches, daily limits and "run now" for Geoapify / TomTom */
        Route::post('insights-usage/settings', [InsightsUsageController::class, 'save'])->name('media.insights.usage.save');
        Route::post('insights-usage/run-places', [InsightsUsageController::class, 'runPlaces'])->middleware('throttle:10,1')->name('media.insights.usage.run-places');
        Route::post('insights-usage/run-traffic', [InsightsUsageController::class, 'runTraffic'])->middleware('throttle:10,1')->name('media.insights.usage.run-traffic');
        Route::post('insights-usage/run-one', [InsightsUsageController::class, 'runOne'])->middleware('throttle:20,1')->name('media.insights.usage.run-one');
        /* DISTRICT LANDMARKS — which districts the daily run fetches, and "Fetch now" in the background */
        Route::post('insights-usage/districts', [InsightsUsageController::class, 'saveDistricts'])->name('media.insights.usage.districts');
        Route::get('insights-usage/districts/status', [InsightsUsageController::class, 'districtStatus'])->name('media.insights.usage.districts.status');
        Route::post('insights-usage/districts/{id}/fetch', [InsightsUsageController::class, 'fetchDistrict'])->whereNumber('id')->middleware('throttle:10,1')->name('media.insights.usage.districts.fetch');
        Route::post('insights-usage/clear-pause', [InsightsUsageController::class, 'clearPause'])->name('media.insights.usage.clear-pause');

        /* BULK DATA UPLOAD — IMPORT & EXPORT */
        Route::get('import-export', [MediaImportExportController::class, 'index'])->name('media.import-export');
        Route::get('import/template/{category?}', [MediaImportExportController::class, 'template'])->name('media.import.template');
        Route::post('import/preview', [MediaImportExportController::class, 'preview'])->name('media.import.preview');
        Route::post('import/publish', [MediaImportExportController::class, 'publish'])->name('media.import.publish');
        Route::post('import/discard', [MediaImportExportController::class, 'discard'])->name('media.import.discard');
        Route::get('import/error-log/{token}', [MediaImportExportController::class, 'errorLog'])->name('media.import.errorlog');
        Route::match(['get', 'post'], 'export', [MediaImportExportController::class, 'export'])->name('media.export');
        Route::get('export/records', [MediaImportExportController::class, 'records'])->name('media.export.records');
    });
    /* MEDIA AJAX (LOCATION HELPERS) */
    Route::get('get-states', [MediaManagementController::class, 'getStates']);
    Route::get('get-districts/{stateId}', [MediaManagementController::class, 'getDistricts']);
    // Route::get('get-cities/{districtId}', [MediaManagementController::class, 'getCities']);
    Route::get('get-areas/{cityId}', [MediaManagementController::class, 'getAreas']);
    Route::get('get-all-areas', [MediaManagementController::class, 'getAllAreas']);
    Route::get('get-area-parents/{areaId}', [MediaManagementController::class, 'getAreaParents']);

    Route::get('get-cities/{districtId}', [MediaManagementController::class, 'getCities'])
        ->name('media.getCities');

    Route::prefix('website-user')->group(function () {
        Route::get('list', [WebsiteUserController::class, 'index'])->name('website-user.list');
        Route::post('delete', [WebsiteUserController::class, 'delete'])->name('website-user.delete');
        Route::post('toggle-status', [WebsiteUserController::class, 'toggleStatus'])->name('website-user.toggle-status');
        Route::post('view', [WebsiteUserController::class, 'view'])->name('website-user.view');
    });
    /* Requirements sent in through "Share your requirement". */
    Route::prefix('requirements')->group(function () {
        Route::get('list', [MediaRequirementController::class, 'index'])->name('requirements.list');
        Route::get('view/{id}', [MediaRequirementController::class, 'viewDetails'])->name('requirements.view');
        Route::post('status', [MediaRequirementController::class, 'updateStatus'])->name('requirements.status');
        Route::post('delete', [MediaRequirementController::class, 'delete'])->name('requirements.delete');
    });

    /* How long a visitor and a signed-in user may search for. */
    /* Who has used their search trial, and granting another. */
    Route::prefix('search-access')->group(function () {
        Route::get('users', [SearchAccessController::class, 'index'])->name('search-access.users');
        Route::get('history/{id}', [SearchAccessController::class, 'history'])->name('search-access.history');
        Route::post('grant', [SearchAccessController::class, 'grant'])->name('search-access.grant');
        Route::post('revoke', [SearchAccessController::class, 'revoke'])->name('search-access.revoke');
    });

    Route::prefix('settings')->group(function () {
        Route::get('portal-access', [PortalAccessController::class, 'edit'])->name('settings.portal-access');
        Route::post('portal-access', [PortalAccessController::class, 'update'])->name('settings.portal-access.update');
    });

    Route::prefix('contact-us')->group(function () {
        Route::get('list', [ContactUsController::class, 'index'])->name('contact-us.list');
        Route::post('delete', [ContactUsController::class, 'delete'])->name('contact-us.delete');
    });
    Route::prefix('user-payment')->group(function () {
        Route::get('list', [UserPaymentController::class, 'index'])->name('user-payment.list');
        Route::get('details/{orderId}', [UserPaymentController::class, 'details'])->name('user-payment.details');
    });

    Route::get('admin-campaing/export-excel/{campaignId}', [CampaingController::class, 'exportExcel'])->name('admin.campaign.export.excel');

    Route::get(
        'admin-campaing/export-ppt/{campaignId}',
        [CampaingController::class, 'exportPpt']
    )->name('admin.campaign.export.ppt');


    Route::prefix('admin-campaing')->group(function () {
        Route::get('list', [CampaingController::class, 'index'])->name('admin-campaing.list');
        Route::post('delete', [CampaingController::class, 'delete'])->name('admin-campaing.delete');
        Route::get('/details/{campaignId}/{userId}', [CampaingController::class, 'details'])
            ->name('admin.campaign.details');

        Route::post('admin-campaing/book', [CampaingController::class, 'book'])
            ->name('admin.campaign.book');
    });

    Route::get('superadm/contact-us/view/{id}', [ContactUsController::class, 'viewDetails'])->name('contact-us.view');

    /* ================= HOME SLIDER ================= */
    Route::prefix('home-slider')->group(function () {

        Route::get('list', [HomeSliderController::class, 'index'])
            ->name('homeslider.list');

        Route::get('add', [HomeSliderController::class, 'create'])
            ->name('homeslider.create');

        Route::post('add', [HomeSliderController::class, 'store'])
            ->name('homeslider.store');

        Route::post('delete', [HomeSliderController::class, 'delete'])
            ->name('homeslider.delete');

        Route::get('edit/{id}', [HomeSliderController::class, 'edit'])
            ->name('homeslider.edit');

        Route::post('update/{id}', [HomeSliderController::class, 'update'])
            ->name('homeslider.update');

        Route::post('update-status', [HomeSliderController::class, 'toggleStatus'])->name('homeslider.status');
    });

    // Radius Master
    Route::get('radius/list', [RadiusController::class, 'index'])->name('radius.list');
    Route::get('radius/create', [RadiusController::class, 'create'])->name('radius.create');
    Route::post('radius/save', [RadiusController::class, 'save'])->name('radius.save');
    Route::get('radius/edit/{encodedId}', [RadiusController::class, 'edit'])->name('radius.edit');
    Route::post('radius/update/{encodedId}', [RadiusController::class, 'update'])->name('radius.update');
    Route::post('radius/delete', [RadiusController::class, 'delete'])->name('radius.delete');
    Route::post('radius/update-status', [RadiusController::class, 'updateStatus'])->name('radius.updatestatus');
    Route::prefix('admin-booking')->group(function () {
        Route::get('/', [HordingBookController::class, 'index'])->name('admin-booking.index');
        Route::post('/search', [HordingBookController::class, 'search'])->name('admin-booking.search');
        Route::get('/admin-media-details/{mediaId}', [HordingBookController::class, 'getMediaDetailsAdmin'])->name('admin-booking.admin-media-details');
        Route::post('/admin-booking/book-media', [HordingBookController::class, 'bookMedia'])->name('admin.booking.store');
        Route::get('reports/media-utilisation', [MediaUtilisationReportController::class, 'index'])->name('reports.media.utilisation');
        Route::get('reports/media-utilisation/export/excel', [MediaUtilisationReportController::class, 'exportExcel'])->name('reports.media.utilisation.export.excel');
        Route::get('reports/media-utilisation/export/pdf', [MediaUtilisationReportController::class, 'exportPdf'])->name('reports.media.utilisation.export.pdf');
        Route::get('reports/media-utilisation/check-export', [MediaUtilisationReportController::class, 'checkExportData'])->name('reports.media.utilisation.check-export');
        Route::prefix('reports/revenue')->name('reports.revenue.')->group(function () {
            Route::get('/', [RevenueReportController::class, 'index'])->name('index');
            Route::get('/export-excel', [RevenueReportController::class, 'exportExcel'])->name('export.excel');
            Route::get('/export-pdf', [RevenueReportController::class, 'exportPdf'])->name('export.pdf');
        });
        Route::get('reports/revenue/export/excel', [RevenueReportController::class, 'exportExcel'])->name('reports.revenue.export.excel');
        Route::get('reports/revenue/export/pdf', [RevenueReportController::class, 'exportPdf'])->name('reports.revenue.export.pdf');
        Route::get('reports/revenue/check-export', [RevenueReportController::class, 'checkExportData'])->name('reports.revenue.check-export');
        Route::get('reports/revenue/month-details', [RevenueReportController::class, 'monthDetails'])->name('reports.revenue.month.details');
        Route::get('reports/revenue/user-details', [RevenueReportController::class, 'userDetails'])->name('reports.revenue.user.details');
        Route::get('reports/revenue-graph', [RevenueGraphController::class, 'index'])->name('reports.revenue.graph');
        Route::post('/admin-booking/list-booking', [HordingBookController::class, 'bookingList'])->name('admin.booking.list-booking');
        Route::get('/admin-booking/list-booking', [HordingBookController::class, 'bookingList'])->name('admin.booking.list-booking');
        Route::get('booking-details/{orderId}', [HordingBookController::class, 'bookingDetailsList'])->name('admin-booking.booking-details');
    });
    Route::prefix('vendor')->group(function () {
        Route::get('list', [VendorController::class, 'index'])->name('vendor.list');
        Route::get('add', [VendorController::class, 'create'])->name('vendor.create');
        Route::post('add', [VendorController::class, 'store'])->name('vendor.store');
        Route::get('edit/{encodedId}', [VendorController::class, 'edit'])->name('vendor.edit');
        Route::post('update/{encodedId}', [VendorController::class, 'update'])->name('vendor.update');
        Route::post('delete', [VendorController::class, 'delete'])->name('vendor.delete');
        Route::post('update-status', [VendorController::class, 'updateStatus'])->name('vendor.updatestatus');
    });
    Route::get('vendor/export-excel', [VendorController::class, 'exportExcel'])->name('vendor.export.excel');
    Route::prefix('illumination')->group(function () {
        Route::get('list', [IlluminationController::class, 'index'])->name('illumination.list');
        Route::get('add', [IlluminationController::class, 'create'])->name('illumination.create');
        Route::post('add', [IlluminationController::class, 'store'])->name('illumination.store');
        Route::get('edit/{encodedId}', [IlluminationController::class, 'edit'])->name('illumination.edit');
        Route::post('update/{encodedId}', [IlluminationController::class, 'update'])->name('illumination.update');
        Route::post('delete', [IlluminationController::class, 'delete'])->name('illumination.delete');
        Route::post('update-status', [IlluminationController::class, 'updateStatus'])->name('illumination.updatestatus');
    });

    Route::prefix('areatype')->group(function () {
        Route::get('list', [AreaTypeController::class, 'index'])->name('areatype.list');
        Route::get('add', [AreaTypeController::class, 'create'])->name('areatype.create');
        Route::post('add', [AreaTypeController::class, 'store'])->name('areatype.store');
        Route::get('edit/{encodedId}', [AreaTypeController::class, 'edit'])->name('areatype.edit');
        Route::post('update/{encodedId}', [AreaTypeController::class, 'update'])->name('areatype.update');
        Route::post('delete', [AreaTypeController::class, 'delete'])->name('areatype.delete');
        Route::post('update-status', [AreaTypeController::class, 'updateStatus'])->name('areatype.updatestatus');
    });

    /* HIGHWAY MASTER */
    Route::prefix('highway')->group(function () {
        Route::get('list', [HighwayController::class, 'index'])->name('highway.list');
        Route::get('add', [HighwayController::class, 'create'])->name('highway.create');
        Route::post('add', [HighwayController::class, 'store'])->name('highway.store');
        Route::get('edit/{encodedId}', [HighwayController::class, 'edit'])->name('highway.edit');
        Route::post('update/{encodedId}', [HighwayController::class, 'update'])->name('highway.update');
        Route::post('delete', [HighwayController::class, 'delete'])->name('highway.delete');
        Route::post('update-status', [HighwayController::class, 'updateStatus'])->name('highway.updatestatus');
    });

    /* LANDMARK MASTER */
    Route::prefix('landmark')->group(function () {
        Route::get('list', [LandmarkController::class, 'index'])->name('landmark.list');
        Route::get('add', [LandmarkController::class, 'create'])->name('landmark.create');
        Route::post('add', [LandmarkController::class, 'store'])->name('landmark.store');
        Route::get('edit/{encodedId}', [LandmarkController::class, 'edit'])->name('landmark.edit');
        Route::post('update/{encodedId}', [LandmarkController::class, 'update'])->name('landmark.update');
        Route::post('delete', [LandmarkController::class, 'delete'])->name('landmark.delete');
        Route::post('update-status', [LandmarkController::class, 'updateStatus'])->name('landmark.updatestatus');
    });

    Route::get(
        'media/next-code',
        [MediaManagementController::class, 'getNextMediaCode']
    )->name('media.next.code');
    // Route::get('media/next-code/{vendorId}', [MediaManagementController::class, 'getNextMediaCode'])->name('media.next.code');
    Route::get('admin/logout', [LoginController::class, 'logOut'])->name('admin.logout');


    Route::get('notifications', [AdminNotificationController::class, 'index'])->name('admin.notifications');
    Route::get('notifications/read-all', [AdminNotificationController::class, 'markAllRead'])->name('admin.notifications.readAll');
    Route::get('notifications/data', [AdminNotificationController::class, 'getData'])
        ->name('admin.notifications.data');
    Route::get('notifications/read/{id}', [AdminNotificationController::class, 'read'])
        ->name('admin.notifications.read');

    Route::get('notifications/count', [AdminNotificationController::class, 'count'])
        ->name('admin.notifications.count');
});

// Website Rotes
Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google.redirect');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');
Route::get('/', [HomeController::class, 'index'])->name('website.home');
/* The browse-everything routes.
   - shared.link.visitor  keeps a client holding a shared shortlist out of the
                          full inventory.
   - search.access        enforces the timed preview / search window. Neither
                          touches the controllers, which are unchanged. */
Route::get('/search', [HomeController::class, 'searchView'])
    ->middleware(['shared.link.visitor', 'search.access'])->name('website.search.view');
Route::post('/search', [HomeController::class, 'search'])
    ->middleware(['shared.link.visitor', 'search.access'])->name('website.search');

/* ============ SHAREABLE HOARDING SHORTLISTS ============
   The team ticks hoardings on /search and generates a link; the client opens
   it and sees only those. Generating is admin-gated inside the controller
   (the admin session is `user_id`, not a guard, so it cannot use auth:*).
   Viewing is deliberately public — the token IS the credential. */
Route::post('/shared-links', [SharedLinkController::class, 'store'])->name('shared.link.store');
Route::post('/shared-links/export/{format}', [SharedLinkController::class, 'export'])
    ->whereIn('format', ['ppt', 'excel'])
    ->name('shared.link.export');
/* GET renders the shortlist; POST is the same page with the client's filters
   applied. One action either way — the filter card can only narrow the ids on
   the token, so there is nothing for a second endpoint to guard. */
Route::match(['get', 'post'], '/shared/{token}', [SharedLinkController::class, 'show'])
    ->name('shared.link.show');

/* ============ MEDIA LOCATION INSIGHTS ============
   GET  loads the insights panel into the media details page by AJAX. The
        first view of a hoarding with no nearby places fetches them once
        (within the credit budget); later views read MySQL only.
   POST "Refresh Insights": admin-gated inside the controller like shared
        links (site admin mode or the admin panel), POST so CSRF applies, and
        throttled — it is the only web path that can spend API credits. */
Route::get('/media-details/{encodedId}/insights', [MediaInsightsController::class, 'show'])
    ->middleware('throttle:60,1')->name('media.insights.show');
Route::post('/media-details/{encodedId}/insights/refresh', [MediaInsightsController::class, 'refresh'])
    ->middleware('throttle:6,1')->name('media.insights.refresh');
/* Stored TomTom Traffic Flow as JSON — reads MySQL only, never calls TomTom
   (refresh:hoarding-traffic keeps it up to date every 15 days). */
Route::get('/media-details/{encodedId}/traffic', [MediaInsightsController::class, 'traffic'])
    ->middleware('throttle:60,1')->name('media.traffic.show');

/* ============ NEW MULTI-SELECT EXPLORE PAGE (Feature 4 + 5) ============ */
Route::get('/explore', [ExploreController::class, 'index'])
    ->middleware(['shared.link.visitor', 'search.access'])->name('website.explore');
Route::match(['get', 'post'], '/explore/search', [ExploreController::class, 'search'])
    ->middleware('search.access')->name('website.explore.search');
/* The filter dropdowns feed the same inventory, so they close with it. */
Route::get('/ajax/get-landmarks', [ExploreController::class, 'landmarks'])
    ->middleware('search.access')->name('ajax.landmarks');
Route::get('/ajax/get-highways', [ExploreController::class, 'highways'])
    ->middleware('search.access')->name('ajax.highways');
/* Nearby Landmark options (all towns, or the chosen one), from the saved nearby-places data. */
Route::get('/ajax/nearby-places', [\App\Http\Controllers\Website\MediaInsightsController::class, 'nearbyPlaces'])
    ->middleware('search.access')->name('ajax.nearby-places');

/* ============ SEARCH ACCESS WINDOW ============
   Status is read-only and rate limited: the countdown polls it, and there is
   deliberately no endpoint that grants time. */
Route::get('/search-session/status', [SearchSessionController::class, 'status'])
    ->middleware('throttle:60,1')->name('search.session.status');

/* Share your requirement — the way forward once a window has closed. */
Route::get('/share-requirement', [RequirementController::class, 'create'])->name('website.requirement.create');
/* A returning user's own briefs. Behind the site guard, since they are the
   user's own records. */
Route::get('/my-requirements', [RequirementController::class, 'mine'])
    ->middleware('auth:website')->name('website.requirement.mine');
Route::post('/share-requirement', [RequirementController::class, 'store'])
    ->middleware('throttle:10,1')->name('website.requirement.store');

Route::view('/about', 'website.about')->name('website.about');
Route::get('/media-details/{mediaId}', [HomeController::class, 'getMediaDetails'])->name('website.media-details');
Route::post('/website/signup', [AuthController::class, 'signup'])->name('website.signup')->middleware('throttle:10,1');
Route::post('/website/login', [AuthController::class, 'login'])->name('website.login')->middleware('throttle:10,1');
Route::get('/website/logout', [AuthController::class, 'logout'])->name('website.logout');

/* ============ FRESH CSRF TOKEN ============
   @csrf stamps the token into the HTML when a page is rendered, so a page
   left open across a login or a logout elsewhere in the browser posts a token
   the session no longer recognises and gets a 419. The modal's forms ask here
   for the current one and retry, rather than making a visitor who has just
   typed out the registration form do it again. Reading the token is not a
   capability worth guarding: it is handed to anyone who loads any page. */
Route::get('/csrf-token', fn() => response()->json(['token' => csrf_token()]))
    ->name('csrf.token');

/* ============ TEAM LOGIN FROM THE PUBLIC SITE ============
   The "Login via Admin" pane of the Account Access modal. Same credentials
   and same session key as /login, so it grants the same rights — see the
   controller's note. Throttled harder than the customer login beside it
   because a hit here is worth more. */
Route::post('/website/admin-login', [LoginController::class, 'websiteAdminLogin'])
    ->name('website.admin.login')->middleware('throttle:5,1');
Route::get('/website/admin-logout', [LoginController::class, 'websiteAdminLogout'])
    ->name('website.admin.logout');
Route::post('/website/verify-otp', [AuthController::class, 'verifyOtp'])->name('website.verify.otp')->middleware('throttle:5,1');
Route::post('/website/resend-otp', [AuthController::class, 'resendOtp'])->name('website.resend.otp')->middleware('throttle:3,1');




Route::middleware(['auth:website', 'web', 'check.website.user'])->group(function () {

    Route::prefix('user/dashboard')->group(function () {
        Route::get('/', function () {
            return view('website.dashboard.index');
        })->name('dashboard.home');

        Route::get('/profile', function () {
            return view('website.dashboard.profile');
        })->name('dashboard.profile');
    });

    Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
    Route::get('/cart/add/{mediaId}', [CartController::class, 'add'])->name('cart.add');
    Route::post('/cart/update', [CartController::class, 'update'])->name('cart.update');
    Route::get('/cart/remove/{mediaId}', [CartController::class, 'remove'])->name('cart.remove');
    Route::post('cart/add-with-date', [CartController::class, 'addWithDate'])->name('cart.add.with.date')->middleware('auth:website');
    Route::post('/cart/update-dates', [CartController::class, 'updateDates'])->name('cart.update.dates')->middleware('auth:website');
    Route::get('/cart/booked-dates/{mediaId}', [CartController::class, 'getBookedDates'])->name('cart.booked.dates');

    Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
    Route::post('/checkout/create-order', [CheckoutController::class, 'placeOrder'])->name('checkout.create');
    Route::post('/checkout/pay', [CheckoutController::class, 'pay'])->name('checkout.pay');
    Route::post('/payment/success', [CheckoutController::class, 'success'])->name('payment.success');
    // Route::post('/payment/webhook/razorpay', [CheckoutController::class, 'razorpayWebhook']);

    Route::post('/campaign/store', [CampaignController::class, 'store'])->name('campaign.store');
    Route::get('/campaign-list', [CampaignController::class, 'getCampaignList'])->name('campaign.list');
    Route::get('/campaign-export-excel/{campaignId}', [CampaignController::class, 'exportExcel'])->name('campaign.export.excel');
    Route::get('/campaign-export-ppt/{campaignId}', [CampaignController::class, 'exportPpt'])->name('campaign.export.ppt');
    Route::post('/checkout/campaign/{campaignId}', [CheckoutController::class, 'placeCampaignOrder'])->name('checkout.campaign');
    Route::get('/campaign/details/{cart_item_id}', [CampaignController::class, 'viewDetails'])->name('campaign.details');
    Route::get('/payment-history', [PaymentHistoryController::class, 'paymentHistory'])->name('campaign.payment.history');
    Route::get('/campaign-invoice-payments', [PaymentHistoryController::class, 'invoicePayments'])->name('campaign.invoice.payments')->middleware('auth:website');
    Route::get('/campaign-invoice/{orderId}', [PaymentHistoryController::class, 'viewInvoice'])->name('campaign.invoice.view');

    Route::post('/campaign/store', [CampaignController::class, 'store'])->name('campaign.store');

    // ================= CAMPAIGN LISTS =================
    Route::get('/campaigns/open',   [CampaignController::class, 'openCampaigns'])
        ->name('campaigns.open');

    Route::get('/campaigns/booked', [CampaignController::class, 'bookedCampaigns'])
        ->name('campaigns.booked');

    Route::get('/campaigns/past',   [CampaignController::class, 'pastCampaigns'])
        ->name('campaigns.past');

    Route::get('/campaign-export-excel/{campaignId}', [CampaignController::class, 'exportExcel'])->name('campaign.export.excel');
    Route::get('/campaign-export-ppt/{campaignId}', [CampaignController::class, 'exportPpt'])->name('campaign.export.ppt');
    Route::post('/checkout/campaign/{campaignId}', [CheckoutController::class, 'placeCampaignOrder'])->name('checkout.campaign');
    Route::get('/campaign/details/{cart_item_id}', [CampaignController::class, 'viewDetails'])->name('campaign.details');
    Route::get('/payment-history', [PaymentHistoryController::class, 'paymentHistory'])->name('campaign.payment.history');
    Route::get('/campaign-invoice-payments', [PaymentHistoryController::class, 'invoicePayments'])->name('campaign.invoice.payments')->middleware('auth:website');
    Route::get('/campaign-invoice/{orderId}', [PaymentHistoryController::class, 'viewInvoice'])->name('campaign.invoice.view');
    Route::get('invoice/download/{id}', [PaymentHistoryController::class, 'downloadInvoice'])->name('invoice.download');

    // Profile routes
    Route::prefix('profile')->name('website.profile.')->group(function () {
        Route::get('/',               [ProfileController::class, 'view'])               ->name('view');
        Route::get('/edit',           [ProfileController::class, 'edit'])               ->name('edit');
        Route::post('/update',        [ProfileController::class, 'update'])             ->name('update');
        Route::get('/change-password',[ProfileController::class, 'showChangePassword'])->name('change-password');
        Route::post('/change-password',[ProfileController::class, 'changePassword'])   ->name('change-password.post');
    });
});
Route::get('/contact-us', [ContactController::class, 'create'])->name('contact.create');
Route::post('/contact-us', [ContactController::class, 'store'])->name('contact.store');

// Route::get('/{any}', function () {
//     return view('app');
// })->where('any', '^(?!api).*$');

// Vendor Inventory Management: vendor panel, its admin screens and the public
// vendor showcase (/{vendorSlug}). Must stay the LAST include in this file.
require __DIR__ . '/vendor.php';
