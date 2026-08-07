<?php

/*
|--------------------------------------------------------------------------
| Tenant API Routes (/api/v1/*)
|--------------------------------------------------------------------------
|
| Conventions (see docs/20-architecture/api_conventions.md):
|   - Envelope: { data, meta, error }  via App\Support\Api\ApiResponse
|     (This said `{ success, data, meta, errors }` for a long time and was never
|      true. ApiResponse::success emits exactly `{data, meta, error}` — no
|      `success` key, singular `error` — and that is what the mobile client
|      parses. CLAUDE.md still carries the old claim; fix it there too.)
|   - Auth: Laravel Sanctum bearer tokens (`Authorization: Bearer <token>`)
|   - Locale: ?lang=en|ne is canonical and still wins. Resolve it with
|             App\Support\I18n\ApiLocale::resolve($request) — never by
|             hand, and never via $request->input('lang') (that reads the
|             BODY too). It falls back to the `Accept-Language` header when
|             no ?lang= is present, because the mobile app sends the header
|             on every request but omits ?lang= on some (which silently
|             served English to Nepali users). Publicly cacheable responses
|             must therefore carry `Vary: Accept-Language` — the
|             `cache.public` middleware does this for you.
|   - Pagination: cursor-based; meta.cursors.{next,prev}
|
*/

use App\Http\Controllers\Api\V1\Activities\ActivityCategoryController;
use App\Http\Controllers\Api\V1\Activities\ActivityController;
use App\Http\Controllers\Api\V1\AdBanner\AdBannerController;
use App\Http\Controllers\Api\V1\Adr\AdrAttachmentController;
use App\Http\Controllers\Api\V1\Adr\AdrEligibilityController;
use App\Http\Controllers\Api\V1\Adr\AdrFeedbackController;
use App\Http\Controllers\Api\V1\Adr\AdrMetaController;
use App\Http\Controllers\Api\V1\Adr\AdrReportController;
use App\Http\Controllers\Api\V1\Announcements\AnnouncementController;
use App\Http\Controllers\Api\V1\App\HomeFeedController as ApiAppHomeFeedController;
use App\Http\Controllers\Api\V1\App\SduiBootstrapController;
use App\Http\Controllers\Api\V1\App\SduiNavController;
use App\Http\Controllers\Api\V1\App\SduiScreenController;
use App\Http\Controllers\Api\V1\AppSlider\AppSliderController as ApiAppSliderController;
use App\Http\Controllers\Api\V1\Auth\GoogleAuthController as ApiGoogleAuthController;
use App\Http\Controllers\Api\V1\Auth\LoginController as ApiLoginController;
use App\Http\Controllers\Api\V1\Auth\RefreshController;
use App\Http\Controllers\Api\V1\Auth\OtpController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Auth\RegistrationController as ApiRegistrationController;
use App\Http\Controllers\Api\V1\Availability\MyAvailabilityController;
use App\Http\Controllers\Api\V1\Availability\PublicAvailabilityController;
use App\Http\Controllers\Api\V1\Banners\BannerController as ApiBannerController;
use App\Http\Controllers\Api\V1\Board\MemberController as ApiBoardMemberController;
use App\Http\Controllers\Api\V1\Board\VisionController as ApiVisionController;
use App\Http\Controllers\Api\V1\BusinessDirectory\BusinessDirectoryController;
use App\Http\Controllers\Api\V1\BusinessDirectory\MyBusinessListingController;
use App\Http\Controllers\Api\V1\BusinessDirectory\NearbyBusinessController;
use App\Http\Controllers\Api\V1\Certificates\CertificateController as ApiCertificateController;
use App\Http\Controllers\Api\V1\Chat\BlockController as ApiChatBlockController;
use App\Http\Controllers\Api\V1\Chat\ChatController as ApiChatController;
use App\Http\Controllers\Api\V1\Chat\ChatMessageController as ApiChatMessageController;
use App\Http\Controllers\Api\V1\Chat\ChatReadController as ApiChatReadController;
use App\Http\Controllers\Api\V1\Chat\ChatReportController as ApiChatReportController;
use App\Http\Controllers\Api\V1\Chat\ChatUnreadController as ApiChatUnreadController;
use App\Http\Controllers\Api\V1\Chat\EulaController as ApiChatEulaController;
use App\Http\Controllers\Api\V1\Downloads\DownloadController as ApiDownloadController;
use App\Http\Controllers\Api\V1\Events\EventController as ApiEventController;
use App\Http\Controllers\Api\V1\Files\FileUploadController as ApiFileUploadController;
use App\Http\Controllers\Api\V1\Founding\MemberController as ApiFoundingMemberController;
use App\Http\Controllers\Api\V1\Fundraiser\ApiFrCampaignController;
use App\Http\Controllers\Api\V1\Fundraiser\ApiFrDonationController;
use App\Http\Controllers\Api\V1\I18n\TranslationController as ApiI18nController;
use App\Http\Controllers\Api\V1\IdCards\IdCardController as ApiIdCardController;
use App\Http\Controllers\Api\V1\Legal\LegalController;
use App\Http\Controllers\Api\V1\Loans\LoanController;
use App\Http\Controllers\Api\V1\Loans\LoanInstallmentController;
use App\Http\Controllers\Api\V1\Loans\LoanPaymentController;
use App\Http\Controllers\Api\V1\LocationController as ApiLocationController;
use App\Http\Controllers\Api\V1\Me\DataRemovalController;
use App\Http\Controllers\Api\V1\Me\DeleteAccountController;
use App\Http\Controllers\Api\V1\Me\PharmacyDdaController;
use App\Http\Controllers\Api\V1\Me\PreferencesController as ApiPreferencesController;
use App\Http\Controllers\Api\V1\Me\ProfileController as ApiProfileController;
use App\Http\Controllers\Api\V1\Media\AlbumController as ApiMediaAlbumController;
use App\Http\Controllers\Api\V1\Media\TagController as ApiMediaTagController;
use App\Http\Controllers\Api\V1\Medicines\CompanyController;
use App\Http\Controllers\Api\V1\Medicines\DefinitionController;
use App\Http\Controllers\Api\V1\Medicines\GenericController;
use App\Http\Controllers\Api\V1\Medicines\Me\MyBrandController;
use App\Http\Controllers\Api\V1\Medicines\Me\MyCompanyClaimController;
use App\Http\Controllers\Api\V1\Medicines\Me\MyMedicineCapabilityController;
use App\Http\Controllers\Api\V1\Medicines\Me\MyMedicineClaimController;
use App\Http\Controllers\Api\V1\Medicines\MedicineController;
use App\Http\Controllers\Api\V1\Medicines\MedicineMetaController;
use App\Http\Controllers\Api\V1\Medicines\SupplierController;
use App\Http\Controllers\Api\V1\Members\MemberController as ApiMemberController;
use App\Http\Controllers\Api\V1\Members\MemberDirectoryController as ApiMemberDirectoryController;
use App\Http\Controllers\Api\V1\Members\RequestController as ApiMemberRequestController;
use App\Http\Controllers\Api\V1\Membership\ApplicantInvoiceController as ApiApplicantInvoiceController;
use App\Http\Controllers\Api\V1\Membership\ApplicantPaymentController as ApiApplicantPaymentController;
use App\Http\Controllers\Api\V1\Membership\DashboardController as ApiMembershipDashboardController;
use App\Http\Controllers\Api\V1\Membership\DocumentController as ApiMembershipDocumentController;
use App\Http\Controllers\Api\V1\Membership\DocumentFileController as ApiMembershipDocumentFileController;
use App\Http\Controllers\Api\V1\Membership\DocumentRequirementController as ApiDocumentRequirementController;
use App\Http\Controllers\Api\V1\Membership\MembershipApplicationController as ApiMembershipApplicationController;
use App\Http\Controllers\Api\V1\Membership\MembershipRequestController as ApiMembershipRequestControllerV2;
use App\Http\Controllers\Api\V1\Membership\MembershipTypeController as ApiMembershipTypeController;
use App\Http\Controllers\Api\V1\Membership\PricingPlanController as ApiPricingPlanController;
use App\Http\Controllers\Api\V1\Membership\RenewalController as ApiMembershipRenewalController;
use App\Http\Controllers\Api\V1\Membership\TermController as ApiMembershipTermController;
use App\Http\Controllers\Api\V1\MemberTypes\MemberTypeController as ApiMemberTypeController;
use App\Http\Controllers\Api\V1\Meta\ConfigController as ApiConfigController;
use App\Http\Controllers\Api\V1\Meta\PublicInfoController as ApiPublicInfoController;
use App\Http\Controllers\Api\V1\NcdaBusinessDirectory\MyNcdaBusinessListingController;
use App\Http\Controllers\Api\V1\NcdaBusinessDirectory\NcdaBusinessDirectoryController;
use App\Http\Controllers\Api\V1\NcdaBusinessDirectory\NearbyNcdaBusinessController;
use App\Http\Controllers\Api\V1\News\NewsController as ApiNewsController;
use App\Http\Controllers\Api\V1\Notices\NoticeController as ApiNoticeController;
use App\Http\Controllers\Api\V1\Notifications\DeviceTokenController as ApiDeviceTokenController;
use App\Http\Controllers\Api\V1\Notifications\MarkAllReadController as ApiNotificationMarkAllReadController;
use App\Http\Controllers\Api\V1\Notifications\NotificationController as ApiNotificationController;
use App\Http\Controllers\Api\V1\Notifications\PreferenceController as ApiNotificationPreferenceController;
use App\Http\Controllers\Api\V1\Notifications\ReadController as ApiNotificationReadController;
use App\Http\Controllers\Api\V1\Notifications\UnreadCountController as ApiNotificationUnreadCountController;
use App\Http\Controllers\Api\V1\Payments\EsewaController as ApiEsewaController;
use App\Http\Controllers\Api\V1\Payments\InvoiceController as ApiInvoiceController;
use App\Http\Controllers\Api\V1\Payments\InvoicePdfDownloadController;
use App\Http\Controllers\Api\V1\Payments\PaymentController as ApiPaymentController;
use App\Http\Controllers\Api\V1\Payments\PaymentMethodController as ApiPaymentMethodController;
use App\Http\Controllers\Api\V1\Payments\PaymentReceiptDownloadController;
use App\Http\Controllers\Api\V1\Payments\WebhookController as ApiPaymentWebhookController;
use App\Http\Controllers\Api\V1\PressReleases\PressReleaseController as ApiPressReleaseController;
use App\Http\Controllers\Api\V1\Prices\PriceCategoryController;
use App\Http\Controllers\Api\V1\Prices\PriceItemController;
use App\Http\Controllers\Api\V1\ProductListings\MyProductController;
use App\Http\Controllers\Api\V1\ProductListings\ProductController;
use App\Http\Controllers\Api\V1\ProductListings\ProductEnquiryController;
use App\Http\Controllers\Api\V1\Professionals\ApiMyProfessionalController;
use App\Http\Controllers\Api\V1\Professionals\ApiProfessionalCategoryController;
use App\Http\Controllers\Api\V1\Professionals\ApiProfessionalController;
use App\Http\Controllers\Api\V1\ProfileCompletionController as ApiProfileCompletionController;
use App\Http\Controllers\Api\V1\Recall\RecallNoticeController;
use App\Http\Controllers\Api\V1\Recall\RecallReportController;
use App\Http\Controllers\Api\V1\Remittance\RemittanceController;
use App\Http\Controllers\Api\V1\SavingSchemes\ApiSavingSchemeCategoryController;
use App\Http\Controllers\Api\V1\SavingSchemes\ApiSavingSchemeController;
use App\Http\Controllers\Api\V1\Site\AboutPageController;
use App\Http\Controllers\Api\V1\Site\ContactMessageController;
use App\Http\Controllers\Api\V1\Site\ContactPageController;
use App\Http\Controllers\Api\V1\Site\HomePageController;
use App\Http\Controllers\Api\V1\Site\PresidentVoiceController;
use App\Http\Controllers\Api\V1\Site\PrivacyPolicyController;
use App\Http\Controllers\Api\V1\Site\TermsPageController;
use App\Http\Controllers\Api\V1\Site\TickerController as ApiTickerController;
use App\Http\Controllers\Api\V1\Support\TicketCategoryController as ApiSupportTicketCategoryController;
use App\Http\Controllers\Api\V1\Support\TicketController as ApiSupportTicketController;
use App\Http\Controllers\Api\V1\Support\TicketMessageController as ApiSupportTicketMessageController;
use App\Http\Controllers\Api\V1\TestController;
use App\Http\Controllers\Api\V1\Training\TrainingCategoryController as ApiTrainingCategoryController;
use App\Http\Controllers\Api\V1\Training\TrainingController as ApiTrainingController;
use App\Http\Controllers\Api\V1\Training\TrainingEnrollmentController as ApiTrainingEnrollmentController;
use App\Http\Controllers\Api\V1\Voting\PollController;
use App\Http\Controllers\Api\V1\Voting\PollVoteController;
use App\Http\Controllers\Api\V2\Auth\GoogleAuthController as ApiV2GoogleAuthController;
use App\Http\Controllers\Api\V2\Auth\LoginController as ApiV2LoginController;
use App\Http\Controllers\Api\V2\Auth\OtpController as ApiV2OtpController;
use App\Http\Controllers\Api\V2\Auth\RefreshController as ApiV2RefreshController;
use App\Http\Controllers\Api\V2\Auth\RegistrationController as ApiV2RegistrationController;
use Illuminate\Support\Facades\Route;

