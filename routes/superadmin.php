<?php

/*
|--------------------------------------------------------------------------
| Superadmin Routes
|--------------------------------------------------------------------------
|
| Routes for the superadmin panel. These are loaded on the central domain
| under the /superadmin prefix.
|
*/

use App\Http\Controllers\Superadmin\Auth\SuperadminLoginController;
use App\Http\Controllers\Superadmin\ImpersonationController;
use App\Http\Controllers\Superadmin\TenantExportDownloadController;
use App\Http\Controllers\Superadmin\TenantPageUploadController;
use App\Livewire\Superadmin\Analytics\AnalyticsPage;
use App\Livewire\Superadmin\Billing\InvoiceDetail;
use App\Livewire\Superadmin\Billing\InvoiceTable;
use App\Livewire\Superadmin\Dashboard;
use App\Livewire\Superadmin\Domains\DomainForm;
use App\Livewire\Superadmin\Domains\DomainTable;
use App\Livewire\Superadmin\I18n\LanguageRegistry;
use App\Livewire\Superadmin\I18n\MasterTranslations;
use App\Livewire\Superadmin\Marketing\FaqsTable;
use App\Livewire\Superadmin\Marketing\LandingPageEditor;
use App\Livewire\Superadmin\Marketing\LandingPagesTable;
use App\Livewire\Superadmin\Marketing\LeadsTable;
use App\Livewire\Superadmin\Marketing\TestimonialsTable;
use App\Livewire\Superadmin\Modules\ModuleList;
use App\Livewire\Superadmin\Plans\PlanForm;
use App\Livewire\Superadmin\Plans\PlanTable;
use App\Livewire\Superadmin\Sdui\LayoutBuilder;
use App\Livewire\Superadmin\Sdui\ManifestManager;
use App\Livewire\Superadmin\Sectors\SectorEdit;
use App\Livewire\Superadmin\Sectors\SectorList;
use App\Livewire\Superadmin\Settings\PlatformSettingsPage;
use App\Livewire\Superadmin\System\Apis\ApisPage;
use App\Livewire\Superadmin\Templates\TemplateForm;
use App\Livewire\Superadmin\Templates\TemplateTable;
use App\Livewire\Superadmin\Tenants\TenantDetail;
use App\Livewire\Superadmin\Tenants\TenantForm;
use App\Livewire\Superadmin\Tenants\TenantProvisioningPage;
use App\Livewire\Superadmin\Tenants\TenantTable;
use App\Livewire\Superadmin\Users\SuperadminUserForm;
use App\Livewire\Superadmin\Users\SuperadminUserTable;
use Illuminate\Support\Facades\Route;

// Guest-only routes (login)
Route::middleware('guest:superadmin')->group(function (): void {
    Route::get('/login', [SuperadminLoginController::class, 'show'])->name('superadmin.login');
    Route::post('/login', [SuperadminLoginController::class, 'login'])->name('superadmin.login.submit');
});

