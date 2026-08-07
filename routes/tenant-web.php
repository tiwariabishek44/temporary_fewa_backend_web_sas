<?php

use App\Http\Controllers\Admin\Adr\ExportController;
use App\Http\Controllers\Admin\Auth\AdminLoginController;
use App\Http\Controllers\Admin\Auth\SignupLoginController;
use App\Http\Controllers\Admin\Availability\AvailabilityExportController;
use App\Http\Controllers\Admin\Certificates\CertificateDownloadController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\Exports\AccountingExportController;
use App\Http\Controllers\Admin\Exports\FinancialReportExportController;
use App\Http\Controllers\Admin\Exports\MembershipExportController;
use App\Http\Controllers\Admin\Exports\MembershipReportExportController;
use App\Http\Controllers\Admin\FormDescriptionUploadController;
use App\Http\Controllers\Admin\FormSubmissionExportController;
use App\Http\Controllers\Admin\IdCards\IdCardDownloadController;
use App\Http\Controllers\Admin\ImpersonationController;
use App\Http\Controllers\Admin\Mailbox\TrackingController;
use App\Http\Controllers\Admin\Membership\MemberIdCardController;
use App\Http\Controllers\Admin\PasswordController;
use App\Http\Controllers\Admin\PwaManifestController;
use App\Http\Controllers\Admin\RenewalController;
use App\Http\Controllers\Frontend\MedicineDefinitionsController;
use App\Http\Controllers\Frontend\MedicinesPageController;
use App\Http\Controllers\Web\Auth\ForgotPasswordController;
use App\Http\Controllers\Web\Auth\GoogleAuthController;
use App\Http\Controllers\Web\Auth\UserLoginController;
use App\Http\Controllers\Web\FormLocationController;
use App\Http\Controllers\Web\IdCardVerificationController;
use App\Http\Controllers\Web\LocaleController;
use App\Http\Controllers\Web\MemberIdCardImageController;
use App\Http\Controllers\Web\MemberVerificationController;
use App\Http\Controllers\Web\PrivateFileDownloadController;
use App\Http\Controllers\Web\ProfessionalsPublicController;
use App\Http\Controllers\Web\PublicAboutController;
use App\Http\Controllers\Web\PublicActivitiesController;
use App\Http\Controllers\Web\PublicAssociatesController;
use App\Http\Controllers\Web\PublicAvailabilityController;
use App\Http\Controllers\Web\PublicBusinessShowController;
use App\Http\Controllers\Web\PublicContactController;
use App\Http\Controllers\Web\PublicDownloadFileController;
use App\Http\Controllers\Web\PublicDownloadsController;
use App\Http\Controllers\Web\PublicEventsController;
use App\Http\Controllers\Web\PublicEventShowController;
use App\Http\Controllers\Web\PublicFormController;
use App\Http\Controllers\Web\PublicFundraiserController;
use App\Http\Controllers\Web\PublicFundraiserDonateController;
use App\Http\Controllers\Web\PublicFundraiserDonationStatusController;
use App\Http\Controllers\Web\PublicFundraiserShowController;
use App\Http\Controllers\Web\PublicHomeController;
use App\Http\Controllers\Web\PublicLegalController;
use App\Http\Controllers\Web\PublicLegalShowController;
use App\Http\Controllers\Web\PublicMediaController;
use App\Http\Controllers\Web\PublicMediaShowController;
use App\Http\Controllers\Web\PublicMembersController;
use App\Http\Controllers\Web\PublicMemberShowController;
use App\Http\Controllers\Web\PublicNcdaBusinessShowController;
use App\Http\Controllers\Web\PublicNewsController;
use App\Http\Controllers\Web\PublicNewsShowController;
use App\Http\Controllers\Web\PublicNoticesController;
use App\Http\Controllers\Web\PublicNoticeShowController;
use App\Http\Controllers\Web\PublicPressReleasesController;
use App\Http\Controllers\Web\PublicPressReleaseShowController;
use App\Http\Controllers\Web\PublicProductShowController;
use App\Http\Controllers\Web\PublicRemittanceController;
use App\Http\Controllers\Web\PublicRemovalRequestController;
use App\Http\Controllers\Web\PublicServicesController;
use App\Http\Controllers\Web\PublicYouController;
use App\Http\Controllers\Web\RegisterSubmittedController;
use App\Http\Controllers\Web\SavingSchemesPublicController;
use App\Http\Controllers\Web\TenantCustomPageController;
use App\Http\Controllers\Web\TenantLegalController;
use App\Http\Controllers\Web\TenantSeoController;
use App\Http\Controllers\Web\TestStatusController;
use App\Http\Controllers\Web\User\NotificationsController;
use App\Http\Controllers\Web\User\WebPushTokenController;
use App\Livewire\Admin\Access\PermissionTable;
use App\Livewire\Admin\Access\RoleEdit;
use App\Livewire\Admin\Access\RoleTable;
use App\Livewire\Admin\Access\UserEdit;
use App\Livewire\Admin\Access\UserTable;
use App\Livewire\Admin\Accounting\CategoryManager;
use App\Livewire\Admin\Accounting\Dashboard;
use App\Livewire\Admin\Accounting\ReportPage;
use App\Livewire\Admin\Accounting\TransactionForm;
use App\Livewire\Admin\Accounting\TransactionTable;
use App\Livewire\Admin\Activities\ActivitiesHubPage;
use App\Livewire\Admin\Activities\ActivityForm;
use App\Livewire\Admin\AdBanner\AdBannerManagerPage;
use App\Livewire\Admin\Adr\ReportDetailPage;
use App\Livewire\Admin\Adr\ReportExportPage;
use App\Livewire\Admin\Adr\ReportListPage;
use App\Livewire\Admin\Alerts\AlertComposePage;
use App\Livewire\Admin\Alerts\AlertSettingsPage;
use App\Livewire\Admin\Alerts\AlertsListPage;
use App\Livewire\Admin\Announcements\AnnouncementBannerManager;
use App\Livewire\Admin\AppStoreDetailPage;
use App\Livewire\Admin\AppStorePage;
use App\Livewire\Admin\Associates\AssociatesPage;
use App\Livewire\Admin\Availability\AvailabilityFieldsPage;
use App\Livewire\Admin\Availability\AvailabilityNetworkForm;
use App\Livewire\Admin\Availability\AvailabilityNetworksPage;
use App\Livewire\Admin\Availability\AvailabilityReportsPage;
use App\Livewire\Admin\Availability\AvailabilitySubmissionsPage;
use App\Livewire\Admin\Billing\BillingPage as TenantBillingPage;
use App\Livewire\Admin\BusinessDirectory\BusinessDirectoryPage;
use App\Livewire\Admin\BusinessDirectory\Create;
use App\Livewire\Admin\BusinessDirectory\Detail;
use App\Livewire\Admin\Certificates\CertificateDesignerForm;
use App\Livewire\Admin\Certificates\CertificatesPage;
use App\Livewire\Admin\Chat\ChatDashboard as AdminChatDashboard;
use App\Livewire\Admin\Chat\ChatDetail as AdminChatDetail;
use App\Livewire\Admin\Chat\ChatReportQueue as AdminChatReportQueue;
use App\Livewire\Admin\Cms\AppManagePage;
use App\Livewire\Admin\Cms\AppSliderForm;
use App\Livewire\Admin\Cms\BoardMemberForm;
use App\Livewire\Admin\Cms\BoardMemberTable;
use App\Livewire\Admin\Cms\CmsPage;
use App\Livewire\Admin\Cms\ContactMessageTable;
use App\Livewire\Admin\Cms\EventCategoryForm;
use App\Livewire\Admin\Cms\EventForm as CmsEventForm;
use App\Livewire\Admin\Cms\EventPage;
use App\Livewire\Admin\Cms\EventRegistrationTable;
use App\Livewire\Admin\Cms\MenuBuilder;
use App\Livewire\Admin\Cms\NewsCategoryForm;
use App\Livewire\Admin\Cms\NewsForm as CmsNewsForm;
use App\Livewire\Admin\Cms\NewsPage;
use App\Livewire\Admin\Cms\NoticeForm as CmsNoticeForm;
use App\Livewire\Admin\Cms\NoticePage;
use App\Livewire\Admin\Cms\PressReleaseCategoryForm;
use App\Livewire\Admin\Cms\PressReleaseForm as CmsPressReleaseForm;
use App\Livewire\Admin\Cms\PressReleasePage;
use App\Livewire\Admin\Cms\RemovalRequestTable;
use App\Livewire\Admin\Cms\VisionPageEditor;
use App\Livewire\Admin\Downloads\DownloadForm;
use App\Livewire\Admin\Downloads\DownloadsPage;
use App\Livewire\Admin\Forms\FormBuilder;
use App\Livewire\Admin\Forms\FormsTable;
use App\Livewire\Admin\Forms\SubmissionsTable;
use App\Livewire\Admin\Fundraiser\CampaignForm;
use App\Livewire\Admin\Fundraiser\FundraiserPage;
use App\Livewire\Admin\Fundraiser\FundraiserReportsPage;
use App\Livewire\Admin\I18n\TerminologyManager;
use App\Livewire\Admin\IdCards\IdCardsPage;
use App\Livewire\Admin\Legal\LegalCategoryForm;
use App\Livewire\Admin\Legal\LegalDocumentForm;
use App\Livewire\Admin\Legal\LegalPage;
use App\Livewire\Admin\Loans\LoanDashboard;
use App\Livewire\Admin\Loans\LoanDetail;
use App\Livewire\Admin\Loans\LoanDueRemindersTable;
use App\Livewire\Admin\Loans\LoanForm;
use App\Livewire\Admin\Loans\LoanHistoryTable;
use App\Livewire\Admin\Loans\LoanTable;
use App\Livewire\Admin\Loans\OverdueLoanTable;
use App\Livewire\Admin\Loans\RepaymentForm;
use App\Livewire\Admin\Loans\Settings\NotificationRuleManager;
use App\Livewire\Admin\Loans\Settings\NotificationTimingSettings;
use App\Livewire\Admin\Loans\Settings\RepaymentFrequencyManager;
use App\Livewire\Admin\LocationAnalytics;
use App\Livewire\Admin\Mailbox\MailboxComposer;
use App\Livewire\Admin\Mailbox\MailboxMessageView;
use App\Livewire\Admin\Mailbox\MailboxPage;
use App\Livewire\Admin\Media\AlbumTable as MediaAlbumTable;
use App\Livewire\Admin\Medicines\CompanyForm;
use App\Livewire\Admin\Medicines\CompanyTable;
use App\Livewire\Admin\Medicines\GenericForm;
use App\Livewire\Admin\Medicines\GenericTable;
use App\Livewire\Admin\Medicines\IndicationForm;
use App\Livewire\Admin\Medicines\IndicationTable;
use App\Livewire\Admin\Medicines\MedicineForm;
use App\Livewire\Admin\Medicines\MedicinesPage;
use App\Livewire\Admin\Medicines\MedicineTable;
use App\Livewire\Admin\Medicines\SystemicForm;
use App\Livewire\Admin\Medicines\SystemicTable;
use App\Livewire\Admin\Medicines\TherapeuticForm;
use App\Livewire\Admin\Medicines\TherapeuticTable;
use App\Livewire\Admin\Medicines\UnitForm;
use App\Livewire\Admin\Medicines\UnitTable;
use App\Livewire\Admin\Membership\ImportBatchDocuments;
use App\Livewire\Admin\Membership\MemberForm as MembershipMemberForm;
use App\Livewire\Admin\Membership\MemberImport;
use App\Livewire\Admin\Membership\MembershipPage;
use App\Livewire\Admin\Membership\RequestDetail;
use App\Livewire\Admin\MembershipTypes\TypeForm;
use App\Livewire\Admin\Messaging\BulkSmsComposer;
use App\Livewire\Admin\Messaging\SmsTopupRequest;
use App\Livewire\Admin\NcdaBusinessDirectory\Create as NcdaBusinessDirectoryCreate;
use App\Livewire\Admin\NcdaBusinessDirectory\Detail as NcdaBusinessDirectoryDetail;
use App\Livewire\Admin\NcdaBusinessDirectory\NcdaBusinessDirectoryPage;
use App\Livewire\Admin\Notes\NotePage;
use App\Livewire\Admin\Payments\PaymentMethodForm;
use App\Livewire\Admin\Payments\PaymentsPage;
use App\Livewire\Admin\PriceList\PriceGridPage;
use App\Livewire\Admin\ProductListings\CategoriesPage;
use App\Livewire\Admin\ProductListings\Settings;
use App\Livewire\Admin\Professionals\ProfessionalCategoryCreate;
use App\Livewire\Admin\Professionals\ProfessionalCategoryEdit;
use App\Livewire\Admin\Professionals\ProfessionalCreate;
use App\Livewire\Admin\Professionals\ProfessionalEdit;
use App\Livewire\Admin\Professionals\ProfessionalShow;
use App\Livewire\Admin\Professionals\ProfessionalsPage;
use App\Livewire\Admin\Projects\ProjectsPage;
use App\Livewire\Admin\Recall\RecallPage;
use App\Livewire\Admin\Remittance\RemittanceEntriesPage;
use App\Livewire\Admin\Remittance\RemittanceEntryForm;
use App\Livewire\Admin\Remittance\RemittanceFieldsPage;
use App\Livewire\Admin\Remittance\RemittanceHub;
use App\Livewire\Admin\Remittance\RemittancePageForm;
use App\Livewire\Admin\Renewals\Dashboard as RenewalsDashboard;
use App\Livewire\Admin\Reports\ReportsPage;
use App\Livewire\Admin\SavingSchemes\SavingSchemeCategoryForm;
use App\Livewire\Admin\SavingSchemes\SavingSchemeForm;
use App\Livewire\Admin\SavingSchemes\SavingSchemesPage;
use App\Livewire\Admin\Services\CustomFieldsPage;
use App\Livewire\Admin\Services\ServiceForm;
use App\Livewire\Admin\Services\ServicesHub;
use App\Livewire\Admin\Services\ServicesPage;
use App\Livewire\Admin\Settings\SettingsPage;
use App\Livewire\Admin\SubOrgs\ContentApprovalQueue;
use App\Livewire\Admin\SubOrgs\SharingPolicyPage;
use App\Livewire\Admin\SubOrgs\SubOrgForm;
use App\Livewire\Admin\SubOrgs\SubOrgTable;
use App\Livewire\Admin\Support\TicketDetail as AdminSupportTicketDetail;
use App\Livewire\Admin\Support\TicketTable as AdminSupportTicketTable;
use App\Livewire\Admin\Todos\TodoPage;
use App\Livewire\Admin\Training\CategoryForm as TrainingCategoryForm;
use App\Livewire\Admin\Training\EnrollmentTable as TrainingEnrollmentTable;
use App\Livewire\Admin\Training\TrainingForm as AdminTrainingForm;
use App\Livewire\Admin\Training\TrainingPage;
use App\Livewire\Admin\Voting\PollForm;
use App\Livewire\Admin\Voting\PollList;
use App\Livewire\Admin\Voting\PollResults;
use App\Livewire\Public\RegistrationWizard;
use App\Livewire\User\Availability\NetworksPanel;
use App\Livewire\User\BusinessListing\Form;
use App\Livewire\User\Dashboard\DashboardTabs;
use App\Livewire\User\IdCard\Show as IdCardShow;
use App\Livewire\User\Invoices\Index;
use App\Livewire\User\Invoices\Show;
use App\Livewire\User\NcdaBusinessListing\Form as NcdaBusinessListingForm;
use App\Livewire\User\Support\TicketCenter;
use App\Models\MediaAlbum;
use App\Models\MemberType;
use App\Models\MemberTypeEntry;
use Illuminate\Support\Facades\Route;