Route::middleware('signed')->group(function (): void {
    Route::get('v1/invoices/{invoice}/pdf', InvoicePdfDownloadController::class)->name('api.v1.invoices.pdf');
    Route::get('v1/payments/{payment}/receipt/download', PaymentReceiptDownloadController::class)->name('api.v1.payments.receipt.download');

    // ID-card face images for the mobile app. These stream the rendered PNG with
    // NO bearer auth so a plain Image.network / CachedNetworkImage can load them;
    // the short-lived signature (minted by GET /api/v1/me/id-card for the owning
    // member) is the capability. Kept parallel to — never replacing — the
    // bearer-protected api.v1.id-cards.download* routes.
    Route::get('v1/id-cards/{idCardIssue}/image/front', [ApiIdCardController::class, 'imageFront'])
        ->name('api.v1.id-cards.image.front');
    Route::get('v1/id-cards/{idCardIssue}/image/back', [ApiIdCardController::class, 'imageBack'])
        ->name('api.v1.id-cards.image.back');
});

Route::prefix('v1')->group(function () {
    Route::get('test', TestController::class);

    // Public/unauthenticated payment paths — throttle on a dedicated 'payments'
    // bucket (3rd arg = cache-key prefix) so abusive replay/spam can't hammer
    // the gateway callback + webhook, and can't drain another bucket's budget.
    Route::post('payments/webhook', ApiPaymentWebhookController::class)
        ->middleware('throttle:30,1,payments')
        ->name('api.v1.payments.webhook');

    // eSewa payment gateway (verify is called by eSewa redirect, no auth)
    Route::get('payments/esewa/verify', [ApiEsewaController::class, 'verify'])
        ->middleware('throttle:30,1,payments')
        ->name('api.v1.payments.esewa.verify');

    // Auth endpoints with strict rate limiting (20 requests per minute).
    // The 3rd throttle arg is a cache-key prefix: without it this bucket would
    // share a counter with the general API group below, letting routine public
    // traffic drain the login budget and 429 legitimate sign-ins.
    Route::middleware('throttle:20,1,auth')->prefix('auth')->group(function () {
        Route::post('login', [ApiLoginController::class, 'login']);
        Route::post('otp/send', [OtpController::class, 'send']);
        Route::post('otp/verify', [OtpController::class, 'verify']);
        Route::post('register', [ApiRegistrationController::class, 'register']);
        Route::post('google', ApiGoogleAuthController::class)->name('api.v1.auth.google');
        Route::post('password/reset', [PasswordResetController::class, 'reset'])->name('api.v1.auth.password.reset');
    });

    // Mint a new access+refresh pair from a refresh token. `auth:sanctum` only
    // proves the bearer is *some* valid token; RefreshController enforces that it
    // carries the `refresh` ability, so an access token cannot refresh itself.
    // Rate-limited on the auth bucket — a stolen refresh token must not be able
    // to spin new access tokens without limit.
    Route::post('auth/refresh', RefreshController::class)
        ->middleware(['auth:sanctum', 'throttle:20,1,auth'])
        ->name('api.v1.auth.refresh');

    Route::post('auth/logout', [ApiLoginController::class, 'logout'])->middleware('auth:sanctum');

    // Standard API rate limiting (100 requests per minute) — own isolated
    // bucket via the 'api' key prefix (see the auth group note above).
    Route::middleware('throttle:100,1,api')->group(function () {
        Route::get('meta/config', ApiConfigController::class)
            ->middleware('cache.public')
            ->name('api.v1.meta.config');

        // News/Notices marquee ticker — public, no auth, no module gate
        Route::get('site/ticker', ApiTickerController::class)
            ->middleware('cache.public')
            ->name('api.v1.site.ticker');

        // Aggregated mobile home feed — one call, module/guest/member aware
        Route::get('app/home', ApiAppHomeFeedController::class)->name('api.v1.app.home');

        // SDUI composition. `app.version` makes the version gate fail CLOSED: an
        // unversioned request is a broken client, not one to be served every
        // widget regardless of whether it can draw them.
        // SDUI is authenticated-only. There is no guest home: `membership_card`
        // cannot be composed for an anonymous viewer, and the app boots straight
        // to login. `auth:sanctum` runs first so an unauthenticated request gets
        // 401 rather than a confusing 400 about a missing version header.
        Route::middleware(['auth:sanctum', 'app.version'])->group(function (): void {
            // One call after login: org + nav keywords + home payload + update
            // verdict. The contract is docs/manifest/fixture/bootstrap.json.
            Route::get('app/bootstrap', SduiBootstrapController::class)->name('api.v1.app.bootstrap');

            // Bottom-nav keywords for this tenant, ordered.
            Route::get('app/nav', SduiNavController::class)->name('api.v1.app.nav');

            // Home widget keywords + data for this tenant, ordered.
            Route::get('app/screen/{screen}', SduiScreenController::class)->name('api.v1.app.screen');
        });

        // Dynamic i18n — public, no auth, no module gate. Language registry for
        // the picker + the fully-resolved translation map per locale (ETag/304).
        Route::get('i18n', [ApiI18nController::class, 'index'])->name('api.v1.i18n.index');
        Route::get('i18n/{locale}', [ApiI18nController::class, 'show'])->name('api.v1.i18n.show');

        // All public content endpoints — gated by cms_pages module
        Route::middleware('module:cms_pages')->group(function (): void {
            Route::get('meta/public-infos', ApiPublicInfoController::class);
            Route::get('news', [ApiNewsController::class, 'index']);
            Route::get('news/categories', [ApiNewsController::class, 'categories']);
            Route::get('news/categories/{newsCategory:slug}/news', [ApiNewsController::class, 'byCategory']);
            Route::get('news/latest', [ApiNewsController::class, 'latest']);
            Route::get('news/{news}', [ApiNewsController::class, 'show']);
            Route::get('notices', [ApiNoticeController::class, 'index']);
            Route::get('notices/latest', [ApiNoticeController::class, 'latest']);
            Route::get('notices/{notice}', [ApiNoticeController::class, 'show']);
            Route::get('members', [ApiMemberController::class, 'index'])->name('api.v1.members.index');
            Route::get('members/directory', [ApiMemberDirectoryController::class, 'directory'])->name('api.v1.members.directory');
            Route::get('members/categories', [ApiMemberDirectoryController::class, 'categories'])->name('api.v1.members.categories');
            Route::get('members/{member}', [ApiMemberController::class, 'show'])->name('api.v1.members.show');
            Route::get('site/home', HomePageController::class)->name('api.v1.site.home');
            Route::get('site/president-message', PresidentVoiceController::class)->name('api.v1.site.president-message');
        });

        // Press releases — gated by module
        Route::middleware('module:press_releases')->group(function (): void {
            Route::get('press-releases', [ApiPressReleaseController::class, 'index']);
            Route::get('press-releases/categories', [ApiPressReleaseController::class, 'categories']);
            Route::get('press-releases/categories/{pressReleaseCategory:slug}/press-releases', [ApiPressReleaseController::class, 'byCategory']);
            Route::get('press-releases/latest', [ApiPressReleaseController::class, 'latest']);
            Route::get('press-releases/{pressRelease}', [ApiPressReleaseController::class, 'show']);
        });

        // Board members — gated by module
        Route::middleware('module:board_members')->group(function (): void {
            Route::get('board/members', [ApiBoardMemberController::class, 'index']);
            Route::get('board/members/{member}', [ApiBoardMemberController::class, 'show']);
            Route::get('vision/{slug}', [ApiVisionController::class, 'show']);
        });

        // Founding members — gated by module
        Route::get('founding-members', [ApiFoundingMemberController::class, 'index'])->middleware('module:founding_members');

        // Events — gated by module
        Route::middleware('module:events')->group(function (): void {
            Route::get('events', [ApiEventController::class, 'index']);
            Route::get('events/categories', [ApiEventController::class, 'categories']);
            Route::get('events/categories/{eventCategory:slug}/events', [ApiEventController::class, 'byCategory']);
            Route::get('events/upcoming', [ApiEventController::class, 'upcoming']);
            Route::get('events/{event}', [ApiEventController::class, 'show']);
        });

        // Training — gated by module. Enrollment routes registered before the {slug}
        // wildcard to prevent Laravel matching 'enrollments' as a slug value.
        Route::middleware('module:training')->group(function (): void {
            Route::get('training/categories', [ApiTrainingCategoryController::class, 'index']);
            Route::get('training', [ApiTrainingController::class, 'index']);
            // Authenticated enrollment sub-routes come before training/{slug}
            Route::middleware('auth:sanctum')->group(function (): void {
                Route::get('training/enrollments', [ApiTrainingEnrollmentController::class, 'index']);
                Route::get('training/enrollments/{id}/certificate', [ApiTrainingEnrollmentController::class, 'certificate'])->whereNumber('id');
                Route::post('training/{slug}/enroll', [ApiTrainingEnrollmentController::class, 'store']);
                Route::post('training/enrollments/{id}/complete', [ApiTrainingEnrollmentController::class, 'complete'])->whereNumber('id');
            });
            Route::get('training/{slug}', [ApiTrainingController::class, 'show']);
        });

        // Professionals — gated by module
        Route::middleware('module:professionals')->group(function (): void {
            // Public (no auth)
            Route::get('professional-categories', [ApiProfessionalCategoryController::class, 'index']);
            Route::get('professionals', [ApiProfessionalController::class, 'index']);
            Route::get('professionals/{id}', [ApiProfessionalController::class, 'show'])->whereNumber('id');

            // Authenticated
            Route::middleware('auth:sanctum')->group(function (): void {
                Route::post('professionals/apply', [ApiMyProfessionalController::class, 'apply']);
                Route::get('professionals/me', [ApiMyProfessionalController::class, 'me']);
                Route::patch('professionals/me', [ApiMyProfessionalController::class, 'patchMe']);
            });
        });

        // Saving schemes — gated by module (public, no auth)
        Route::middleware('module:saving_schemes')->group(function (): void {
            Route::get('saving-scheme-categories', [ApiSavingSchemeCategoryController::class, 'index']);
            Route::get('saving-schemes', [ApiSavingSchemeController::class, 'index']);
            Route::get('saving-schemes/{id}', [ApiSavingSchemeController::class, 'show'])->whereNumber('id');
        });

        // Activities — gated by module (public, no auth)
        Route::middleware('module:activities')->group(function (): void {
            Route::get('activity-categories', [ActivityCategoryController::class, 'index']);
            Route::get('activities', [ActivityController::class, 'index']);
            Route::get('activities/{slug}', [ActivityController::class, 'show']);
        });

        // Price List — gated by module (public, no auth)
        Route::middleware('module:price_list')->prefix('prices')->group(function (): void {
            Route::get('categories', [PriceCategoryController::class, 'index'])
                ->name('api.v1.prices.categories');
            Route::get('items', [PriceItemController::class, 'index'])
                ->name('api.v1.prices.items');
        });

        // Remittance — public read-only provider grid (module-gated, no auth).
        // Mirrors the public web page (PublicRemittanceController).
        Route::get('remittance', RemittanceController::class)
            ->middleware('module:remittance')
            ->name('api.v1.remittance.index');

        // Availability networks — public read-only map/list API (module-gated,
        // no auth). Mirrors the server-rendered public map page; reuses
        // AvailabilityMapService for identical counts/summary/drill-down.
        // `index` (published networks + coverage headline numbers) powers the
        // mobile home rail and must stay ABOVE `availability/{network:slug}`.
        Route::get('availability', [PublicAvailabilityController::class, 'index'])
            ->middleware('module:availability_networks')
            ->name('api.v1.availability.index');
        Route::get('availability/{network:slug}', [PublicAvailabilityController::class, 'show'])
            ->middleware('module:availability_networks')
            ->name('api.v1.availability.show');
        Route::get('availability/{network:slug}/districts/{code}', [PublicAvailabilityController::class, 'districts'])
            ->where('code', '[A-Za-z_]+')
            ->middleware('module:availability_networks')
            ->name('api.v1.availability.districts');

        // Downloads — gated by module
        Route::middleware('module:downloads')->group(function (): void {
            Route::get('downloads', [ApiDownloadController::class, 'index']);
            Route::get('downloads/latest', [ApiDownloadController::class, 'latest']);
            Route::post('downloads/{download}/download', [ApiDownloadController::class, 'download'])->name('api.v1.downloads.download');
        });

        // Compliance & Regulation — gated by module
        Route::middleware('module:legal_documents')->group(function (): void {
            Route::get('legal/categories', [LegalController::class, 'categories']);
            Route::get('legal/categories/{category:slug}/documents', [LegalController::class, 'documents']);
            Route::get('legal/documents/{document:slug}', [LegalController::class, 'show']);
        });

        // Media gallery — gated by module
        Route::middleware('module:media_gallery')->group(function (): void {
            Route::get('media/albums', [ApiMediaAlbumController::class, 'index']);
            Route::get('media/albums/{mediaAlbum}', [ApiMediaAlbumController::class, 'show']);
            Route::get('media/tags', [ApiMediaTagController::class, 'index'])->name('api.v1.media.tags.index');
            Route::get('media/albums/by-tag/{tag}', [ApiMediaTagController::class, 'show'])->name('api.v1.media.tags.albums');
        });

        // Location cascade endpoints (reference data for membership + professionals
        // apply dropdowns). Public, NOT module-gated; supports ?q= search + meta.count.
        Route::get('locations/provinces', [ApiLocationController::class, 'provinces'])->name('api.v1.locations.provinces');
        Route::get('locations/districts', [ApiLocationController::class, 'districts'])->name('api.v1.locations.districts');
        Route::get('locations/local-levels', [ApiLocationController::class, 'localLevels'])->name('api.v1.locations.local-levels');

        // Member types — public, always-on (NOT module-gated). Lists curated +
        // registration types; curated entries; and the registration application
        // schema (delegates to MembershipApplicationService) for a registration type.
        Route::get('member-types', [ApiMemberTypeController::class, 'index'])->name('api.v1.member-types.index');
        // Combined home feed: ordered curated types each with nested entries
        // (board → founding → others). Declared before the {slug} routes so the
        // literal "home" segment is never matched as a {slug}.
        Route::get('member-types/home', [ApiMemberTypeController::class, 'home'])->name('api.v1.member-types.home');
        Route::get('member-types/{slug}/entries', [ApiMemberTypeController::class, 'entries'])->name('api.v1.member-types.entries');
        Route::get('member-types/{slug}/registration-schema', [ApiMemberTypeController::class, 'registrationSchema'])->name('api.v1.member-types.registration-schema');

        Route::get('banners', [ApiBannerController::class, 'index'])->name('api.v1.banners.index');
        Route::post('banners/{id}/click', [ApiBannerController::class, 'click'])->name('api.v1.banners.click');
        Route::get('membership/documents/requirements', ApiDocumentRequirementController::class);
        Route::get('membership/types', [ApiMembershipTypeController::class, 'index'])->name('api.v1.membership.types.index');
        Route::get('membership/types/{membershipType}', [ApiMembershipTypeController::class, 'show'])->name('api.v1.membership.types.show');
        Route::get('membership/types/{membershipType}/pricing-plans', [ApiPricingPlanController::class, 'indexByType'])->name('api.v1.membership.types.pricing-plans');
        Route::get('pricing-plans/{pricingPlan}', [ApiPricingPlanController::class, 'show'])->name('api.v1.pricing-plans.show');
        Route::get('app-slider', ApiAppSliderController::class)->name('api.v1.app-slider.index')->middleware('module:app_slider');

        // Announcement Banner module — scheduled live banners for the mobile home screen
        Route::get('announcements', AnnouncementController::class)
            ->name('api.v1.announcements.index')
            ->middleware(['module:announcement_banner', 'cache.public']);

        // Ad Banner module — page-targeted banners + first-visit overlay
        Route::middleware('module:ad_banner')->group(function (): void {
            Route::get('ad-banners', [AdBannerController::class, 'index'])
                ->name('api.v1.ad-banners.index');
            Route::get('ad-banners/overlay', [AdBannerController::class, 'overlay'])
                ->name('api.v1.ad-banners.overlay');
            Route::post('ad-banners/{id}/impression', [AdBannerController::class, 'impression'])
                ->whereNumber('id')->name('api.v1.ad-banners.impression');
            Route::post('ad-banners/{id}/click', [AdBannerController::class, 'click'])
                ->whereNumber('id')->name('api.v1.ad-banners.click');
            Route::post('ad-banners/{id}/dismiss', [AdBannerController::class, 'dismiss'])
                ->whereNumber('id')->name('api.v1.ad-banners.dismiss');
        });

        // CMS site pages (about, privacy, terms, contact) — gated by module
        Route::middleware('module:cms_pages')->group(function (): void {
            Route::get('site/about', AboutPageController::class)->name('api.v1.site.about');
            Route::get('site/privacy', PrivacyPolicyController::class)->name('api.v1.site.privacy');
            Route::get('site/terms', TermsPageController::class)->name('api.v1.site.terms');
            Route::get('site/contact', ContactPageController::class)->name('api.v1.site.contact');
            Route::post('site/contact/messages', ContactMessageController::class)->name('api.v1.site.contact.message');
        });

        // Business Directory — public discovery (module-gated; kill-switch in controller)
        Route::middleware('module:business_directory')->prefix('businesses')->group(function (): void {
            Route::get('/', [BusinessDirectoryController::class, 'index'])
                ->name('api.v1.businesses.index');
            Route::get('fields', [BusinessDirectoryController::class, 'fields'])
                ->name('api.v1.businesses.fields');
            Route::get('categories', [BusinessDirectoryController::class, 'categories'])
                ->name('api.v1.businesses.categories');
            Route::get('{businessListing}', [BusinessDirectoryController::class, 'show'])
                ->whereNumber('businessListing')
                ->name('api.v1.businesses.show');
        });

        // Business Directory — nearby GPS (module-gated; kill-switch in controller)
        Route::middleware('module:business_directory')->prefix('business-directory')->group(function (): void {
            Route::get('nearby/gps', NearbyBusinessController::class)
                ->name('api.v1.business-directory.nearby.gps');
        });

        // NCDA Business Directory — public discovery (module-gated; kill-switch in controller)
        Route::middleware('module:ncda_business_directory')->prefix('directory')->group(function (): void {
            Route::get('/', [NcdaBusinessDirectoryController::class, 'index'])
                ->name('api.v1.ncda-businesses.index');
            Route::get('fields', [NcdaBusinessDirectoryController::class, 'fields'])
                ->name('api.v1.ncda-businesses.fields');
            Route::get('categories', [NcdaBusinessDirectoryController::class, 'categories'])
                ->name('api.v1.ncda-businesses.categories');
            Route::get('{ncdaBusinessListing}', [NcdaBusinessDirectoryController::class, 'show'])
                ->whereNumber('ncdaBusinessListing')
                ->name('api.v1.ncda-businesses.show');
        });

        // NCDA Business Directory — nearby GPS (module-gated; kill-switch in controller)
        Route::middleware('module:ncda_business_directory')->prefix('directory')->group(function (): void {
            Route::get('nearby/gps', NearbyNcdaBusinessController::class)
                ->name('api.v1.ncda-business-directory.nearby.gps');
        });

        // Product Listings — public discovery (module-gated; kill-switch in controller)
        Route::middleware('module:product_listings')->prefix('products')->group(function (): void {
            Route::get('categories', [ProductController::class, 'categories'])->name('api.v1.products.categories');
            Route::get('/', [ProductController::class, 'index'])->name('api.v1.products.index');
            Route::get('{product}', [ProductController::class, 'show'])->whereNumber('product')->name('api.v1.products.show');
        });

        // ADR Reporting — public meta endpoint (no auth, module-gated)
        Route::prefix('adr')->middleware(['module:adr_reporting'])->group(function (): void {
            Route::get('meta', AdrMetaController::class)->name('api.v1.adr.meta');
        });

        // Fundraiser — public endpoints (no auth, module-gated)
        Route::middleware('module:fund_raiser')->prefix('fundraiser')->group(function (): void {
            Route::get('campaigns', [ApiFrCampaignController::class, 'index'])
                ->name('api.v1.fundraiser.campaigns.index');
            Route::get('campaigns/{frCampaign}', [ApiFrCampaignController::class, 'show'])
                ->whereNumber('frCampaign')->name('api.v1.fundraiser.campaigns.show');
            Route::get('campaigns/{frCampaign}/payment-methods', [ApiFrCampaignController::class, 'paymentMethods'])
                ->whereNumber('frCampaign')->name('api.v1.fundraiser.campaigns.payment-methods');
            Route::get('campaigns/{frCampaign}/donors', [ApiFrCampaignController::class, 'donors'])
                ->whereNumber('frCampaign')->name('api.v1.fundraiser.campaigns.donors');
            Route::post('campaigns/{frCampaign}/donate/guest', [ApiFrDonationController::class, 'storeGuest'])
                ->whereNumber('frCampaign')->name('api.v1.fundraiser.donate.guest');
            // NOTE: no whereNumber on these two — they bind {frDonation} by
            // `reference_no`, which is a STRING (FR-YYYYMMDD-0001). A numeric
            // constraint here would 404 every legitimate guest request.
            Route::get('donations/{frDonation:reference_no}/status', [ApiFrDonationController::class, 'status'])
                ->name('api.v1.fundraiser.donations.status');
            Route::post('donations/{frDonation:reference_no}/slip/guest', [ApiFrDonationController::class, 'submitSlipGuest'])
                ->name('api.v1.fundraiser.donations.slip.guest');
        });
    });

    // Recall notices — public reads (no auth), module-gated. Mirrors the public
    // web routes in tenant-web.php so the mobile app can browse recalls
    // anonymously. AudienceScope is still applied per-request in the controller
    // (anonymous users see published items; auth'd users get scope-based gating).
    Route::middleware(['module:recall_reporting'])->group(function (): void {
        Route::get('recalls', [RecallNoticeController::class, 'index']);
        Route::get('recalls/{recall}', [RecallNoticeController::class, 'show']);
    });

    // Recall reports — user-submitted; require auth + module enabled
    Route::middleware(['auth:sanctum', 'module:recall_reporting'])->group(function (): void {
        Route::post('recall-reports', [RecallReportController::class, 'store']);
        Route::get('recall-reports', [RecallReportController::class, 'index']);
        Route::get('recall-reports/{recallReport}', [RecallReportController::class, 'show']);
    });

    // Authenticated routes — accessible to all registered users (members and non-members)
    Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function (): void {
        // Profile completion (legacy — kept for backward compatibility)
        Route::get('profile/completion-schema', [ApiProfileCompletionController::class, 'schema'])->name('api.v1.profile.completion-schema');
        Route::post('profile/complete', [ApiProfileCompletionController::class, 'complete'])->name('api.v1.profile.complete');
        Route::post('auth/phone/send-otp', [OtpController::class, 'send'])->name('api.v1.auth.phone.send-otp');
        Route::post('auth/phone/verify-otp', [OtpController::class, 'verify'])->name('api.v1.auth.phone.verify-otp');

        // Membership application (decoupled from registration)
        Route::get('membership/application/schema', [ApiMembershipApplicationController::class, 'schema'])->name('api.v1.membership.application.schema');
        Route::post('membership/application', [ApiMembershipApplicationController::class, 'store'])->name('api.v1.membership.application.store');
        Route::get('membership/application/status', [ApiMembershipApplicationController::class, 'status'])->name('api.v1.membership.application.status');

        // Applicant-scoped invoice + payment (auth:sanctum, NOT ensure.member).
        // A not-yet-member applicant at awaiting_payment can fetch + pay THEIR
        // current open request's issued invoice, reusing the member payment +
        // onboarding pipeline. Strictly scoped to the caller's own invoice via
        // ApplicantInvoicePaymentService, so the member-only routes are unchanged.
        Route::get('membership/application/invoice', [ApiApplicantInvoiceController::class, 'show'])
            ->name('api.v1.membership.application.invoice');
        Route::post('membership/application/payment', [ApiApplicantPaymentController::class, 'store'])
            ->name('api.v1.membership.application.payment');
        Route::post('membership/application/payment/esewa/initiate', [ApiApplicantPaymentController::class, 'initiateEsewa'])
            ->name('api.v1.membership.application.payment.esewa.initiate');

        // ADR Reporting — authenticated eligibility check + report submission (module-gated)
        Route::prefix('adr')->middleware(['module:adr_reporting'])->group(function (): void {
            Route::get('eligibility', AdrEligibilityController::class)->name('api.v1.adr.eligibility');
            Route::get('reports', [AdrReportController::class, 'index'])->name('api.v1.adr.reports.index');
            Route::post('reports', [AdrReportController::class, 'store'])->name('api.v1.adr.reports.store');
            Route::get('reports/{trackingId}', [AdrReportController::class, 'show'])->name('api.v1.adr.reports.show');
            Route::get('reports/{trackingId}/attachments/{attachment}', AdrAttachmentController::class)
                ->name('api.v1.adr.attachment');
            Route::post('reports/{trackingId}/feedback/read', [AdrFeedbackController::class, 'markRead'])
                ->name('api.v1.adr.feedback.read');
        });

        // Fundraiser — authenticated endpoints
        Route::middleware('module:fund_raiser')->prefix('fundraiser')->group(function (): void {
            Route::post('campaigns/{frCampaign}/donate', [ApiFrDonationController::class, 'store'])
                ->whereNumber('frCampaign')->name('api.v1.fundraiser.donate');
            Route::get('my-donations', [ApiFrDonationController::class, 'myDonations'])
                ->name('api.v1.fundraiser.my-donations');
            Route::get('donations/{frDonation}', [ApiFrDonationController::class, 'show'])
                ->whereNumber('frDonation')->name('api.v1.fundraiser.donations.show');
            Route::post('donations/{frDonation}/slip', [ApiFrDonationController::class, 'submitSlip'])
                ->whereNumber('frDonation')->name('api.v1.fundraiser.donations.slip');
        });

        Route::get('dashboard', ApiMembershipDashboardController::class)->name('api.v1.dashboard');
        Route::get('membership/requests', [ApiMembershipRequestControllerV2::class, 'index'])->name('api.v1.membership.requests.index');
        Route::get('membership/requests/current', [ApiMemberRequestController::class, 'showCurrent'])
            ->name('api.v1.membership.requests.current');
        Route::get('members/requests/current', [ApiMemberRequestController::class, 'showCurrent'])
            ->name('api.v1.members.requests.current');
        Route::post('membership/requests', [ApiMembershipRequestControllerV2::class, 'store'])->name('api.v1.membership.requests.store');
        Route::patch('membership/requests/{membershipRequest}', [ApiMembershipRequestControllerV2::class, 'update'])->name('api.v1.membership.requests.update');
        Route::post('membership/requests/{membershipRequest}/submit', [ApiMembershipRequestControllerV2::class, 'submit'])->name('api.v1.membership.requests.submit');
        Route::delete('membership/requests/{membershipRequest}', [ApiMembershipRequestControllerV2::class, 'destroy'])->name('api.v1.membership.requests.destroy');
        Route::post('members/requests/documents', [ApiMemberRequestController::class, 'uploadDocument']);
        Route::patch('me/preferences/locale', [ApiPreferencesController::class, 'updateLocale']);

        // Event registration — gated by module
        Route::middleware('module:events')->group(function (): void {
            Route::post('events/{event}/register', [ApiEventController::class, 'register']);
            Route::post('events/{event}/cancel-registration', [ApiEventController::class, 'cancelRegistration']);
            Route::get('me/event-registrations', [ApiEventController::class, 'myRegistrations']);
        });

        Route::get('me/profile', [ApiProfileController::class, 'show'])->name('api.v1.me.profile.show');
        Route::patch('me/profile', [ApiProfileController::class, 'update'])->name('api.v1.me.profile.update');
        Route::patch('me/password', [ApiProfileController::class, 'updatePassword'])->name('api.v1.me.password.update');

        // AC-ACC-1 — In-app account deletion request (Apple Guideline 5.1.1(v) /
        // Google Play). The user requests deletion of their OWN account;
        // password re-confirmation in the body gates a stolen token. Files an
        // admin RemovalRequest (the destructive AnonymizeUserAction stays
        // admin-approved) and immediately hides public data (reversible).
        // Idempotent while a request is still open. Not module-gated.
        Route::delete('me/account', DeleteAccountController::class)
            ->name('api.v1.me.account.delete');

        // In-app DATA removal request (Google Play data-deletion). The app's
        // data-removal tile used to bounce the user out to the /data-deletion
        // web form because no API existed. Files an admin RemovalRequest
        // (type=data) + immediately hides public data (reversible), emails
        // admins, and is idempotent while a request is still open. No password
        // re-confirmation: nothing destructive happens here (see
        // DataRemovalRequest). Not module-gated — same as me/account, because
        // store compliance must not depend on an installed module.
        Route::post('me/data-removal', DataRemovalController::class)
            ->name('api.v1.me.data-removal.store');

        Route::get('me/pharmacy-dda', [PharmacyDdaController::class, 'show'])
            ->name('api.v1.me.pharmacy-dda.show');
        Route::patch('me/pharmacy-dda', [PharmacyDdaController::class, 'update'])
            ->name('api.v1.me.pharmacy-dda.update');

        // My business directory listing (singular — unique(user_id) on business_listings)
        Route::middleware('module:business_directory')->group(function (): void {
            Route::get('me/business-listing', [MyBusinessListingController::class, 'show'])
                ->name('api.v1.me.business-listing.show');
            Route::post('me/business-listing', [MyBusinessListingController::class, 'store'])
                ->name('api.v1.me.business-listing.store');
            Route::patch('me/business-listing', [MyBusinessListingController::class, 'update'])
                ->name('api.v1.me.business-listing.update');
            Route::delete('me/business-listing', [MyBusinessListingController::class, 'destroy'])
                ->name('api.v1.me.business-listing.destroy');
        });

        // My availability submissions — list joinable published networks +
        // submit/edit availability (module-gated: availability_networks)
        Route::middleware('module:availability_networks')->group(function (): void {
            Route::get('me/availability', [MyAvailabilityController::class, 'index'])
                ->name('api.v1.me.availability.index');
            Route::post('me/availability/{network:slug}', [MyAvailabilityController::class, 'store'])
                ->name('api.v1.me.availability.store');
        });

        // My NCDA business directory listing (singular — unique(user_id) on ncda_business_listings)
        Route::middleware('module:ncda_business_directory')->group(function (): void {
            Route::get('me/directory-listing', [MyNcdaBusinessListingController::class, 'show'])
                ->name('api.v1.me.ncda-business-listing.show');
            Route::post('me/directory-listing', [MyNcdaBusinessListingController::class, 'store'])
                ->name('api.v1.me.ncda-business-listing.store');
            Route::patch('me/directory-listing', [MyNcdaBusinessListingController::class, 'update'])
                ->name('api.v1.me.ncda-business-listing.update');
            Route::delete('me/directory-listing', [MyNcdaBusinessListingController::class, 'destroy'])
                ->name('api.v1.me.ncda-business-listing.destroy');
        });

        // My product listings — owner CRUD (module-gated: product_listings)
        Route::middleware('module:product_listings')->prefix('me/products')->group(function (): void {
            Route::get('/', [MyProductController::class, 'index'])->name('api.v1.me.products.index');
            Route::post('/', [MyProductController::class, 'store'])->name('api.v1.me.products.store');
            Route::patch('{product}', [MyProductController::class, 'update'])->whereNumber('product')->name('api.v1.me.products.update');
            Route::delete('{product}', [MyProductController::class, 'destroy'])->whereNumber('product')->name('api.v1.me.products.destroy');
            Route::delete('{product}/images/{image}', [MyProductController::class, 'destroyImage'])->whereNumber('product')->whereNumber('image')->name('api.v1.me.products.images.destroy');
        });

        // Product enquiry — buyer starts a DM with the seller seeded with a product reference (module-gated: product_listings)
        Route::middleware('module:product_listings')->group(function (): void {
            Route::post('products/{product}/enquiry', [ProductEnquiryController::class, 'store'])
                ->whereNumber('product')->name('api.v1.products.enquiry');
        });

        Route::post('files', [ApiFileUploadController::class, 'store'])->name('api.v1.files.store');
        Route::get('support/categories', ApiSupportTicketCategoryController::class)->name('api.v1.support.categories.index');
        Route::get('support/tickets', [ApiSupportTicketController::class, 'index'])->name('api.v1.support.tickets.index');
        Route::post('support/tickets', [ApiSupportTicketController::class, 'store'])->name('api.v1.support.tickets.store');
        Route::get('support/tickets/{ticket}', [ApiSupportTicketController::class, 'show'])->name('api.v1.support.tickets.show');
        Route::post('support/tickets/{ticket}/messages', [ApiSupportTicketMessageController::class, 'store'])
            ->name('api.v1.support.tickets.messages.store');

        // Chats
        Route::middleware('module:chats')->group(function (): void {
            // Zero-tolerance EULA state + acceptance (AC-UGC-4). Deliberately
            // NOT behind the chat.eula gate — the app reads/writes these to
            // clear the gate, so gating them would deadlock the prompt flow.
            // Declared before chats/{chat} so the literal `eula` segment is not
            // captured by the {chat} wildcard.
            Route::get('chats/eula', [ApiChatEulaController::class, 'show'])->name('api.v1.chats.eula.show');
            Route::post('chats/eula/accept', [ApiChatEulaController::class, 'accept'])->name('api.v1.chats.eula.accept');

            // Block / unblock / list-blocked (AC-UGC-3). Also OUTSIDE the
            // chat.eula gate — a user must be able to block regardless of EULA
            // state. Declared before chats/{chat} so the literal `blocks`
            // segment is not captured by the {chat} wildcard.
            Route::get('chats/blocks', [ApiChatBlockController::class, 'index'])->name('api.v1.chats.blocks.index');
            Route::post('chats/blocks', [ApiChatBlockController::class, 'store'])->name('api.v1.chats.blocks.store');
            Route::delete('chats/blocks/{user}', [ApiChatBlockController::class, 'destroy'])->name('api.v1.chats.blocks.destroy');

            // Report a message / a user (AC-UGC-2 — Apple Guideline 1.2). Also
            // OUTSIDE the chat.eula gate — reporting objectionable content is a
            // safety affordance a user must be able to use regardless of EULA
            // state. `chats/reports/user` is declared before chats/{chat} so the
            // literal `reports` segment is not captured by the {chat} wildcard.
            Route::post('chats/reports/user', [ApiChatReportController::class, 'storeUser'])->name('api.v1.chats.reports.user');
            Route::post('chats/{chat}/messages/{message}/report', [ApiChatReportController::class, 'storeMessage'])
                ->whereNumber('chat')->whereNumber('message')->name('api.v1.chats.messages.report');

            // Chat USE surface — gated by chat.eula so an un-accepted (or
            // stale-version) user cannot reach any chat functionality, and by
            // chat.not-banned (AC-UGC-6) so a moderator-banned user cannot list /
            // show / send / create / read chats (403 CHAT_ACCESS_BANNED) — which
            // also blocks their outgoing messages + push at the HTTP boundary.
            Route::middleware(['chat.eula', 'chat.not-banned'])->group(function (): void {
                Route::get('chats', [ApiChatController::class, 'index'])->name('api.v1.chats.index');
                Route::post('chats', [ApiChatController::class, 'store'])->name('api.v1.chats.store');
                Route::get('chats/unread-count', ApiChatUnreadController::class)->name('api.v1.chats.unread-count');
                Route::get('chats/{chat}', [ApiChatController::class, 'show'])->name('api.v1.chats.show');
                Route::get('chats/{chat}/messages', [ApiChatMessageController::class, 'index'])->name('api.v1.chats.messages.index');
                Route::post('chats/{chat}/messages', [ApiChatMessageController::class, 'store'])->name('api.v1.chats.messages.store');
                Route::patch('chats/{chat}/read', [ApiChatReadController::class, 'update'])->name('api.v1.chats.read');
            });
        });

        Route::get('notifications', [ApiNotificationController::class, 'index'])->name('api.v1.notifications.index');
        Route::get('notifications/preferences', [ApiNotificationPreferenceController::class, 'index'])->name('api.v1.notifications.preferences.index');
        Route::patch('notifications/preferences', [ApiNotificationPreferenceController::class, 'update'])->name('api.v1.notifications.preferences.update');
        Route::get('notifications/unread-count', ApiNotificationUnreadCountController::class)->name('api.v1.notifications.unread-count');
        Route::post('notifications/mark-all-read', ApiNotificationMarkAllReadController::class)->name('api.v1.notifications.mark-all-read');
        Route::get('notifications/{notification}', [ApiNotificationController::class, 'show'])->name('api.v1.notifications.show');
        Route::delete('notifications/{notification}', [ApiNotificationController::class, 'destroy'])->name('api.v1.notifications.destroy');
        Route::post('notifications/{notification}/read', ApiNotificationReadController::class)->name('api.v1.notifications.read');
        Route::post('devices', [ApiDeviceTokenController::class, 'store'])->name('api.v1.devices.store');
        Route::delete('devices/{token}', [ApiDeviceTokenController::class, 'destroy'])->name('api.v1.devices.destroy');
        Route::post('notices/{notice}/read', [ApiNoticeController::class, 'markRead']);

        // Member-only routes — require active membership
        Route::middleware('ensure.member')->group(function (): void {
            Route::get('membership/terms', [ApiMembershipTermController::class, 'index'])->name('api.v1.membership.terms.index');
            Route::get('membership/term/current', [ApiMembershipTermController::class, 'show']);
            Route::get('membership/documents', [ApiMembershipDocumentController::class, 'index'])
                ->name('api.v1.membership.documents.index');
            Route::post('membership/documents', [ApiMembershipDocumentController::class, 'store'])
                ->name('api.v1.membership.documents.store');
            Route::get('membership/documents/{document}/file', ApiMembershipDocumentFileController::class)
                ->name('api.v1.membership.documents.file');
            Route::get('membership/renewal/eligibility', [ApiMembershipRenewalController::class, 'eligibility'])->name('api.v1.membership.renewal.eligibility');
            Route::get('membership/renewal/preview', [ApiMembershipRenewalController::class, 'preview'])->name('api.v1.membership.renewal.preview');
            Route::post('membership/renew', [ApiMembershipRenewalController::class, 'store']);
            Route::get('payment-methods', [ApiPaymentMethodController::class, 'index'])->name('api.v1.payment-methods.index');
            Route::get('payments', [ApiPaymentController::class, 'index'])->name('api.v1.payments.index');
            Route::post('payments', [ApiPaymentController::class, 'store']);
            Route::get('payments/{payment}', [ApiPaymentController::class, 'show'])->name('api.v1.payments.show');
            Route::get('payments/{payment}/status', [ApiPaymentController::class, 'status'])->name('api.v1.payments.status');
            Route::get('payments/{payment}/receipt', [ApiPaymentController::class, 'receipt'])->name('api.v1.payments.receipt.meta');
            Route::post('payments/esewa/initiate', [ApiEsewaController::class, 'initiate'])->name('api.v1.payments.esewa.initiate');
            Route::get('invoices', [ApiInvoiceController::class, 'index']);
            Route::get('invoices/{invoice}', [ApiInvoiceController::class, 'show']);
            Route::get('invoices/{invoice}/download', [ApiInvoiceController::class, 'download'])->name('api.v1.invoices.download');
            Route::middleware('module:loans')->group(function (): void {
                Route::get('loans', [LoanController::class, 'index'])->name('api.v1.loans.index');
                Route::get('loans/{loan}', [LoanController::class, 'show'])->name('api.v1.loans.show');
                Route::get('loans/{loan}/installments', [LoanInstallmentController::class, 'index'])->name('api.v1.loans.installments.index');
                Route::get('loans/{loan}/payments', [LoanPaymentController::class, 'index'])->name('api.v1.loans.payments.index');
            });

            Route::middleware('module:voting')->group(function (): void {
                Route::get('polls', [PollController::class, 'index'])->name('api.v1.polls.index');
                Route::get('polls/{poll}', [PollController::class, 'show'])->name('api.v1.polls.show');
                Route::post('polls/{poll}/vote', [PollVoteController::class, 'store'])->name('api.v1.polls.vote');
            });

            Route::middleware('module:certificates')->group(function (): void {
                Route::get('certificates', [ApiCertificateController::class, 'index'])->name('api.v1.certificates.index');
                Route::post('certificates/{certificateIssue}/signature', [ApiCertificateController::class, 'storeSignature'])
                    ->name('api.v1.certificates.signature.store');
                Route::get('certificates/{certificateIssue}/download', [ApiCertificateController::class, 'download'])
                    ->name('api.v1.certificates.download');
            });

            Route::middleware('module:id_cards')->group(function (): void {
                Route::get('id-cards', [ApiIdCardController::class, 'index'])->name('api.v1.id-cards.index');
                // Companion single-card endpoint: current member's LATEST issue
                // regardless of render status (generating|ready|failed|none).
                Route::get('me/id-card', [ApiIdCardController::class, 'me'])->name('api.v1.me.id-card');
                Route::get('id-cards/{idCardIssue}/download', [ApiIdCardController::class, 'download'])
                    ->name('api.v1.id-cards.download');
                Route::get('id-cards/{idCardIssue}/download-back', [ApiIdCardController::class, 'downloadBack'])
                    ->name('api.v1.id-cards.download-back');
            });
        });
    });

    // ── Medicines (spec §10) ────────────────────────────────────────────────
    //
    // THE PUBLIC-VS-AUTH RULING (Wave 3; the Waves 1-2 spec §9 carried it here as
    // an open question). §10 heads nine endpoints "Public (no auth)"; every one of
    // them shipped behind `auth:sanctum`. The code was wrong, and the FLAGS are
    // the proof: §7.3's six switches exist to decide what "anonymous (not-logged-in)
    // visitors" may see. Behind a blanket `auth:sanctum` there ARE no anonymous
    // visitors, so all six settings are unreachable by construction — an admin
    // toggling "Generic drug library: off" would change nothing at all. Either the
    // auth wall goes or the feature does.
    //
    // So: the catalog BROWSE endpoints become anonymous-allowed, each gated by its
    // §7.3 flag; `medicines.visible` lets an authenticated caller through
    // untouched, so nothing gets narrower for the shipped app. The flags default
    // ON (MedicineCatalogSettings::defaultPublicVisibility), which is exactly what
    // §10 "Public (no auth)" asks for.
    //
    // NOT widened, deliberately — the three legacy paths the SHIPPED v1 build calls
    // (apps/ncda/lib/features/medicine/data/medicine_api_repository.dart) keep
    // `auth:sanctum` verbatim. They are reachable anonymously nowhere, and their
    // public equivalents live under `brands`. `feedback_never_widen_a_gate_blind`:
    // a route that does not need widening does not get widened.
    Route::middleware('module:medicines')->prefix('medicines')->group(function (): void {
        // Lookups only — no catalog rows, so no §7.3 flag applies. See the
        // controller docblock.
        Route::get('meta', MedicineMetaController::class);

        Route::get('definitions', DefinitionController::class)
            ->middleware('medicines.visible:definitions');

        Route::middleware('medicines.visible:generic_library')->group(function (): void {
            Route::get('generics', [GenericController::class, 'index']);
            Route::get('generics/{slug}', [GenericController::class, 'show']);
        });

        Route::middleware('medicines.visible:companies')->group(function (): void {
            Route::get('companies', [CompanyController::class, 'index']);
            Route::get('companies/{slug}', [CompanyController::class, 'show']);
        });

        // ROUTE ORDER: the two-segment suppliers path MUST precede `brands/{slug}`,
        // or a request for .../suppliers is swallowed as a brand slug and 404s on a
        // page that exists. Its gate is `supplier_directory`, NOT `brands` — §7.3
        // lists them as separate switches, and the supplier list is a market fact
        // about businesses, not a brand fact.
        Route::get('brands/{slug}/suppliers', [SupplierController::class, 'index'])
            ->middleware('medicines.visible:supplier_directory');

        Route::middleware('medicines.visible:brands')->group(function (): void {
            Route::get('brands', [MedicineController::class, 'index']);
            Route::get('brands/{slug}', [MedicineController::class, 'show']);
        });

        // ── Authenticated-only. UNCHANGED — do not "tidy" these away. ──────────
        Route::middleware('auth:sanctum')->group(function (): void {
            // `medicines/search` is NOT in §10's list and MUST BE PRESERVED: the
            // ADR and Recall modules, both live in production, reach it through the
            // mobile app's MedicinePickerSheet. §10 is additive; it is not an
            // exhaustive description of the API.
            Route::get('search', [MedicineController::class, 'search']);

            // @deprecated The v1 brand list + detail. Superseded by `brands` /
            // `brands/{slug}` above, kept because the build in production calls
            // them. Retire in Wave 5, with the app.
            //
            // ROUTE ORDER: `{slug}` is a catch-all and MUST stay last in this
            // group — it would otherwise swallow every literal path above it.
            Route::get('/', [MedicineController::class, 'index']);
            Route::get('{slug}', [MedicineController::class, 'show']);
        });
    });

    // Medicines — CONTRIBUTOR surfaces (Medicine Catalog v2 §10 / Appendix B).
    //
    // A SEPARATE group from the read-only `medicines/` prefix above, and it must
    // stay separate: that group ends in a `medicines/{slug}` catch-all, so any
    // `me/...` route declared inside it would be swallowed by the slug matcher.
    //
    // Gates, ownership and the §7.2 moderation decision all live in the services
    // (MedicineSubmissionService, MedicineClaimService, CompanyClaimService) and
    // in MedicineClaimPolicy — never in this file. Route middleware here proves
    // only two things: you are authenticated, and the tenant has the module.
    // Whether YOUR BUSINESS may submit or claim is a per-business question no
    // route middleware can answer.
    Route::middleware(['auth:sanctum', 'module:medicines'])->prefix('me/medicines')->group(function (): void {
        Route::get('capabilities', MyMedicineCapabilityController::class)
            ->name('api.v1.me.medicines.capabilities');

        Route::get('brands', [MyBrandController::class, 'index'])->name('api.v1.me.medicines.brands.index');
        Route::post('brands', [MyBrandController::class, 'store'])->name('api.v1.me.medicines.brands.store');
        Route::patch('brands/{id}', [MyBrandController::class, 'update'])
            ->whereNumber('id')
            ->name('api.v1.me.medicines.brands.update');

        Route::post('company-claims', [MyCompanyClaimController::class, 'store'])
            ->name('api.v1.me.medicines.company-claims.store');

        Route::get('claims', [MyMedicineClaimController::class, 'index'])->name('api.v1.me.medicines.claims.index');
        Route::post('claims', [MyMedicineClaimController::class, 'store'])->name('api.v1.me.medicines.claims.store');
        Route::patch('claims/{claim}', [MyMedicineClaimController::class, 'update'])
            ->whereNumber('claim')
            ->name('api.v1.me.medicines.claims.update');
        Route::delete('claims/{claim}', [MyMedicineClaimController::class, 'destroy'])
            ->whereNumber('claim')
            ->name('api.v1.me.medicines.claims.destroy');
    });
});