// Authenticated routes
Route::middleware('superadmin')->group(function (): void {
    Route::post('/logout', [SuperadminLoginController::class, 'logout'])->name('superadmin.logout');

    // Dashboard
    Route::get('/', Dashboard::class)->name('superadmin.dashboard');

    // Tenant Management
    Route::get('/tenants', TenantTable::class)->name('superadmin.tenants.index');
    Route::get('/tenants/create', TenantForm::class)->name('superadmin.tenants.create');
    Route::get('/tenants/{tenant}', TenantDetail::class)->name('superadmin.tenants.show');
    Route::get('/tenants/{tenant}/edit', TenantForm::class)->name('superadmin.tenants.edit');
    Route::get('/tenants/{tenant}/provisioning', TenantProvisioningPage::class)
        ->name('superadmin.tenants.provisioning');

    // Impersonation
    Route::post('/tenants/{tenant}/impersonate', [ImpersonationController::class, 'start'])
        ->name('superadmin.tenants.impersonate');
    Route::get('/impersonate/return', [ImpersonationController::class, 'returned'])
        ->name('superadmin.impersonate.return');

    // Trix image uploads for the per-tenant Custom Pages editor.
    Route::post('/tenants/{tenant}/pages/uploads', TenantPageUploadController::class)
        ->name('superadmin.tenants.pages.uploads');

    // Tenant data export download (signed URL, expires per tenant_exports.expires_at)
    Route::get('/tenants/exports/{export}/download', TenantExportDownloadController::class)
        ->middleware('signed')
        ->name('superadmin.tenants.exports.download');

    // Seed Templates
    Route::get('/templates', TemplateTable::class)->name('superadmin.templates.index');
    Route::get('/templates/create', TemplateForm::class)->name('superadmin.templates.create');
    Route::get('/templates/{template}/edit', TemplateForm::class)->name('superadmin.templates.edit');

    // Domain Management
    Route::get('/domains', DomainTable::class)->name('superadmin.domains.index');
    Route::get('/domains/create', DomainForm::class)->name('superadmin.domains.create');
    Route::get('/domains/{domain}/edit', DomainForm::class)->name('superadmin.domains.edit');

    // Sectors
    Route::prefix('sectors')->name('superadmin.sectors.')->group(function (): void {
        Route::get('/', SectorList::class)->name('index');
        Route::get('/{sector}', SectorEdit::class)->name('edit');
    });

    // Modules (read-only manifest viewer)
    Route::get('/modules', ModuleList::class)->name('superadmin.modules.index');

    // Languages registry + master terminology editor (dynamic i18n)
    Route::get('/languages', LanguageRegistry::class)->name('superadmin.languages.index');
    Route::get('/terminology', MasterTranslations::class)->name('superadmin.terminology.index');

    // SDUI Layout Builder
    Route::get('/sdui/layouts', LayoutBuilder::class)->name('superadmin.sdui.layouts');

    // The app manifest: what this platform can render. Generated by the Flutter
    // app and imported here — never hand-edited.
    Route::get('/sdui/manifest', ManifestManager::class)->name('superadmin.sdui.manifest');

    // Subscription Plans
    Route::get('/plans', PlanTable::class)->name('superadmin.plans.index');
    Route::get('/plans/create', PlanForm::class)->name('superadmin.plans.create');
    Route::get('/plans/{plan}/edit', PlanForm::class)->name('superadmin.plans.edit');

    // Billing & Invoicing
    Route::get('/billing', InvoiceTable::class)->name('superadmin.billing.index');
    Route::get('/billing/{invoice}', InvoiceDetail::class)->name('superadmin.billing.show');

    // Analytics
    Route::get('/analytics', AnalyticsPage::class)->name('superadmin.analytics.index');

    // Platform Settings (billing thresholds, trial length, dunning policy)
    Route::get('/settings', PlatformSettingsPage::class)->name('superadmin.settings.index');

    // Marketing CMS
    Route::prefix('marketing')->group(function (): void {
        Route::get('/pages', LandingPagesTable::class)->name('superadmin.marketing.pages.index');
        Route::get('/pages/create', LandingPageEditor::class)->name('superadmin.marketing.pages.create');
        Route::get('/pages/{page}/edit', LandingPageEditor::class)->name('superadmin.marketing.pages.edit');

        Route::get('/testimonials', TestimonialsTable::class)->name('superadmin.marketing.testimonials.index');
        Route::get('/faqs', FaqsTable::class)->name('superadmin.marketing.faqs.index');
        Route::get('/leads', LeadsTable::class)->name('superadmin.marketing.leads.index');
    });

    // System (API tester, etc.)
    Route::prefix('system')->group(function (): void {
        Route::get('/apis', ApisPage::class)->name('superadmin.system.apis.index');
    });

    // Superadmin User Management
    Route::get('/users', SuperadminUserTable::class)->name('superadmin.users.index');
    Route::get('/users/create', SuperadminUserForm::class)->name('superadmin.users.create');
    Route::get('/users/{user}/edit', SuperadminUserForm::class)->name('superadmin.users.edit');
});