Route::get('/', PublicHomeController::class)->name('public.home');

// Per-tenant SEO surfaces. Served on the tenant's canonical host (custom domain
// when verified, else subdomain) because url() is force-rooted there. Public,
// ungated — search engines must always be able to fetch them.
Route::get('/sitemap.xml', [TenantSeoController::class, 'sitemap'])
    ->name('public.sitemap');
Route::get('/robots.txt', [TenantSeoController::class, 'robots'])
    ->name('public.robots');

// Superadmin-authored per-tenant legal documents for the Google Play Store
// console. Dedicated, ALWAYS-PUBLIC, never-gated URLs that coexist with the
// tenant-admin website CMS pages (/privacy-policy, /terms-and-conditions) and
// the legal_documents module's /legal/{document:slug} compliance pages.
//
// MUST be registered BEFORE the module:legal_documents group below, otherwise
// the /legal/{document:slug} catch-all would shadow these two literal paths.
// Empty/missing doc still returns HTTP 200 (placeholder) so the store link
// never 404s.
Route::get('/legal/privacy-policy', [TenantLegalController::class, 'privacy'])
    ->name('public.legal.privacy-policy');
Route::get('/legal/terms-and-conditions', [TenantLegalController::class, 'terms'])
    ->name('public.legal.terms-and-conditions');

// Superadmin-authored per-tenant custom pages (central tenant_custom_pages
// table). Lives under the dedicated /pages/ prefix so slugs can never collide
// with other public first-segment paths. Draft pages 404.
Route::get('/pages/{slug}', [TenantCustomPageController::class, 'show'])
    ->where('slug', '[a-z0-9-]+')
    ->name('public.custom-page');

// The unified "You" page — the mobile bottom-nav "You" tab target. Always
// public and ungated: it is the member sign-in entry point for guests and the
// digital ID-card / account surface for signed-in members. It branches on auth
// state internally and never redirects into the /dashboard portal.
Route::get('/you', PublicYouController::class)->name('public.you');

// All public pages — gated by cms_pages module (when disabled, only minimal home is shown)
Route::middleware('module:cms_pages')->group(function (): void {
    Route::get('/news', PublicNewsController::class)->name('public.news');
    Route::get('/news/{news:slug}', PublicNewsShowController::class)->name('public.news.show');
    Route::get('/press-releases', PublicPressReleasesController::class)->name('public.press-releases');
    Route::get('/press-releases/{pressRelease:slug}', PublicPressReleaseShowController::class)->name('public.press-releases.show');
    Route::get('/notices', PublicNoticesController::class)->name('public.notices');
    Route::get('/notices/{notice}', PublicNoticeShowController::class)->name('public.notices.show');
    Route::get('/members', PublicMembersController::class)->name('public.members');
    Route::get('/members/{id}', PublicMemberShowController::class)
        ->whereNumber('id')->name('public.members.show');
    Route::get('/about', PublicAboutController::class)->name('public.about');
    Route::get('/associates', PublicAssociatesController::class)->name('public.associates');
    // Legacy CMS privacy/terms URLs now 301-redirect to the superadmin-authored
    // /legal/* surface (the single source of truth, auto-seeded per tenant). The
    // route NAMES are kept so existing route('public.privacy'|'public.terms')
    // callers (SEO sitemap/breadcrumbs, etc.) keep resolving.
    Route::get('/privacy-policy', fn () => redirect()->route('public.legal.privacy-policy', [], 301))->name('public.privacy');
    Route::get('/terms-and-conditions', fn () => redirect()->route('public.legal.terms-and-conditions', [], 301))->name('public.terms');
    Route::get('/contact', [PublicContactController::class, 'show'])->name('public.contact');
    Route::post('/contact', [PublicContactController::class, 'submit'])->name('public.contact.submit');

    // Account & data removal (Google Play data-deletion compliance). Each page
    // is additionally gated inside the controller by its AppSetting toggle.
    Route::get('/account-deletion', [PublicRemovalRequestController::class, 'show'])
        ->defaults('type', 'account')->name('public.account-deletion');
    Route::post('/account-deletion', [PublicRemovalRequestController::class, 'store'])
        ->defaults('type', 'account')->middleware('throttle:6,1')->name('public.account-deletion.submit');
    Route::get('/data-deletion', [PublicRemovalRequestController::class, 'show'])
        ->defaults('type', 'data')->name('public.data-deletion');
    Route::post('/data-deletion', [PublicRemovalRequestController::class, 'store'])
        ->defaults('type', 'data')->middleware('throttle:6,1')->name('public.data-deletion.submit');
});

// Media gallery — gated by media_gallery module
Route::middleware('module:media_gallery')->group(function (): void {
    Route::redirect('/gallery', '/media');
    Route::get('/media', PublicMediaController::class)->name('public.media');
    Route::get('/media/{mediaAlbum}-{slug?}', PublicMediaShowController::class)
        ->whereNumber('mediaAlbum')
        ->name('public.media.show');
});

// Events — gated by events module
Route::middleware('module:events')->group(function (): void {
    Route::get('/events', PublicEventsController::class)->name('public.events');
    Route::get('/events/{event:slug}', PublicEventShowController::class)->name('public.events.show');
});

// Downloads — gated by downloads module
Route::middleware('module:downloads')->group(function (): void {
    Route::get('/downloads', PublicDownloadsController::class)->name('public.downloads');
    Route::get('/downloads/{download}/file', PublicDownloadFileController::class)->name('public.downloads.file');
});

// Compliance & Regulation — gated by legal_documents module
Route::middleware('module:legal_documents')->group(function (): void {
    Route::get('/legal', PublicLegalController::class)->name('public.legal');
    Route::get('/legal/{document:slug}', PublicLegalShowController::class)->name('public.legal.show');
});

// Fundraiser — gated by fund_raiser module
Route::middleware('module:fund_raiser')->group(function (): void {
    Route::get('/fundraiser', PublicFundraiserController::class)->name('public.fundraiser');
    Route::get('/fundraiser/donations/{frDonation:reference_no}/status', PublicFundraiserDonationStatusController::class)->name('public.fundraiser.donation.status');
    Route::get('/fundraiser/{frCampaign:slug}', PublicFundraiserShowController::class)->name('public.fundraiser.show');
    Route::post('/fundraiser/{frCampaign:slug}/donate', [PublicFundraiserDonateController::class, 'store'])->name('public.fundraiser.donate');
});

// ID Card public verification
Route::get('/verify/id-card/{serial}', [IdCardVerificationController::class, 'show'])->name('id-card.verify');
Route::get('/verify/member/{identifier}', [MemberVerificationController::class, 'show'])->name('member.verify');

Route::post('/locale', [LocaleController::class, 'store'])->name('locale.store');

// Public CSRF token refresh — unauthenticated, always-on (no module gate).
// Livewire's 419 recovery fetches this on public pages (e.g. /register wizard)
// to get a fresh token without requiring an admin session.
Route::get('/session/csrf', fn () => response()->json(['token' => csrf_token()]))->name('session.csrf');