/*
|--------------------------------------------------------------------------
| Tenant API v2 — AUTH ONLY (access + rotating refresh tokens)
|--------------------------------------------------------------------------
|
| WHY A NEW VERSION: six live builds (janauttahan, lak, namf, ncda, rolpali,
| sanakishan) read the flat `data.token` from /api/v1/auth/*, and NCDA + LAK are
| published in app stores. An installed build cannot be updated retroactively, so
| v1's shape and token lifetime are FROZEN and the short-lived access token +
| rotating refresh token model is added here instead. v1 is untouched.
|
| DELIBERATELY AUTH-ONLY. A v2 access token is an ordinary Sanctum bearer token,
| so a v2 client keeps calling every existing /api/v1/* RESOURCE route unchanged.
| Do NOT duplicate resource routes into v2 — that would fork the whole API for no
| benefit. Only the token-issuing surface differs between versions.
|
| This group sits inside the same `api` prefix + tenant middleware stack applied
| by routes/tenant.php (InitializeTenancyByNestedHost, IdentifySubOrg,
| PreventAccessFromCentralDomains, …), so v2 gets identical tenant resolution to
| v1, and mirrors v1's dedicated `throttle:20,1,auth` bucket.
|
*/
Route::prefix('v2')->group(function (): void {
    Route::middleware('throttle:20,1,auth')->prefix('auth')->group(function (): void {
        Route::post('login', [ApiV2LoginController::class, 'login'])->name('api.v2.auth.login');
        Route::post('register', [ApiV2RegistrationController::class, 'register'])->name('api.v2.auth.register');
        Route::post('google', ApiV2GoogleAuthController::class)->name('api.v2.auth.google');

        // otp/send issues NO token, so the v1 response is already correct for a
        // v2 client — this points at the v1 controller rather than cloning it.
        Route::post('otp/send', [OtpController::class, 'send'])->name('api.v2.auth.otp.send');
        Route::post('otp/verify', [ApiV2OtpController::class, 'verify'])->name('api.v2.auth.otp.verify');

        // Rotate a pair. NO auth:sanctum — the access token has expired by the
        // time this is called; the refresh token in the BODY is the sole
        // credential (never accepted as a Bearer header).
        Route::post('refresh', ApiV2RefreshController::class)->name('api.v2.auth.refresh');
    });

    // Logout is VERSION-AGNOSTIC: it deletes the current access token and
    // revokes any refresh family owning it (resolved via access_token_id, a
    // no-op for v1-issued tokens), so v2 reuses the v1 action rather than
    // forking it. Outside the auth throttle bucket, mirroring v1.
    Route::post('auth/logout', [ApiLoginController::class, 'logout'])
        ->middleware('auth:sanctum')
        ->name('api.v2.auth.logout');
});