Route::middleware('module:cms_pages')->group(function (): void {
    Route::middleware('guest:web')->group(function (): void {
        Route::get('/login', [UserLoginController::class, 'show'])->name('login');
        Route::post('/login', [UserLoginController::class, 'login'])->name('login.submit');

        Route::get('/forgot-password', [ForgotPasswordController::class, 'showRequest'])->name('password.request');
        Route::post('/forgot-password', [ForgotPasswordController::class, 'sendOtp'])->name('password.email');
        Route::get('/forgot-password/reset', [ForgotPasswordController::class, 'showReset'])->name('password.reset.show');
        Route::post('/forgot-password/reset', [ForgotPasswordController::class, 'resetPassword'])->name('password.reset.store');

        Route::get('/register', RegistrationWizard::class)->name('register.show');

        Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google');
        Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');
    });

    Route::middleware('auth:web')->group(function (): void {
        Route::post('/logout', [UserLoginController::class, 'logout'])->name('logout');

        // The member's profile now IS the /you hub — the hero (with the avatar and
        // cover each independently editable), the membership summary and the details
        // form all render there. /dashboard/profile is therefore no longer a page.
        //
        // It survives as a REDIRECT, and the route NAME is deliberately kept, because
        // `dashboard.profile.index` is referenced from a dozen places that must not
        // 404: the member dashboard tabs, the ID-card page, both business-listing
        // "blocked" screens, the bottom-nav fallback chain, the sidebar's member
        // branch (AdminNavBuilder), MenuTree's route→module map, and any bookmark or
        // e-mail a member already holds. Deleting the name would turn every one of
        // those into a RouteNotFoundException — a far worse bug than the one this
        // change fixes. `route('dashboard')` has the same contract (RegistrationWizard,
        // the login redirect, eSewa's failure path, errors/403) and now points straight
        // at /you rather than hopping through /dashboard/profile.
        Route::redirect('/dashboard', '/you')->name('dashboard');
        Route::redirect('/dashboard/profile', '/you')->name('dashboard.profile.index');

        // Digital ID card page. Full-page Livewire component that renders the
        // signed-in member's OWN admin-issued card (member derived from auth — no
        // id in the request, so no IDOR): the real rendered front/back PNGs, with
        // friendly "being prepared" / "not available" states and a clearly-badged
        // profile PREVIEW for a verified member who has no issue yet. Any
        // authenticated user may open it and gets a friendly state — never a
        // 403/500, never someone else's card. Nav visibility is decided by
        // App\Support\Members\MemberIdCardAccess::canSee() (has-a-card OR verified).
        Route::get('/dashboard/id-card', IdCardShow::class)->name('dashboard.id-card');

        // Member-scoped stream of ONE face of the member's own current card.
        //
        // NO IDENTIFIER IN THE URL: {side} is whitelisted to front|back and the
        // issue is resolved purely from auth('web')->user()->member, so member A
        // and member B fetch the byte-identical URL and each receive only their
        // own bytes. There is nothing to tamper with. The controller additionally
        // re-asserts recipient_type/recipient_id/visible_to_member and 404s on
        // every miss (never 403 — that would confirm the resource exists).
        //
        // WHY A ROUTE AND NOT base64 IN THE PAGE: the faces live on the `private`
        // disk, and inlining two ~1 MB PNGs as data: URIs would push ~2.7 MB of
        // base64 into the component HTML — which Livewire re-serialises into every
        // snapshot, on a page that polls. Streaming keeps the HTML small, lets the
        // browser cache each face, and makes Download a native attachment.
        // `?download=1` selects Content-Disposition: attachment; the <img> tags omit
        // it and get an inline response. Declared AFTER the page route above, so
        // it can never shadow it.
        Route::get('/dashboard/id-card/{side}', MemberIdCardImageController::class)
            ->where('side', 'front|back')
            ->name('dashboard.id-card.image');

        // Member self-service dashboard with Overview / Payments / Renewal tabs.
        // Full-page Livewire (DashboardTabs) mirroring the admin PaymentsPage tab
        // pattern: the member sees their OWN membership overview, ownership-scoped
        // invoices/payment status (Payments tab reuses User\Invoices\Index), and
        // their renewal term + upcoming-if-invoiced renewal invoice (Renewal tab
        // reuses RenewalService). No id in the request — member derived from auth,
        // so there is no IDOR surface. {tab} is whitelisted to the three tabs.
        Route::get('/dashboard/overview/{tab?}', DashboardTabs::class)
            ->where('tab', 'overview|payments|renewal')
            ->name('dashboard.overview');

        // Member in-app notification feed (bell -> full page). Renders the
        // App\Livewire\User\Notifications\Feed component for web members.
        Route::get('/dashboard/notifications', NotificationsController::class)->name('dashboard.notifications.index');

        // User invoice/payment self-service. The Livewire components already
        // exist and enforce per-user ownership in mount(); these routes wire up
        // the names referenced by the dashboard, invoice list, renewal job, and
        // the PaymentReceived listener (route('dashboard.payments.show', $invoiceId)).
        Route::get('/dashboard/invoices', Index::class)->name('dashboard.invoices.index');
        Route::get('/dashboard/invoices/{invoice}', Show::class)->name('dashboard.payments.show');

        // Member self-service support ticket center. Full-page Livewire
        // (TicketCenter) already scopes tickets/messages to Auth::id() in its
        // own queries — no id in the request, so no IDOR surface. Sits beside
        // the invoices routes in the same member-auth group.
        Route::get('/dashboard/support', TicketCenter::class)->name('dashboard.support.index');

        // Registration confirmation — reachable by the freshly-logged-in applicant.
        // A controller (not a bare Route::view) so the page can reflect the
        // applicant's actual review/payment status instead of a static stub.
        Route::get('/register/submitted', RegisterSubmittedController::class)->name('register.submitted');

        // Browser web-push (FCM web) token registration for the portal user.
        // Writes to the same device_tokens table the mobile app uses so the
        // existing PushNotifier send path delivers to the browser too. Web
        // route (session cookie + CSRF) — not an /api/v1 change.
        Route::post('/dashboard/web-push/token', [WebPushTokenController::class, 'store'])
            ->name('user.web-push.token.store');
        Route::delete('/dashboard/web-push/token/{token}', [WebPushTokenController::class, 'destroy'])
            ->name('user.web-push.token.destroy');
    });
});

// Member self-service for the business directory listing.
// Auth-gated (web guard) and module-gated (module:business_directory).
Route::middleware(['auth:web', 'module:business_directory'])->group(function (): void {
    Route::get('/you/my-business-listing', Form::class)
        ->name('user.business-listing.form');
});

// Member self-service for the NCDA business directory listing (fork of the
// business_directory member self-service above). Auth-gated (web guard) and
// module-gated (module:ncda_business_directory).
Route::middleware(['auth:web', 'module:ncda_business_directory'])->group(function (): void {
    Route::get('/you/my-directory-listing', NcdaBusinessListingForm::class)
        ->name('user.ncda-business-listing.form');
});

// Member self-service for product listings.
// Auth-gated (web guard) and module-gated (module:product_listings).
Route::middleware(['auth:web', 'module:product_listings'])->group(function (): void {
    Route::get('/you/products', App\Livewire\User\ProductListings\Index::class)->name('user.products.index');
});

// Member self-service for Availability Networks (Phase 2, Tasks 5-6): view
// joinable networks + submit/update availability. Auth-gated (web guard) and
// module-gated (module:availability_networks).
Route::middleware(['auth:web', 'module:availability_networks'])->group(function (): void {
    Route::get('/you/availability', NetworksPanel::class)
        ->name('user.availability.index');
});

// Public business directory (Phase 6 / Task 18).
// Anonymous browsing of active listings; module-gated and individually
// kill-switched via app_settings.business_directory.public_enabled.
Route::middleware('module:business_directory')->group(function (): void {
    Route::get('/businesses', App\Livewire\Public\BusinessDirectory\Index::class)
        ->name('public.business-directory.index');
    Route::get('/businesses/{listing:slug}', PublicBusinessShowController::class)
        ->name('public.business-directory.show');
});

// Public NCDA business directory (fork of the public business directory
// above). Anonymous browsing of active listings; module-gated and
// individually kill-switched via app_settings.ncda_business_directory.public_enabled.
Route::middleware('module:ncda_business_directory')->group(function (): void {
    Route::get('/directory', App\Livewire\Public\NcdaBusinessDirectory\Index::class)
        ->name('public.ncda-business-directory.index');
    Route::get('/directory/{listing:slug}', PublicNcdaBusinessShowController::class)
        ->name('public.ncda-business-directory.show');
});

// Public product listings catalogue (Task 13).
// Anonymous browsing of active listings; module-gated and individually
// kill-switched via app_settings.product_listings.public_enabled.
Route::middleware('module:product_listings')->group(function (): void {
    Route::get('/products', App\Livewire\Public\ProductListings\Index::class)->name('public.products.index');
    Route::get('/products/{product}', PublicProductShowController::class)
        ->whereNumber('product')->name('public.products.show');
});

// Public professionals directory.
Route::middleware('module:professionals')->group(function (): void {
    Route::get('/professionals', [ProfessionalsPublicController::class, 'index'])->name('public.professionals.index');
    Route::get('/professionals/{id}', [ProfessionalsPublicController::class, 'show'])->whereNumber('id')->name('public.professionals.show');
});

// Public saving schemes catalogue.
Route::middleware('module:saving_schemes')->group(function (): void {
    Route::get('/saving-schemes', [SavingSchemesPublicController::class, 'index'])->name('public.saving-schemes.index');
    Route::get('/saving-schemes/{id}', [SavingSchemesPublicController::class, 'show'])->whereNumber('id')->name('public.saving-schemes.show');
});

// Activities — public "Our Works" catalogue.
Route::middleware('module:activities')->prefix('our-works')->name('public.activities.')->group(function (): void {
    Route::get('/', [PublicActivitiesController::class, 'index'])->name('index');
    Route::get('/{slug}', [PublicActivitiesController::class, 'show'])->name('show');
});

// Services — public catalogue (table only, no detail page).
Route::middleware('module:services')->prefix('services')->name('public.services.')->group(function (): void {
    Route::get('/', [PublicServicesController::class, 'index'])->name('index');
});

// Remittance — public provider card grid (no detail page).
Route::middleware('module:remittance')->prefix('remittance')->name('public.remittance.')->group(function (): void {
    Route::get('/', [PublicRemittanceController::class, 'index'])->name('index');
});

// Availability Networks — public Nepal district choropleth + district-wise
// list per network (Phase 3, Task 3), plus the lazy per-district drill-down
// AJAX endpoint (Phase 3, Task 4). The deeper `/{slug}/districts/{code}` path
// never collides with the single-segment `/{network:slug}` show route above.
Route::middleware('module:availability_networks')->prefix('availability')->name('public.availability.')->group(function (): void {
    Route::get('/', [PublicAvailabilityController::class, 'index'])->name('index');
    Route::get('/{network:slug}', [PublicAvailabilityController::class, 'show'])->where('network', '[a-z0-9-]+')->name('show');
    Route::get('/{network:slug}/districts/{code}', [PublicAvailabilityController::class, 'districts'])
        ->where('network', '[a-z0-9-]+')->where('code', '[A-Za-z_]+')
        ->middleware('throttle:60,1')->name('districts');
});

// Form Generator — public intake (anonymous, server-rendered, vanilla JS).
// Gated by module:form_generator; the POST + cascade endpoints are throttled.
// The /forms/locations/* cascade routes MUST come BEFORE the {form:slug}
// route so the slug binding never swallows them. Verified /forms is free in
// the public group (the admin builder lives at admin/forms; the medicines
// lookup is /medicines/forms via that module's prefix).
Route::middleware('module:form_generator')->group(function (): void {
    Route::get('/forms/locations/districts', [FormLocationController::class, 'districts'])
        ->middleware('throttle:60,1')->name('public.forms.locations.districts');
    Route::get('/forms/locations/local-levels', [FormLocationController::class, 'localLevels'])
        ->middleware('throttle:60,1')->name('public.forms.locations.local-levels');

    Route::get('/forms/{form:slug}', [PublicFormController::class, 'show'])
        ->name('public.forms.show');
    Route::post('/forms/{form:slug}', [PublicFormController::class, 'submit'])
        ->middleware('throttle:10,1')->name('public.forms.submit');
});

// Public recall notices — anonymous browsing of published recall notices.
Route::middleware('module:recall_reporting')->group(function (): void {
    Route::get('/recalls', App\Livewire\Public\Recalls\Index::class)
        ->name('public.recalls.index');
    Route::get('/recalls/{recall}', App\Livewire\Public\Recalls\Show::class)
        ->name('public.recalls.show');
});

// Medicines — front website.
//
// Every page carries its §7.3 visibility flag as MIDDLEWARE, not as a view
// condition: an off flag must make the DATA unreachable, and a controller that
// runs and then declines to paint has already read the rows. `medicines.visible`
// lets any logged-in viewer through — the flags gate anonymous visitors only.
Route::middleware('module:medicines')->prefix('medicines')->name('frontend.medicines.')->group(function (): void {
    // GENERIC-FIRST (§9): the library lists GENERICS, not brands. Its flag is
    // therefore `generic_library`, not `brands`.
    Route::get('/', [MedicinesPageController::class, 'index'])
        ->middleware('medicines.visible:generic_library')->name('index');
    // MUST stay ABOVE `/{slug}`: that route is a catch-all and would otherwise
    // swallow "definitions" as a brand slug (→ 404 on a page that exists).
    Route::get('/definitions', MedicineDefinitionsController::class)
        ->middleware('medicines.visible:definitions')->name('definitions');
    Route::get('/companies/{slug}', [MedicinesPageController::class, 'company'])
        ->middleware('medicines.visible:companies')->name('company');
    Route::get('/generics/{slug}', [MedicinesPageController::class, 'generic'])
        ->middleware('medicines.visible:generic_library')->name('generic');
    // MUST stay BELOW the literal two-segment routes above: `/{slug}/suppliers`
    // would otherwise match `/generics/suppliers` with slug="generics". Its own
    // catch-all risk is nil against `/{slug}` (different segment count).
    Route::get('/{slug}/suppliers', [MedicinesPageController::class, 'suppliers'])
        ->middleware('medicines.visible:supplier_directory')->name('suppliers');
    Route::get('/{slug}', [MedicinesPageController::class, 'show'])
        ->middleware('medicines.visible:brands')->name('show');
});

Route::middleware(['guest:admin', 'check-blocked-ip:admin'])->group(function (): void {
    Route::get('/admin/login', [AdminLoginController::class, 'show'])->name('admin.login.show');
    Route::post('/admin/login', [AdminLoginController::class, 'login'])->name('admin.login.submit');
});

// One-shot login from a self-service signup verification (Phase 5).
// Resolves outside the admin guest/auth groups because it bridges the two.
Route::get('/auth/signup-login/{token}', SignupLoginController::class)
    ->where('token', '[A-Fa-f0-9]+')
    ->middleware('throttle:10,1')
    ->name('admin.signup-login');

// Impersonation handshake from the central superadmin panel (Phase 6).
// Anonymous endpoint — token is short-lived and validated centrally.
Route::get('/admin/impersonate', [ImpersonationController::class, 'consume'])
    ->middleware('throttle:30,1')
    ->name('admin.impersonate.consume');
Route::post('/admin/impersonate/end', [ImpersonationController::class, 'end'])
    ->middleware('auth:admin')
    ->name('admin.impersonate.end');

// Dynamic per-tenant PWA manifest for the installable admin web app. No auth
// required (a manifest is a static descriptor with no sensitive data) but it
// lives in the tenant context so the name/icons resolve per-tenant.
Route::get('/admin/manifest.webmanifest', PwaManifestController::class)
    ->name('admin.pwa.manifest');

// The per-session password-hash check for the admin guard needs NO extra
// middleware here: `auth:admin` calls shouldUse('admin'), which makes `admin` the
// DEFAULT guard, and this whole file is wrapped in the `web` group (routes/tenant.php),
// where bootstrap/app.php's $middleware->authenticateSessions() registered the stock
// Illuminate\Session\Middleware\AuthenticateSession. Priority runs Authenticate
// before it, so it keys on `password_hash_admin` and an admin password change
// (App\Http\Controllers\Admin\PasswordController → Auth::guard('admin')->
// logoutOtherDevices()) tears down the admin's OTHER live browser sessions on their
// next request while the current one survives. It is self-healing (stamps the hash on
// first sight), so existing admin sessions are not force-logged-out after deploy.
// Do NOT re-add a guard-specific clone — see the long comment in bootstrap/app.php.
Route::middleware(['auth:admin'])->group(function (): void {
    Route::post('/admin/logout', [AdminLoginController::class, 'logout'])->name('admin.logout');
    // Lightweight token refresh for the front-end CSRF-recovery flow: when an
    // admin's session token has gone stale (e.g. a form/modal left open past the
    // session lifetime), the Livewire 419 handler fetches a fresh token here so
    // the next submit succeeds instead of dead-ending on a "session expired"
    // toast that loses unsaved work. Behind auth:admin, so a genuinely dead
    // session returns 401/redirect and the UI prompts a re-login instead.
    Route::get('/admin/session/csrf', fn () => response()->json(['token' => csrf_token()]))
        ->name('admin.session.csrf');
    Route::patch('/admin/password', [PasswordController::class, 'update'])
        ->middleware('block-during-impersonation')
        ->name('admin.password.update');
    Route::get('/admin', DashboardController::class)
        ->middleware('admin.permission:admin.dashboard.view')
        ->name('admin.dashboard');

    Route::get('/admin/membership/{tab?}', MembershipPage::class)
        ->middleware('admin.permission:membership.members.manage')
        ->where('tab', 'members|requests|types|registered')
        ->name('admin.membership.index');

    // Streaming CSV exports for the members roster + registered-users tabs.
    // These are plain GET controllers (NOT Livewire actions): the two tables are
    // the largest row sets in the app, and Livewire 3 base64-buffers any file
    // response an action returns into the AJAX payload → OOM. The Livewire tables
    // redirect here, gated by the same permission as the host page. The paths sit
    // under /export/* so they never collide with the {tab?} host above (whose tab
    // is a single whitelisted segment).
    Route::get('/admin/membership/export/members', [MembershipExportController::class, 'members'])
        ->middleware('admin.permission:membership.members.manage')
        ->name('admin.membership.export.members');
    Route::get('/admin/membership/export/registered-users', [MembershipExportController::class, 'registeredUsers'])
        ->middleware('admin.permission:membership.members.manage')
        ->name('admin.membership.export.registered-users');

    // Curated member-type entry CRUD, hosted from the Membership page's
    // "Member Types" dropdown. Gated by member_types.manage_entries (mirrors
    // the EntryForm/EntryTable component-level checks). The {memberType} param
    // binds by id; create takes only the type, edit takes the type + entry.
    Route::get('/admin/member-types/{memberType}/entries/create', function (MemberType $memberType) {
        return view('admin.member-types.entries.create', ['memberType' => $memberType]);
    })
        ->whereNumber('memberType')
        ->middleware('admin.permission:member_types.manage_entries')
        ->name('admin.member-types.entries.create');
    Route::get('/admin/member-types/{memberType}/entries/{entry}/edit', function (MemberType $memberType, MemberTypeEntry $entry) {
        return view('admin.member-types.entries.edit', ['memberType' => $memberType, 'entry' => $entry]);
    })
        ->whereNumber('memberType')
        ->whereNumber('entry')
        ->middleware('admin.permission:member_types.manage_entries')
        ->name('admin.member-types.entries.edit');

    Route::get('/admin/members/requests/{membershipRequest}', RequestDetail::class)
        ->middleware('admin.permission:membership.requests.review')
        ->name('admin.members.requests.show');
    Route::get('/admin/membership/types/create', function () {
        return view('admin.membership.types.create');
    })
        ->middleware('admin.permission:membership.types.manage')
        ->name('admin.membership.types.create');
    Route::get('/admin/membership/types/{membershipType}/edit', TypeForm::class)
        ->whereNumber('membershipType')
        ->middleware('admin.permission:membership.types.manage')
        ->name('admin.membership.types.edit');

    Route::get('/admin/support/tickets', AdminSupportTicketTable::class)
        ->middleware('admin.permission:support.tickets.manage')
        ->name('admin.support.tickets.index');

    Route::get('/admin/support/tickets/{supportTicket}', AdminSupportTicketDetail::class)
        ->whereNumber('supportTicket')
        ->middleware('admin.permission:support.tickets.manage')
        ->name('admin.support.tickets.show');

    // Chats
    Route::middleware('module:chats')->group(function (): void {
        Route::get('/admin/chats', AdminChatDashboard::class)
            ->middleware('admin.permission:chats.manage')
            ->name('admin.chats.index');
        // Moderation queue (AC-UGC-2). Declared before chats/{chat} so the
        // literal `reports` segment is not captured by the {chat} wildcard.
        Route::get('/admin/chats/reports', AdminChatReportQueue::class)
            ->middleware('admin.permission:chats.manage')
            ->name('admin.chats.reports');
        Route::get('/admin/chats/{chat}', AdminChatDetail::class)
            ->whereNumber('chat')
            ->middleware('admin.permission:chats.manage')
            ->name('admin.chats.show');
    });

    Route::get('/admin/app-store', AppStorePage::class)
        ->middleware('admin.permission:settings.manage')
        ->name('admin.app-store');

    Route::get('/admin/app-store/{module}', AppStoreDetailPage::class)
        ->middleware('admin.permission:settings.manage')
        ->name('admin.app-store.detail');

    // Terminology override editor (dynamic i18n) — tenant-scope translation overrides.
    Route::get('/admin/terminology', TerminologyManager::class)
        ->middleware('admin.permission:settings.terminology.manage')
        ->name('admin.terminology');

    Route::get('/admin/settings/{tab?}', SettingsPage::class)
        ->middleware('admin.permission:settings.manage')
        ->where('tab', 'general|theme|mail|integrations|documents|registration-fields|membership|security|configuration|guest-access|location|chat|business-directory|business-directory-fields|visibility|payment')
        ->name('admin.settings');
    Route::get('/admin/location-analytics', LocationAnalytics::class)
        ->middleware('admin.permission:reports.financial.view')
        ->name('admin.location.analytics');
    Route::get('/admin/certificates/templates/create', CertificateDesignerForm::class)
        ->middleware('admin.permission:certificates.design')
        ->name('admin.certificates.templates.create');
    Route::get('/admin/certificates/templates/{template}/edit', CertificateDesignerForm::class)
        ->middleware('admin.permission:certificates.design')
        ->whereNumber('template')
        ->name('admin.certificates.templates.edit');
    Route::get('/admin/certificates/{tab?}', CertificatesPage::class)
        ->middleware('admin.permission:certificates.design')
        ->where('tab', 'design|generate')
        ->name('admin.certificates.index');
    Route::get('/admin/certificates/issues/{issue}/download', CertificateDownloadController::class)
        ->middleware('admin.permission:certificates.generate')
        ->whereNumber('issue')
        ->name('admin.certificates.download');
    Route::get('/admin/certificates/issues/{issue}/view', [CertificateDownloadController::class, 'view'])
        ->middleware('admin.permission:certificates.generate')
        ->whereNumber('issue')
        ->name('admin.certificates.view');
    Route::get('/admin/certificates/issues/{issue}/download-pdf', [CertificateDownloadController::class, 'downloadPdf'])
        ->middleware('admin.permission:certificates.generate')
        ->whereNumber('issue')
        ->name('admin.certificates.download-pdf');
    // Bulk zip of selected READY certificates' PNG+PDF (?ids[]=1&ids[]=2...). A plain
    // GET controller — NOT a Livewire action — so the archive streams straight through
    // PHP-FPM instead of being base64-buffered into the Livewire AJAX payload, and it
    // zips via addFile() streaming rather than addFromString() (see
    // CertificateDownloadController::bulkDownload()). Gated on the SAME
    // certificates.generate permission as the per-issue downloads above. Its URI has a
    // different segment shape than issues/{issue}/download (`issues/bulk-download` vs
    // `issues/{issue}/download`, and {issue} is whereNumber), so there is no ambiguity.
    Route::get('/admin/certificates/issues/bulk-download', [CertificateDownloadController::class, 'bulkDownload'])
        ->middleware('admin.permission:certificates.generate')
        ->name('admin.certificates.bulk-download');

    // Training module — admin
    Route::middleware('module:training')->prefix('admin/training')->name('admin.training.')->group(function (): void {
        // Tabbed host: programs + categories tabs (replaces the two separate pages).
        Route::get('/{tab?}', TrainingPage::class)
            ->middleware('admin.permission:training.manage')
            ->where('tab', 'programs|categories')
            ->name('index');
        Route::get('/create', AdminTrainingForm::class)
            ->middleware('admin.permission:training.manage')
            ->name('create');
        Route::get('/categories/create', TrainingCategoryForm::class)
            ->middleware('admin.permission:training.manage')
            ->name('categories.create');
        Route::get('/categories/{id}/edit', TrainingCategoryForm::class)
            ->middleware('admin.permission:training.manage')
            ->whereNumber('id')
            ->name('categories.edit');
        // Back-compat: the old standalone categories list URL now lands on the
        // categories tab. The name is kept because existing views link to it.
        Route::get('/categories', fn () => redirect()->route('admin.training.index', ['tab' => 'categories']))
            ->middleware('admin.permission:training.manage')
            ->name('categories');
        Route::get('/{id}/edit', AdminTrainingForm::class)
            ->middleware('admin.permission:training.manage')
            ->whereNumber('id')
            ->name('edit');
        Route::get('/{trainingId}/enrollments', TrainingEnrollmentTable::class)
            ->middleware('admin.permission:training.manage')
            ->whereNumber('trainingId')
            ->name('enrollments');
    });

    // Medicines module — admin
    Route::middleware('module:medicines')->prefix('admin/medicines')->name('admin.medicines.')->group(function (): void {
        // Tabbed host (Medicine Catalog v2, spec §8). Row-1 tabs are
        // generics|brands|settings; row-2 sub-tabs ride the `?subTab=` query
        // string (MedicinesPage::$subTab), NOT the path.
        //
        // The trailing names (overview…import) are the PRE-v2 tab names, kept in
        // the whitelist so old bookmarks and MedicineForm's `['tab' => 'medicines']`
        // redirect still resolve; MedicinesPage::LEGACY_TABS maps each onto its
        // new (tab, subTab) pair.
        //
        // Anything not in this regex 404s — add every new row-1 tab name here.
        //
        // The host admits ANY medicines.* permission and lets MedicinesPage::TABS
        // do the real gating (it 403s when the admin may see no tab at all).
        // Gating the host on `medicines.manage` alone would lock an admin who
        // holds only `medicines.settings` out of the page entirely, even though
        // their tab is right there.
        //
        // `medicines.import` is deliberately absent from both the permission list
        // and the regex: the CSV import feature was deleted, and the permission
        // itself is revoked by a tenant migration. Re-adding either would
        // advertise an HTTP surface that no longer has a component behind it.
        Route::get('/{tab?}', MedicinesPage::class)
            ->middleware('admin.permission:medicines.manage,medicines.moderate,medicines.settings')
            ->where('tab', 'definitions|generics|brands|settings|overview|medicines|companies|classification|indications|lookups')
            ->name('index');

        // Medicines (the entity)
        Route::get('/medicines', MedicineTable::class)
            ->middleware('admin.permission:medicines.manage')->name('medicines.index');
        Route::get('/medicines/create', MedicineForm::class)
            ->middleware('admin.permission:medicines.manage')->name('medicines.create');
        Route::get('/medicines/{id}/edit', MedicineForm::class)
            ->middleware('admin.permission:medicines.manage')->whereNumber('id')->name('medicines.edit');

        // Generics
        Route::get('/generics', GenericTable::class)
            ->middleware('admin.permission:medicines.manage')->name('generics.index');
        Route::get('/generics/create', GenericForm::class)
            ->middleware('admin.permission:medicines.manage')->name('generics.create');
        Route::get('/generics/{id}/edit', GenericForm::class)
            ->middleware('admin.permission:medicines.manage')->whereNumber('id')->name('generics.edit');

        // Companies
        Route::get('/companies', CompanyTable::class)
            ->middleware('admin.permission:medicines.manage')->name('companies.index');
        Route::get('/companies/create', CompanyForm::class)
            ->middleware('admin.permission:medicines.manage')->name('companies.create');
        Route::get('/companies/{id}/edit', CompanyForm::class)
            ->middleware('admin.permission:medicines.manage')->whereNumber('id')->name('companies.edit');

        // Classification
        Route::get('/systemics', SystemicTable::class)
            ->middleware('admin.permission:medicines.manage')->name('systemics.index');
        Route::get('/systemics/create', SystemicForm::class)
            ->middleware('admin.permission:medicines.manage')->name('systemics.create');
        Route::get('/systemics/{id}/edit', SystemicForm::class)
            ->middleware('admin.permission:medicines.manage')->whereNumber('id')->name('systemics.edit');

        Route::get('/therapeutics', TherapeuticTable::class)
            ->middleware('admin.permission:medicines.manage')->name('therapeutics.index');
        Route::get('/therapeutics/create', TherapeuticForm::class)
            ->middleware('admin.permission:medicines.manage')->name('therapeutics.create');
        Route::get('/therapeutics/{id}/edit', TherapeuticForm::class)
            ->middleware('admin.permission:medicines.manage')->whereNumber('id')->name('therapeutics.edit');

        Route::get('/indications', IndicationTable::class)
            ->middleware('admin.permission:medicines.manage')->name('indications.index');
        Route::get('/indications/create', IndicationForm::class)
            ->middleware('admin.permission:medicines.manage')->name('indications.create');
        Route::get('/indications/{id}/edit', IndicationForm::class)
            ->middleware('admin.permission:medicines.manage')->whereNumber('id')->name('indications.edit');

        // Units — `units` absorbed the retired `medicine_forms` + `pack_sizes`
        // lookups (the quantity half of a pack size now lives in
        // `medicine_prices.qty`). The old /forms and /pack-sizes routes retired
        // with their components.
        Route::get('/units', UnitTable::class)
            ->middleware('admin.permission:medicines.manage')->name('units.index');
        Route::get('/units/create', UnitForm::class)
            ->middleware('admin.permission:medicines.manage')->name('units.create');
        Route::get('/units/{id}/edit', UnitForm::class)
            ->middleware('admin.permission:medicines.manage')->whereNumber('id')->name('units.edit');

        // Import (added in Task 25)
    });

    Route::middleware('module:professionals')
        ->prefix('admin/professionals')
        ->name('admin.professionals.')
        ->group(function (): void {
            // Tabbed host: professionals + categories tabs.
            Route::get('/{tab?}', ProfessionalsPage::class)
                ->name('index')
                ->where('tab', 'professionals|categories')
                ->middleware('admin.permission:professionals.view');

            Route::get('/create', ProfessionalCreate::class)
                ->name('create')->middleware('admin.permission:professionals.manage');

            Route::get('/{id}/edit', ProfessionalEdit::class)
                ->name('edit')->whereNumber('id')
                ->middleware('admin.permission:professionals.manage');

            Route::get('/{id}', ProfessionalShow::class)
                ->name('show')->whereNumber('id')
                ->middleware('admin.permission:professionals.view');

            Route::get('/categories/create', ProfessionalCategoryCreate::class)
                ->name('categories.create')->middleware('admin.permission:professionals.manage');

            Route::get('/categories/{id}/edit', ProfessionalCategoryEdit::class)
                ->name('categories.edit')->whereNumber('id')
                ->middleware('admin.permission:professionals.manage');
        });

    Route::middleware('module:saving_schemes')
        ->prefix('admin/saving-schemes')
        ->name('admin.saving-schemes.')
        ->group(function (): void {
            // Specific routes FIRST so the /{tab?} catch-all does not swallow them.
            Route::get('/create', SavingSchemeForm::class)
                ->name('create')->middleware('admin.permission:saving_schemes.create');
            Route::get('/{schemeId}/edit', SavingSchemeForm::class)
                ->name('edit')->whereNumber('schemeId')->middleware('admin.permission:saving_schemes.update');

            Route::get('/categories/create', SavingSchemeCategoryForm::class)
                ->name('categories.create')->middleware('admin.permission:saving_schemes.create');
            Route::get('/categories/{categoryId}/edit', SavingSchemeCategoryForm::class)
                ->name('categories.edit')->whereNumber('categoryId')->middleware('admin.permission:saving_schemes.update');
            Route::get('/categories', SavingSchemesPage::class)
                ->name('categories.index')->middleware('admin.permission:saving_schemes.view')
                ->defaults('tab', 'categories');

            // Catch-all tabbed host LAST, constrained to the two valid tabs.
            Route::get('/{tab?}', SavingSchemesPage::class)
                ->where('tab', 'schemes|categories')
                ->name('index')->middleware('admin.permission:saving_schemes.view');
        });

    // Form Generator module — admin (build forms, collect submissions).
    Route::middleware('module:form_generator')
        ->prefix('admin/forms')
        ->name('admin.forms.')
        ->group(function (): void {
            // Specific routes FIRST so the {form} slug binding never swallows them.
            Route::get('/create', FormBuilder::class)
                ->name('create')->middleware('admin.permission:form_generator.create');

            // Trix image uploads for the rich-text bilingual description editors.
            // Gated by form_generator.update (the same ability that guards saving
            // a form's meta). Static path, declared before the {form} slug routes
            // so the slug binding never swallows it.
            Route::post('/description-uploads', FormDescriptionUploadController::class)
                ->name('description-uploads')->middleware('admin.permission:form_generator.update');

            Route::get('/{form}/edit', FormBuilder::class)
                ->name('edit')->middleware('admin.permission:form_generator.update');

            // Phase 4 — reporting / export. The export route is declared BEFORE the
            // bare submissions route so the more specific path wins; both sit under
            // the {form} segment after the static /create above.
            Route::get('/{form}/submissions/export', FormSubmissionExportController::class)
                ->name('submissions.export')->middleware('admin.permission:form_generator.submissions.export');

            Route::get('/{form}/submissions', SubmissionsTable::class)
                ->name('submissions')->middleware('admin.permission:form_generator.submissions.view');

            Route::get('/', FormsTable::class)
                ->name('index')->middleware('admin.permission:form_generator.view');
        });

    // Backward-compatible redirects for old certificate URLs
    Route::get('/admin/certificates/design', fn () => redirect()->route('admin.certificates.index', ['tab' => 'design']))
        ->name('admin.certificates.design');
    Route::get('/admin/certificates/generate', fn () => redirect()->route('admin.certificates.index', ['tab' => 'generate']))
        ->name('admin.certificates.generate');

    // ID Cards module
    Route::get('/admin/id-cards/issues/{issue}/download', IdCardDownloadController::class)
        ->middleware('admin.permission:id_cards.generate')
        ->whereNumber('issue')
        ->name('admin.id-cards.download');
    Route::get('/admin/id-cards/issues/{issue}/download-back', [IdCardDownloadController::class, 'downloadBack'])
        ->middleware('admin.permission:id_cards.generate')
        ->whereNumber('issue')
        ->name('admin.id-cards.download-back');
    Route::get('/admin/id-cards/issues/{issue}/view', [IdCardDownloadController::class, 'view'])
        ->middleware('admin.permission:id_cards.generate')
        ->whereNumber('issue')
        ->name('admin.id-cards.view');
    Route::get('/admin/id-cards/issues/{issue}/view-back', [IdCardDownloadController::class, 'viewBack'])
        ->middleware('admin.permission:id_cards.generate')
        ->whereNumber('issue')
        ->name('admin.id-cards.view-back');
    // Bulk zip download of selected GENERATED issues (?ids[]=1&ids[]=2...). A plain
    // controller route — NOT a Livewire action — so the file streams straight
    // through PHP-FPM instead of being read fully into memory by Livewire's
    // SupportFileDownloads feature (see IdCardDownloadController::bulkDownload()
    // docblock). Its URI has a different segment count than the {issue}/download
    // route above (`issues/bulk-download` vs `issues/{issue}/download`), so there
    // is no routing ambiguity regardless of declaration order.
    Route::get('/admin/id-cards/issues/bulk-download', [IdCardDownloadController::class, 'bulkDownload'])
        ->middleware('admin.permission:id_cards.generate')
        ->name('admin.id-cards.bulk-download');
    // Backward-compatible redirect for the REMOVED ID-card Design tab (design
    // editing lives on the superadmin surface now). Mirrors the
    // admin.certificates.design redirect above, and MUST stay declared before the
    // /admin/id-cards/{tab?} catch-all below — that catch-all no longer accepts
    // `design`, so without this route a bookmarked /admin/id-cards/design would
    // 404 instead of landing on the generator.
    Route::get('/admin/id-cards/design', fn () => redirect()->route('admin.id-cards.index', ['tab' => 'generate']))
        ->middleware('admin.permission:id_cards.generate')
        ->name('admin.id-cards.design');

    // Gated on id_cards.generate: the page hosts the member-card generator and the
    // generated-cards gallery. Design editing moved to the superadmin surface, so
    // id_cards.design is no longer granted to tenant roles — gating the route on it
    // would lock tenant admins out of the generator too.
    Route::get('/admin/id-cards/{tab?}', IdCardsPage::class)
        ->middleware('admin.permission:id_cards.generate')
        ->where('tab', 'generate|issued')
        ->name('admin.id-cards.index');

    Route::get('/admin/payments/{tab?}', PaymentsPage::class)
        ->middleware('admin.permission:invoices.view')
        ->where('tab', 'invoices|review|methods')
        ->name('admin.payments.index');

    // Subscription billing (read-only view of central tenant_invoices/subscriptions)
    Route::get('/admin/billing', TenantBillingPage::class)
        ->middleware('admin.permission:settings.manage')
        ->name('admin.billing.index');

    // Backward-compatible redirects for old payment URLs
    Route::get('/admin/invoices', fn () => redirect()->route('admin.payments.index', ['tab' => 'invoices']))
        ->name('admin.invoices.index');

    Route::get('/admin/access/users', UserTable::class)
        ->middleware('admin.permission:rbac.manage')
        ->name('admin.access.users.index');
    Route::get('/admin/access/users/create', function () {
        return view('admin.access.users.create');
    })
        ->middleware('admin.permission:rbac.manage')
        ->name('admin.access.users.create');
    Route::get('/admin/access/users/{adminUser}', UserEdit::class)
        ->middleware('admin.permission:rbac.manage')
        ->name('admin.access.users.edit');

    Route::get('/admin/access/roles', RoleTable::class)
        ->middleware('admin.permission:rbac.manage')
        ->name('admin.access.roles.index');
    Route::get('/admin/access/roles/create', function () {
        return view('admin.access.roles.create');
    })
        ->middleware('admin.permission:rbac.manage')
        ->name('admin.access.roles.create');
    Route::get('/admin/access/roles/{role}', RoleEdit::class)
        ->middleware('admin.permission:rbac.manage')
        ->name('admin.access.roles.edit');

    Route::get('/admin/access/permissions', PermissionTable::class)
        ->middleware('admin.permission:rbac.manage')
        ->name('admin.access.permissions.index');

    Route::get('/admin/payments/methods/create', function () {
        return view('admin.payments.methods.create');
    })
        ->middleware('admin.permission:payments.methods.manage')
        ->name('admin.payments.methods.create');
    Route::get('/admin/payments/methods/{paymentMethod}', PaymentMethodForm::class)
        ->middleware('admin.permission:payments.methods.manage')
        ->name('admin.payments.methods.edit');

    // Backward-compatible redirects for old payment URLs
    Route::get('/admin/payments/methods', fn () => redirect()->route('admin.payments.index', ['tab' => 'methods']))
        ->name('admin.payments.methods.index');
    Route::get('/admin/payments/review', fn () => redirect()->route('admin.payments.index', ['tab' => 'review']))
        ->name('admin.payments.review');

    // ── Fundraiser Module ─────────────────────────────────────────────
    Route::middleware('module:fund_raiser')->group(function (): void {
        Route::get('/admin/fundraiser/{tab?}', FundraiserPage::class)
            ->middleware('admin.permission:fundraiser.campaigns.manage')
            ->where('tab', 'campaigns|donations|review|settings')
            ->name('admin.fundraiser.index');

        Route::get('/admin/fundraiser/campaigns/create', CampaignForm::class)
            ->middleware('admin.permission:fundraiser.campaigns.manage')
            ->name('admin.fundraiser.campaigns.create');

        Route::get('/admin/fundraiser/campaigns/{frCampaign}/edit', CampaignForm::class)
            ->middleware('admin.permission:fundraiser.campaigns.manage')
            ->name('admin.fundraiser.campaigns.edit');

        Route::get('/admin/fundraiser/reports/{tab?}', FundraiserReportsPage::class)
            ->middleware('admin.permission:fundraiser.reports.view')
            ->where('tab', 'overview|campaign|export')
            ->name('admin.fundraiser.reports.index');
    });

    Route::get('/admin/members', fn () => redirect()->route('admin.membership.index', ['tab' => 'members']))
        ->name('admin.members.index');
    Route::get('/admin/members/requests', fn () => redirect()->route('admin.membership.index', ['tab' => 'requests']))
        ->name('admin.members.requests.index');
    Route::get('/admin/membership/types', fn () => redirect()->route('admin.membership.index', ['tab' => 'types']))
        ->name('admin.membership.types.index');
    Route::get('/admin/members/import', MemberImport::class)
        ->middleware('admin.permission:membership.members.manage')
        ->name('admin.members.import');
    Route::get('/admin/members/import/{batch}/documents', ImportBatchDocuments::class)
        ->middleware('admin.permission:membership.members.manage')
        ->name('admin.members.import.documents');
    Route::get('/admin/members/create', function () {
        return view('admin.members.create');
    })
        ->middleware('admin.permission:membership.members.manage')
        ->name('admin.members.create');
    Route::get('/admin/members/{member}/id-card.png', [MemberIdCardController::class, 'downloadCard'])
        ->middleware('admin.permission:membership.members.manage')
        ->whereNumber('member')
        ->name('admin.members.id-card.download');
    Route::get('/admin/members/{member}/id-card-qr.png', [MemberIdCardController::class, 'downloadQr'])
        ->middleware('admin.permission:membership.members.manage')
        ->whereNumber('member')
        ->name('admin.members.id-card.qr');
    Route::get('/admin/members/{member}', MembershipMemberForm::class)
        ->middleware('admin.permission:membership.members.manage')
        ->whereNumber('member')
        ->name('admin.members.show');

    Route::get('/admin/media/albums', MediaAlbumTable::class)
        ->middleware('admin.permission:media.manage')
        ->name('admin.media.albums.index');
    Route::get('/admin/media/albums/create', function () {
        return view('admin.media.albums.create');
    })
        ->middleware('admin.permission:media.manage')
        ->name('admin.media.albums.create');
    Route::get('/admin/media/albums/{mediaAlbum}', function (MediaAlbum $mediaAlbum) {
        return view('admin.media.albums.edit', ['mediaAlbum' => $mediaAlbum]);
    })
        ->middleware('admin.permission:media.manage')
        ->whereNumber('mediaAlbum')
        ->name('admin.media.albums.edit');

    Route::get('/admin/reports/{tab?}', ReportsPage::class)
        ->middleware('admin.permission:reports.financial.view')
        ->where('tab', 'financial|membership')
        ->name('admin.reports.index');

    // Backward-compatible redirects for old report URLs
    Route::get('/admin/reports/financial', fn () => redirect()->route('admin.reports.index', ['tab' => 'financial']))
        ->name('admin.reports.financial');
    Route::get('/admin/reports/membership', fn () => redirect()->route('admin.reports.index', ['tab' => 'membership']))
        ->name('admin.reports.membership');

    // Streaming CSV/XLSX exports for the Membership + Financial reports. Moved off
    // the MembershipReport/FinancialReport Livewire actions (which base64-buffered
    // the file into the AJAX payload → OOM). Each route re-enforces the SAME
    // export permission the Livewire action checked (reports.*.export), and its
    // /export/* path is longer than the {tab?} host so there is no route collision.
    Route::get('/admin/reports/membership/export/csv', [MembershipReportExportController::class, 'csv'])
        ->middleware('admin.permission:reports.membership.export')
        ->name('admin.reports.membership.export.csv');
    Route::get('/admin/reports/membership/export/xlsx', [MembershipReportExportController::class, 'xlsx'])
        ->middleware('admin.permission:reports.membership.export')
        ->name('admin.reports.membership.export.xlsx');
    Route::get('/admin/reports/financial/export/csv', [FinancialReportExportController::class, 'csv'])
        ->middleware('admin.permission:reports.financial.export')
        ->name('admin.reports.financial.export.csv');
    Route::get('/admin/reports/financial/export/xlsx', [FinancialReportExportController::class, 'xlsx'])
        ->middleware('admin.permission:reports.financial.export')
        ->name('admin.reports.financial.export.xlsx');

    Route::get('/admin/todos', TodoPage::class)
        ->middleware('admin.permission:admin.dashboard.view')
        ->name('admin.todos.index');

    Route::get('/admin/notes', NotePage::class)
        ->middleware('admin.permission:admin.dashboard.view')
        ->name('admin.notes.index');

    Route::get('/admin/projects', ProjectsPage::class)
        ->middleware('module:projects')
        ->middleware('admin.permission:admin.dashboard.view')
        ->name('admin.projects.index');

    Route::get('/admin/renewals', RenewalsDashboard::class)
        ->middleware('admin.permission:membership.renewals.view')
        ->name('admin.renewals.dashboard');

    Route::get('/admin/renewals/upcoming', [RenewalController::class, 'upcoming'])
        ->middleware('admin.permission:membership.renewals.view')
        ->name('admin.renewals.upcoming');

    Route::get('/admin/renewals/overdue', [RenewalController::class, 'overdue'])
        ->middleware('admin.permission:membership.renewals.view')
        ->name('admin.renewals.overdue');

    Route::get('/admin/renewals/stats', [RenewalController::class, 'stats'])
        ->middleware('admin.permission:membership.renewals.view')
        ->name('admin.renewals.stats');

    // Downloads module
    Route::middleware('module:downloads')->group(function (): void {
        Route::get('/admin/downloads', DownloadsPage::class)
            ->middleware('admin.permission:downloads.manage')
            ->name('admin.downloads.index');

        Route::get('/admin/downloads/create', function () {
            return view('admin.downloads.create');
        })
            ->middleware('admin.permission:downloads.manage')
            ->name('admin.downloads.create');

        Route::get('/admin/downloads/{download}/edit', DownloadForm::class)
            ->whereNumber('download')
            ->middleware('admin.permission:downloads.manage')
            ->name('admin.downloads.edit');
    });

    // App Manage parent (App Slider, ...)
    Route::get('/admin/app-manage/{tab?}', AppManagePage::class)
        ->middleware('admin.permission:cms.app-slider.manage')
        ->where('tab', 'app-slider')
        ->name('admin.app-manage.index');

    Route::get('/admin/cms/app-slider/create', function () {
        return view('admin.cms.app-slider.create');
    })
        ->middleware('admin.permission:cms.app-slider.manage')
        ->name('admin.cms.app-slider.create');
    Route::get('/admin/cms/app-slider/{banner}/edit', AppSliderForm::class)
        ->whereNumber('banner')
        ->middleware('admin.permission:cms.app-slider.manage')
        ->name('admin.cms.app-slider.edit');

    // CMS Pages parent (Home, About, Contact). Privacy/Terms are now
    // superadmin-owned via tenant_legal_documents (the /legal/* surface), so the
    // tenant-admin terms editor tab was removed.
    Route::get('/admin/cms/pages/{tab?}', CmsPage::class)
        ->middleware('admin.permission:cms.home.manage')
        ->where('tab', 'home|about|contact')
        ->name('admin.cms.pages.index');

    // Menu Builder (tree-based navbar/footer menu editor)
    Route::get('/admin/cms/menu-builder', MenuBuilder::class)
        ->middleware('admin.permission:cms.home.manage')
        ->name('admin.cms.menu-builder');

    // Board members + Vision page — the authoring surface for the mobile
    // `GET /api/v1/board/members/{id}` detail fields (bio/term/email/…) and the
    // `GET /api/v1/vision/vision` page. Both are gated by the board_members
    // module (matching the API's module:board_members group) and the
    // board.manage permission. Without these screens the content was
    // unauthorable, so the mobile app showed blank bios / a 404'd vision page.
    Route::middleware('module:board_members')->group(function (): void {
        Route::get('/admin/board-members', BoardMemberTable::class)
            ->middleware('admin.permission:board.manage')
            ->name('admin.board-members.index');
        Route::get('/admin/board-members/create', BoardMemberForm::class)
            ->middleware('admin.permission:board.manage')
            ->name('admin.board-members.create');
        Route::get('/admin/board-members/{member}/edit', BoardMemberForm::class)
            ->whereNumber('member')
            ->middleware('admin.permission:board.manage')
            ->name('admin.board-members.edit');

        Route::get('/admin/vision', VisionPageEditor::class)
            ->middleware('admin.permission:board.manage')
            ->name('admin.vision.edit');
    });

    // Associates parent (Associates, Types) — first-class sidebar feature,
    // decoupled from the home page editor.
    Route::get('/admin/associates/{tab?}', AssociatesPage::class)
        ->middleware('admin.permission:cms.associates.manage')
        ->where('tab', 'associates|types')
        ->name('admin.associates.index');

    // News parent (News, News Categories)
    Route::get('/admin/news/{tab?}', NewsPage::class)
        ->middleware('admin.permission:cms.news.manage')
        ->where('tab', 'news|categories')
        ->name('admin.news.index');

    Route::get('/admin/cms/news/create', function () {
        return view('admin.cms.news.create');
    })
        ->middleware('admin.permission:cms.news.manage')
        ->name('admin.cms.news.create');
    Route::get('/admin/cms/news/{news}/edit', CmsNewsForm::class)
        ->whereNumber('news')
        ->middleware('admin.permission:cms.news.manage')
        ->name('admin.cms.news.edit');
    Route::get('/admin/cms/news/categories/create', function () {
        return view('admin.cms.news.categories.create');
    })
        ->middleware('admin.permission:cms.news.manage')
        ->name('admin.cms.news.categories.create');
    Route::get('/admin/cms/news/categories/{newsCategory}/edit', NewsCategoryForm::class)
        ->middleware('admin.permission:cms.news.manage')
        ->whereNumber('newsCategory')
        ->name('admin.cms.news.categories.edit');

    // Press Releases parent (Press Releases, Categories)
    Route::get('/admin/press-releases/{tab?}', PressReleasePage::class)
        ->middleware('admin.permission:cms.press_releases.manage')
        ->where('tab', 'press-releases|categories')
        ->name('admin.press-releases.index');

    Route::get('/admin/cms/press-releases/create', function () {
        return view('admin.cms.press-releases.create');
    })
        ->middleware('admin.permission:cms.press_releases.manage')
        ->name('admin.cms.press-releases.create');
    Route::get('/admin/cms/press-releases/{pressRelease}/edit', CmsPressReleaseForm::class)
        ->whereNumber('pressRelease')
        ->middleware('admin.permission:cms.press_releases.manage')
        ->name('admin.cms.press-releases.edit');
    Route::get('/admin/cms/press-releases/categories/create', function () {
        return view('admin.cms.press-releases.categories.create');
    })
        ->middleware('admin.permission:cms.press_releases.manage')
        ->name('admin.cms.press-releases.categories.create');
    Route::get('/admin/cms/press-releases/categories/{pressReleaseCategory}/edit', PressReleaseCategoryForm::class)
        ->middleware('admin.permission:cms.press_releases.manage')
        ->whereNumber('pressReleaseCategory')
        ->name('admin.cms.press-releases.categories.edit');

    // Events parent (Events, Event Categories)
    Route::get('/admin/events/{tab?}', EventPage::class)
        ->middleware('admin.permission:cms.events.manage')
        ->where('tab', 'events|categories')
        ->name('admin.events.index');

    Route::get('/admin/cms/events/create', function () {
        return view('admin.cms.events.create');
    })
        ->middleware('admin.permission:cms.events.manage')
        ->name('admin.cms.events.create');
    Route::get('/admin/cms/events/{event}/edit', CmsEventForm::class)
        ->whereNumber('event')
        ->middleware('admin.permission:cms.events.manage')
        ->name('admin.cms.events.edit');
    Route::get('/admin/cms/events/{event}/registrations', EventRegistrationTable::class)
        ->whereNumber('event')
        ->middleware('admin.permission:cms.events.manage')
        ->name('admin.cms.events.registrations');
    Route::get('/admin/cms/events/categories/create', function () {
        return view('admin.cms.events.categories.create');
    })
        ->middleware('admin.permission:cms.events.manage')
        ->name('admin.cms.events.categories.create');
    Route::get('/admin/cms/events/categories/{eventCategory}/edit', EventCategoryForm::class)
        ->middleware('admin.permission:cms.events.manage')
        ->whereNumber('eventCategory')
        ->name('admin.cms.events.categories.edit');

    // Notice parent (Notices, Delivery Reports)
    Route::get('/admin/notices/{tab?}', NoticePage::class)
        ->middleware('admin.permission:cms.notices.manage')
        ->where('tab', 'notices|delivery-reports')
        ->name('admin.notices.index');

    Route::get('/admin/cms/notices/create', function () {
        return view('admin.cms.notices.create');
    })
        ->middleware('admin.permission:cms.notices.manage')
        ->name('admin.cms.notices.create');
    Route::get('/admin/cms/notices/{notice}/edit', CmsNoticeForm::class)
        ->whereNumber('notice')
        ->middleware('admin.permission:cms.notices.manage')
        ->name('admin.cms.notices.edit');

    Route::get('/admin/messaging/sms', BulkSmsComposer::class)
        ->middleware('admin.permission:messaging.sms.manage')
        ->name('admin.messaging.sms.index');

    Route::get('/admin/messaging/sms/top-up', SmsTopupRequest::class)
        ->middleware('admin.permission:messaging.sms.manage')
        ->name('admin.messaging.sms.topup');

    Route::get('/admin/cms/contact/messages', ContactMessageTable::class)
        ->middleware('admin.permission:cms.contact.messages.view')
        ->name('admin.cms.contact.messages');

    Route::get('/admin/cms/removal-requests', RemovalRequestTable::class)
        ->middleware('admin.permission:cms.removal-requests.view')
        ->name('admin.cms.removal-requests');

    // Mailbox module
    Route::middleware('module:admin_mailbox')->group(function (): void {
        Route::get('/admin/mailbox/{tab?}', MailboxPage::class)
            ->middleware('admin.permission:mailbox.access')
            ->where('tab', 'inbox|sent|drafts|contacts|settings')
            ->name('admin.mailbox.index');

        Route::get('/admin/mailbox/message/{mailMessage}', MailboxMessageView::class)
            ->whereNumber('mailMessage')
            ->middleware('admin.permission:mailbox.access')
            ->name('admin.mailbox.message');

        Route::get('/admin/mailbox/compose', MailboxComposer::class)
            ->middleware('admin.permission:mailbox.send')
            ->name('admin.mailbox.compose');
    });

    // Emergency Contacts module
    Route::middleware('module:emergency_contacts')->group(function (): void {
        Route::get('/admin/emergency-contacts', App\Livewire\Admin\EmergencyContacts\Index::class)
            ->middleware('admin.permission:emergency_contacts.view')
            ->name('admin.emergency-contacts.index');
    });

    // Legal Documents module
    Route::middleware('module:legal_documents')->group(function (): void {
        Route::get('/admin/legal', LegalPage::class)
            ->middleware('admin.permission:legal.view')
            ->name('admin.legal.index');
        Route::get('/admin/legal/documents/create', LegalDocumentForm::class)
            ->middleware('admin.permission:legal.manage')
            ->name('admin.legal.documents.create');
        Route::get('/admin/legal/documents/{document}/edit', LegalDocumentForm::class)
            ->middleware('admin.permission:legal.manage')
            ->name('admin.legal.documents.edit');
        Route::get('/admin/legal/categories/create', LegalCategoryForm::class)
            ->middleware('admin.permission:legal.manage')
            ->name('admin.legal.categories.create');
        Route::get('/admin/legal/categories/{category}/edit', LegalCategoryForm::class)
            ->middleware('admin.permission:legal.manage')
            ->name('admin.legal.categories.edit');
    });

    // Community Alerts module
    Route::middleware('module:community_alerts')->group(function (): void {
        Route::get('/admin/alerts', AlertsListPage::class)
            ->middleware('admin.permission:alerts.view')
            ->name('admin.alerts.index');
        Route::get('/admin/alerts/compose', AlertComposePage::class)
            ->middleware('admin.permission:alerts.publish')
            ->name('admin.alerts.compose');
        Route::get('/admin/alerts/settings', AlertSettingsPage::class)
            ->middleware('admin.permission:alerts.settings.manage')
            ->name('admin.alerts.settings');
    });

    // Announcement Banner module
    Route::middleware('module:announcement_banner')->group(function (): void {
        Route::get('/admin/announcement-banners', AnnouncementBannerManager::class)
            ->middleware('admin.permission:announcement_banner.view')
            ->name('admin.announcement-banners.index');
    });

    // Ad Banner module
    Route::middleware('module:ad_banner')->group(function (): void {
        Route::get('/admin/ad-banners', AdBannerManagerPage::class)
            ->middleware('admin.permission:ad_banner.view')
            ->name('admin.ad-banners.index');
    });

    // Business Directory module
    Route::middleware('module:business_directory')->group(function (): void {
        Route::get('/admin/business-directory/{tab?}', BusinessDirectoryPage::class)
            ->middleware('admin.permission:business_directory.view')
            ->where('tab', 'listings|categories')
            ->name('admin.business-directory.index');
        // Settings + field-config moved into admin Settings page tabs.
        Route::get('/admin/business-directory/fields', fn () => redirect()->route('admin.settings', ['tab' => 'business-directory-fields']))
            ->name('admin.business-directory.fields');
        Route::get('/admin/business-directory/settings', fn () => redirect()->route('admin.settings', ['tab' => 'business-directory']))
            ->name('admin.business-directory.settings');
        Route::get('/admin/business-directory/create', Create::class)
            ->middleware('admin.permission:business_directory.moderate')
            ->name('admin.business-directory.create');
        Route::get('/admin/business-directory/{listing}', Detail::class)
            ->whereNumber('listing')
            ->middleware('admin.permission:business_directory.view')
            ->name('admin.business-directory.show');
    });

    // NCDA Business Directory module (fork of the business_directory admin
    // block above). Unlike the source module, this fork self-hosts the
    // fields/settings tabs on NcdaBusinessDirectoryPage instead of the shared
    // global SettingsPage, so there are no redirect routes here.
    Route::middleware('module:ncda_business_directory')->group(function (): void {
        Route::get('/admin/directory/{tab?}', NcdaBusinessDirectoryPage::class)
            ->middleware('admin.permission:ncda_business_directory.view')
            ->where('tab', 'listings|categories|fields|settings')
            ->name('admin.ncda-business-directory.index');
        Route::get('/admin/directory/create', NcdaBusinessDirectoryCreate::class)
            ->middleware('admin.permission:ncda_business_directory.moderate')
            ->name('admin.ncda-business-directory.create');
        Route::get('/admin/directory/{listing}', NcdaBusinessDirectoryDetail::class)
            ->whereNumber('listing')
            ->middleware('admin.permission:ncda_business_directory.view')
            ->name('admin.ncda-business-directory.show');
    });

    // Product Listings module (admin).
    Route::middleware('module:product_listings')->group(function (): void {
        Route::get('/admin/product-listings', App\Livewire\Admin\ProductListings\Index::class)
            ->middleware('admin.permission:product_listings.view')
            ->name('admin.product-listings.index');
        Route::get('/admin/product-listings/categories', CategoriesPage::class)
            ->middleware('admin.permission:product_listings.categories.manage')
            ->name('admin.product-listings.categories');
        Route::get('/admin/product-listings/settings', Settings::class)
            ->middleware('admin.permission:product_listings.settings.manage')
            ->name('admin.product-listings.settings');
        Route::get('/admin/product-listings/{product}', App\Livewire\Admin\ProductListings\Detail::class)
            ->whereNumber('product')
            ->middleware('admin.permission:product_listings.view')
            ->name('admin.product-listings.show');
    });

    // Recall Reporting module (admin). The public /recalls pages live in the
    // public section above — they must NOT inherit this section's auth:admin.
    Route::middleware('module:recall_reporting')->group(function (): void {
        // Tabbed host: notices + reports tabs (replaces the two separate pages).
        // Registered first so /admin/recalls/{notices,reports} resolve here, not
        // to the {recall} show route below.
        Route::get('/admin/recalls/{tab?}', RecallPage::class)
            ->where('tab', 'notices|reports')
            ->name('admin.recalls.index');
        Route::get('/admin/recalls/create', App\Livewire\Admin\Recall\Form::class)
            ->name('admin.recalls.create');
        Route::get('/admin/recalls/{recall}/edit', App\Livewire\Admin\Recall\Form::class)
            ->name('admin.recalls.edit');
        Route::get('/admin/recalls/{recall}', App\Livewire\Admin\Recall\Detail::class)
            ->name('admin.recalls.show');
        // Back-compat: the old standalone reports inbox URL now lands on the
        // reports tab. The name is kept for any external/bookmarked links.
        Route::get('/admin/recall-reports', fn () => redirect()->route('admin.recalls.index', ['tab' => 'reports']))
            ->name('admin.recall-reports.index');
    });

    // ADR Reporting module (B24-B26)
    Route::middleware('module:adr_reporting')->prefix('admin/adr')->group(function (): void {
        Route::get('reports', ReportListPage::class)
            ->middleware('admin.permission:adr.reports.view')
            ->name('admin.adr.reports.index');

        Route::get('reports/export', ReportExportPage::class)
            ->middleware('admin.permission:adr.reports.export')
            ->name('admin.adr.reports.export');

        Route::get('reports/export/download', ExportController::class)
            ->middleware('admin.permission:adr.reports.export')
            ->name('admin.adr.reports.export.download');

        Route::get('reports/{trackingId}', ReportDetailPage::class)
            ->name('admin.adr.reports.show');
    });

    // Loans module
    Route::middleware('module:loans')->prefix('admin/loans')->name('admin.loans.')->group(function (): void {
        Route::get('/', LoanDashboard::class)
            ->middleware('admin.permission:loans.view')
            ->name('dashboard');
        Route::get('/list', LoanTable::class)
            ->middleware('admin.permission:loans.view')
            ->name('index');
        Route::get('/create', LoanForm::class)
            ->middleware('admin.permission:loans.create')
            ->name('create');
        Route::get('/overdue', OverdueLoanTable::class)
            ->middleware('admin.permission:loans.view')
            ->name('overdue');
        Route::get('/due-reminders', LoanDueRemindersTable::class)
            ->middleware('admin.permission:loans.view')
            ->name('due-reminders');
        Route::get('/history', LoanHistoryTable::class)
            ->middleware('admin.permission:loans.view_reports')
            ->name('history');
        Route::get('/{loan}/repay', RepaymentForm::class)
            ->middleware('admin.permission:loans.record_payment')
            ->name('repay');

        // Loan settings — frequencies, notification rules, notification timing.
        // Routes are defined BEFORE the catch-all /{loan} to avoid being shadowed.
        Route::prefix('settings')->name('settings.')->middleware('admin.permission:loans.settings.manage')->group(function (): void {
            Route::get('/frequencies', RepaymentFrequencyManager::class)
                ->name('frequencies');
            Route::get('/notification-rules', NotificationRuleManager::class)
                ->name('notification-rules');
            Route::get('/notification-timing', NotificationTimingSettings::class)
                ->name('notification-timing');
        });

        Route::get('/{loan}', LoanDetail::class)
            ->middleware('admin.permission:loans.view')
            ->name('show');
    });

    // Voting module
    Route::middleware('module:voting')->prefix('admin/voting')->name('admin.voting.')->group(function (): void {
        Route::get('/', PollList::class)
            ->middleware('admin.permission:voting.view')
            ->name('index');
        Route::get('/create', PollForm::class)
            ->middleware('admin.permission:voting.create')
            ->name('create');
        // Routes with parameters are defined after static routes to avoid shadowing.
        Route::get('/{poll}/edit', PollForm::class)
            ->middleware('admin.permission:voting.update')
            ->name('edit');
        Route::get('/{poll}/results', PollResults::class)
            ->middleware('admin.permission:voting.view_results')
            ->name('results');
    });

    // Accounting module
    Route::middleware('module:accounting')->prefix('admin/accounting')->name('admin.accounting.')->group(function (): void {
        Route::get('/', Dashboard::class)
            ->middleware('admin.permission:accounting.view')
            ->name('dashboard');
        Route::get('/transactions', TransactionTable::class)
            ->middleware('admin.permission:accounting.view')
            ->name('transactions.index');
        Route::get('/transactions/create', TransactionForm::class)
            ->middleware('admin.permission:accounting.create')
            ->name('transactions.create');
        Route::get('/transactions/{id}/edit', TransactionForm::class)
            ->middleware('admin.permission:accounting.update')
            ->name('transactions.edit');
        Route::get('/categories', CategoryManager::class)
            ->middleware('admin.permission:accounting.manage_categories')
            ->name('categories');
        Route::get('/reports', ReportPage::class)
            ->middleware('admin.permission:accounting.view_reports')
            ->name('reports');
        Route::get('/settings', App\Livewire\Admin\Accounting\Settings::class)
            ->middleware('admin.permission:accounting.manage_categories')
            ->name('settings');

        // Streaming CSV/XLSX exports for the transactions list + period report.
        // Moved off TransactionTable/ReportPage Livewire actions (a returned file
        // response is base64-buffered whole by Livewire → OOM). Behind the same
        // `accounting.export` permission the actions enforced (and this group's
        // module:accounting gate). The /export/* paths never collide with the
        // /transactions/{id}/edit routes above.
        Route::get('/export/transactions/csv', [AccountingExportController::class, 'transactionsCsv'])
            ->middleware('admin.permission:accounting.export')
            ->name('export.transactions.csv');
        Route::get('/export/transactions/xlsx', [AccountingExportController::class, 'transactionsXlsx'])
            ->middleware('admin.permission:accounting.export')
            ->name('export.transactions.xlsx');
        Route::get('/export/report/csv', [AccountingExportController::class, 'reportCsv'])
            ->middleware('admin.permission:accounting.export')
            ->name('export.report.csv');
        Route::get('/export/report/xlsx', [AccountingExportController::class, 'reportXlsx'])
            ->middleware('admin.permission:accounting.export')
            ->name('export.report.xlsx');
    });

    // Services module — admin
    Route::middleware('module:services')->prefix('admin/services')->name('admin.services.')->group(function (): void {
        // Landing hub — 3 cards (Services / Categories / Custom Fields).
        Route::get('/', ServicesHub::class)
            ->middleware('admin.permission:services.view')
            ->name('index');
        // The services list now lives behind the first hub card.
        Route::get('/manage', ServicesPage::class)
            ->middleware('admin.permission:services.view')
            ->name('manage');
        Route::get('/create', ServiceForm::class)
            ->middleware('admin.permission:services.manage')
            ->name('create');
        Route::get('/{serviceId}/edit', ServiceForm::class)
            ->whereNumber('serviceId')
            ->middleware('admin.permission:services.manage')
            ->name('edit');
        Route::middleware('admin.permission:services.fields.manage')
            ->get('fields', CustomFieldsPage::class)
            ->name('fields');
        Route::get('/categories', App\Livewire\Admin\Services\CategoriesPage::class)
            ->middleware('admin.permission:services.categories.manage')
            ->name('categories');
    });

    // Remittance module — admin
    Route::middleware('module:remittance')->prefix('admin/remittance')->name('admin.remittance.')->group(function (): void {
        // Landing hub — 3 cards (Providers / Page Content / Custom Fields).
        Route::get('/', RemittanceHub::class)
            ->middleware('admin.permission:remittance.view')
            ->name('index');
        // Provider entries list.
        Route::get('/entries', RemittanceEntriesPage::class)
            ->middleware('admin.permission:remittance.view')
            ->name('entries');
        Route::get('/entries/create', RemittanceEntryForm::class)
            ->middleware('admin.permission:remittance.manage')
            ->name('entries.create');
        Route::get('/entries/{entryId}/edit', RemittanceEntryForm::class)
            ->whereNumber('entryId')
            ->middleware('admin.permission:remittance.manage')
            ->name('entries.edit');
        // Page-header singleton editor.
        Route::get('/page', RemittancePageForm::class)
            ->middleware('admin.permission:remittance.manage')
            ->name('page');
        Route::get('/fields', RemittanceFieldsPage::class)
            ->middleware('admin.permission:remittance.fields.manage')
            ->name('fields');
    });

    // Availability Networks module — admin
    Route::middleware('module:availability_networks')->prefix('admin/availability')->name('admin.availability.')->group(function (): void {
        Route::get('/', AvailabilityNetworksPage::class)
            ->middleware('admin.permission:availability.view')
            ->name('index');
        // Bound by {network:id} (not the model's slug route-key) because the networks list view
        // generates the edit/fields/submissions/reports URLs with $network->id.
        Route::get('/networks/create', AvailabilityNetworkForm::class)
            ->middleware('admin.permission:availability.manage')
            ->name('networks.create');
        Route::get('/networks/{network:id}/edit', AvailabilityNetworkForm::class)
            ->middleware('admin.permission:availability.manage')
            ->name('networks.edit');
        Route::get('/networks/{network:id}/fields', AvailabilityFieldsPage::class)
            ->middleware('admin.permission:availability.manage')
            ->name('networks.fields');
        Route::get('/networks/{network:id}/submissions', AvailabilitySubmissionsPage::class)
            ->middleware('admin.permission:availability.moderate')
            ->name('networks.submissions');
        // Phase 5 Task 2 — CSV export of a network's approved providers.
        Route::get('/networks/{network:id}/reports/export', AvailabilityExportController::class)
            ->middleware('admin.permission:availability.view')
            ->name('networks.reports.export');
        // Phase 5 Task 3 — coverage + funnel + gap-list reports page.
        Route::get('/networks/{network:id}/reports', AvailabilityReportsPage::class)
            ->middleware('admin.permission:availability.view')
            ->name('networks.reports');
    });

    // Activities module — admin
    Route::middleware('module:activities')->prefix('admin/activities')->name('admin.activities.')->group(function (): void {
        // Tabbed hub hosting the Activities list + Categories taxonomy tabs.
        // No route-level permission gate: the hub's mount() aborts 403 when the
        // admin has neither tab permission, and lands categories-only admins on
        // the Categories tab (route-gating on activities.view alone would lock
        // them out of the hub the /categories redirect now points at).
        Route::get('/', ActivitiesHubPage::class)
            ->name('index');
        Route::get('/create', ActivityForm::class)
            ->middleware('admin.permission:activities.manage')
            ->name('create');
        Route::get('/{activityId}/edit', ActivityForm::class)
            ->whereNumber('activityId')
            ->middleware('admin.permission:activities.manage')
            ->name('edit');
        // Categories moved into the hub's "categories" tab; keep this route as a
        // redirect so existing bookmarks / nav links still resolve.
        Route::get('/categories', fn () => redirect()->route('admin.activities.index', ['tab' => 'categories']))
            ->middleware('admin.permission:activities.categories.manage')
            ->name('categories');
    });

    // Price List module — admin
    Route::middleware('module:price_list')->prefix('admin/price-list')->name('admin.price-list.')->group(function (): void {
        Route::get('/', PriceGridPage::class)
            ->middleware('admin.permission:price_list.view')
            ->name('index');
        Route::get('/categories', App\Livewire\Admin\PriceList\CategoriesPage::class)
            ->middleware('admin.permission:price_list.categories.manage')
            ->name('categories');
    });

    // Sub-Organizations module — admin (Task 11). Master-only: gated by
    // module:suborgs + admin.permission:suborgs.manage; components add an
    // isMasterAdmin() guard so a suborg-scoped admin (sub_org_id set) 403s
    // even if a permission row is somehow granted to them.
    Route::middleware(['module:suborgs', 'admin.permission:suborgs.manage'])
        ->prefix('admin/sub-orgs')->name('admin.sub-orgs.')->group(function (): void {
            Route::get('/', SubOrgTable::class)->name('index');
            Route::get('/create', SubOrgForm::class)->name('create');
            Route::get('/{subOrgId}/edit', SubOrgForm::class)
                ->whereNumber('subOrgId')
                ->name('edit');
            // Task 10/12 (SP1 Phase A): both master-only via each component's
            // own isMasterAdmin() guard, same as the rest of this group.
            Route::get('/sharing', SharingPolicyPage::class)->name('sharing');
            Route::get('/approvals', ContentApprovalQueue::class)->name('approvals');
        });

    // Backward-compatible redirects for old CMS URLs
    Route::get('/admin/cms/home', fn () => redirect()->route('admin.cms.pages.index', ['tab' => 'home']))
        ->name('admin.cms.home');
    Route::get('/admin/cms/app-slider', fn () => redirect()->route('admin.app-manage.index', ['tab' => 'app-slider']))
        ->name('admin.cms.app-slider.index');
    Route::get('/admin/cms/about', fn () => redirect()->route('admin.cms.pages.index', ['tab' => 'about']))
        ->name('admin.cms.about');
    Route::get('/admin/cms/contact', fn () => redirect()->route('admin.cms.pages.index', ['tab' => 'contact']))
        ->name('admin.cms.contact');
    Route::get('/admin/cms/news', fn () => redirect()->route('admin.news.index', ['tab' => 'news']))
        ->name('admin.cms.news.index');
    Route::get('/admin/cms/news/categories', fn () => redirect()->route('admin.news.index', ['tab' => 'categories']))
        ->name('admin.cms.news.categories.index');
    Route::get('/admin/cms/press-releases', fn () => redirect()->route('admin.press-releases.index', ['tab' => 'press-releases']))
        ->name('admin.cms.press-releases.index');
    Route::get('/admin/cms/press-releases/categories', fn () => redirect()->route('admin.press-releases.index', ['tab' => 'categories']))
        ->name('admin.cms.press-releases.categories.index');
    Route::get('/admin/cms/notices', fn () => redirect()->route('admin.notices.index', ['tab' => 'notices']))
        ->name('admin.cms.notices.index');
    Route::get('/admin/cms/notices/delivery-report', fn () => redirect()->route('admin.notices.index', ['tab' => 'delivery-reports']))
        ->name('admin.cms.notices.delivery-report');

});

// Email tracking (public, no auth required)
Route::get('/tracking/pixel/{hash}.png', [TrackingController::class, 'pixel'])
    ->where('hash', '[a-f0-9]{32}')
    ->name('mailbox.tracking.pixel');

Route::get('/tracking/click/{hash}', [TrackingController::class, 'click'])
    ->where('hash', '[a-f0-9]{32}')
    ->name('mailbox.tracking.click');

Route::get('/files/private/{path}', [PrivateFileDownloadController::class, 'show'])
    ->where('path', '.*')
    ->middleware('signed.or.sanctum')
    ->name('files.private');

Route::get('/test-status', TestStatusController::class);
