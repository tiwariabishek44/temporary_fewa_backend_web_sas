<?php

namespace App\Livewire\Superadmin\Tenants;

use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Plan;
use App\Models\SduiLayout;
use App\Models\Tenant;
use App\Models\TenantCustomPage;
use App\Models\TenantLegalDocument;
use App\Models\TenantModule;
use App\Models\TenantSubscription;
use App\Models\ThemeSetting;
use App\Models\User;
use App\Services\Modules\Exceptions\HasDependentsException;
use App\Services\Modules\Exceptions\MissingDependenciesException;
use App\Services\Modules\Exceptions\SectorDoesNotAllowException;
use App\Services\Modules\Exceptions\TenantExcludedException;
use App\Services\Modules\ModuleStateService;
use App\Support\Cms\NavLinkResolver;
use App\Support\Legal\LegalDocumentLink;
use App\Support\Modules\ModuleRegistry;
use App\Support\Settings\Settings;
use App\Support\Theme\ColorPalette;
use App\Support\Theme\PageSectionLayout;
use App\Support\Theme\Theme;
use App\Support\Theme\ThemePreset;
use App\View\Components\Public\NavbarActions;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Mews\Purifier\Facades\Purifier;

/**
 * Superadmin tenant detail screen.
 *
 * Attribution note — `updated_by` on TENANT tables: `theme_settings.updated_by`
 * is a nullable FK to the tenant's own `admin_users` table, i.e. it means "which
 * TENANT ADMIN last changed this row". `auth('superadmin')` is a CENTRAL
 * `superadmin_users` record on an independent id sequence, so writing that id
 * here would either mis-attribute the change to an unrelated tenant admin who
 * happens to share the id, or blow the FK (SQLSTATE 23000) — which the
 * surrounding try/catch would swallow into a misleading "Could not access tenant
 * database" flash, silently discarding the operator's choice. A superadmin is
 * not a tenant admin, so these writes deliberately record `updated_by => null`.
 * Do NOT "restore" the superadmin id here.
 *
 * This does NOT apply to the CENTRAL tables `tenant_legal_documents` and
 * `tenant_custom_pages`, whose `updated_by` columns are documented as
 * `superadmin_users.id` and correctly store `auth('superadmin')->id()`.
 */
class TenantDetail extends Component
{
    public Tenant $tenant;

    public string $activeTab = 'overview';

    // Subscription form state
    public ?int $selectedPlanId = null;

    public string $selectedBillingCycle = 'monthly';

    // Edit-details form state (Settings tab)
    public string $edit_name = '';

    public string $edit_admin_name = '';

    public string $edit_admin_email = '';

    public string $edit_status = 'active';

    public ?int $edit_sector_id = null;

    // Admin-credentials form state (Settings tab)
    public string $admin_username = '';

    public string $admin_password = '';

    public string $admin_password_confirmation = '';

    // Mobile UI tab state — chosen renewal-card variant for the tenant's mobile app
    public string $renewalCardVariant = Tenant::DEFAULT_RENEWAL_CARD_VARIANT;

    // App Layout tab state — SDUI layout assignment for the tenant's mobile app
    public ?string $sduiLayoutKey = null;

    public string $sduiSource = 'asset';

    // Theme tab state — per-tenant palette + page section layout (lives in the tenant DB)
    public string $themePalette = ColorPalette::DEFAULT;

    /** Per-tenant logo aspect ratio (W:H), drives the upload cropper + public navbar. */
    public string $logoRatio = Theme::LOGO_RATIO_DEFAULT;

    public string $themePage = 'home';

    /**
     * Active selection in the combined chip row of the Theme tab.
     *
     * Valid values: any page slug from `config('home_sections')` (mirrors
     * `$themePage`) OR the literal string `'menu'` (navbar variant picker).
     */
    public string $activePane = 'home';

    /** Currently-selected public navbar variant slug for this tenant. */
    public string $menuVariant = 'classic';

    /**
     * Pre-computed payload for rendering live HTML previews of each navbar
     * variant inside the Menu tab cards. Built inside `$tenant->run(...)` so
     * the data reflects the tenant's actual theme, logo, org name, etc. The
     * Blade preview component (`<x-superadmin.menu-variant-preview>`) consumes
     * this array as the variables expected by `components.public.navigation-*`.
     *
     * @var array<string, mixed>
     */
    public array $menuPreviewData = [];

    /** @var array<int, array<string, mixed>> */
    public array $sectionRows = [];

    /**
     * Display Config group (theme tab) — per-tenant public-site display toggles.
     *
     * Whether the News & Notices marquee strip renders under the public navbar.
     * Persisted in the tenant DB as ThemeSetting `theme.marquee.enabled`
     * (value_bool); read by `App\View\Components\Public\NewsTicker`.
     */
    public bool $marqueeEnabled = false;

    /**
     * Display Config — hide the public navbar's "Login" + "Become Member" CTA
     * buttons for this tenant. Persisted as ThemeSetting `theme.cta_buttons.hidden`
     * (value_bool); read by `App\View\Components\Public\NavbarActions`.
     */
    public bool $ctaButtonsHidden = false;

    /**
     * Display Config — show business hours in the public navbar's right slot
     * (precedence over the CTA buttons). Toggle is persisted as ThemeSetting
     * `theme.business_hours.enabled` (value_bool); the open/close/days fields
     * below are persisted as value_string rows via saveBusinessHours().
     */
    public bool $businessHoursEnabled = false;

    /** Opening time, "HH:MM" 24-hour (ThemeSetting `theme.business_hours.open`). */
    public string $businessHoursOpen = '';

    /** Closing time, "HH:MM" 24-hour (ThemeSetting `theme.business_hours.close`). */
    public string $businessHoursClose = '';

    /**
     * Working days as lowercase short keys (sun..sat). Stored as a comma CSV in
     * value_string (`theme.business_hours.days`) — NOT value_json — because
     * Theme::all() only reads value_string/value_bool.
     *
     * @var array<int, string>
     */
    public array $businessHoursDays = [];

    /** Allowed working-day keys, fixed Sun → Sat. */
    public const BUSINESS_HOURS_DAYS = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

    public bool $themeLoaded = false;

    /**
     * True when the operator has changed something in the section editor since
     * last save / page load. Drives the disabled state of the "Save Layout"
     * button so we don't ship no-op writes (and so the operator gets an
     * unmistakable visual cue that they have unsaved changes).
     */
    public bool $sectionsDirty = false;

    // Legal tab state — superadmin-authored privacy/terms bodies (central DB).
    // English-only HTML, sanitized on save. Bound to hidden inputs that the
    // Trix Alpine wrapper keeps in sync with each <trix-editor>.
    public string $legalPrivacyBody = '';

    public string $legalTermsBody = '';

    /** True once the Legal tab has hydrated the bodies from the central table. */
    public bool $legalLoaded = false;

    // Pages tab state — superadmin-authored custom pages (central DB).
    // Same storage pattern as the Legal tab: no $tenant->run() needed.

    /** @var array<int, array<string, mixed>> Rows for the list view. */
    public array $pagesList = [];

    /** True once the Pages tab has hydrated the list from the central table. */
    public bool $pagesLoaded = false;

    /** Whether the create/edit pane is open. */
    public bool $pageFormOpen = false;

    /** Row id being edited; null while creating a new page. */
    public ?int $pageEditingId = null;

    public string $pageTitle = '';

    public string $pageSlug = '';

    /**
     * Once the operator edits the slug by hand (or an existing page is opened),
     * title edits stop auto-filling the slug.
     */
    public bool $pageSlugTouched = false;

    public bool $pageIsPublished = false;

    /** English-only HTML, sanitized on save (Purifier richtext profile). */
    public string $pageBody = '';

    public function mount(): void
    {
        $this->tenant->loadMissing('domains');

        $this->edit_name = $this->tenant->name;
        $this->edit_admin_name = $this->tenant->admin_name ?? '';
        $this->edit_admin_email = $this->tenant->admin_email ?? '';
        $this->edit_status = $this->tenant->status;
        $this->edit_sector_id = $this->tenant->sector_id;

        $requested = (string) request()->query('tab', '');
        if (in_array($requested, ['overview', 'subscription', 'modules', 'domains', 'secrets', 'exports', 'settings', 'legal', 'member-types', 'mobile-ui', 'app-layout', 'theme', 'colors', 'menu', 'pages', 'id-card'], true)) {
            $this->activeTab = $requested;
        }

        // Seed the combined chip-row selection so Blade has a stable initial
        // value before loadThemeTab() runs (especially when the operator
        // deep-links to ?tab=theme).
        if ($this->activeTab === 'theme') {
            $this->activePane = $this->themePage;
        }

        // Eagerly load the Menu pane data when deep-linking to ?tab=menu so the
        // live-render variant cards have their tenant theme payload on first
        // paint. Without this, $menuPreviewData stays empty and the cards fall
        // back to the gradient skeleton.
        if ($this->activeTab === 'menu') {
            $this->loadMenuPane();
        }

        // Eagerly hydrate the Legal tab bodies when deep-linking to ?tab=legal
        // so the Trix editors render with their persisted content on first paint.
        if ($this->activeTab === 'legal') {
            $this->loadLegalTab();
        }

        // Eagerly hydrate the Pages tab when deep-linking to ?tab=pages
        if ($this->activeTab === 'pages') {
            $this->loadPagesTab();
        }

        // Eagerly hydrate the App Layout tab when deep-linking to ?tab=app-layout
        if ($this->activeTab === 'app-layout') {
            $this->mountMobileUiTab();
        }
    }

    public function switchTab(string $tab): void
    {
        $this->activeTab = $tab;

        // Lazy-load the username from the tenant DB only when the operator
        // actually opens Settings. Avoids hitting the tenant connection on
        // every page render and keeps Overview snappy if the DB is unhealthy.
        if ($tab === 'settings' && $this->admin_username === '') {
            $this->admin_username = $this->resolveAdminUsername();
        }

        if ($tab === 'mobile-ui' || $tab === 'app-layout') {
            $this->mountMobileUiTab();
        }

        if ($tab === 'theme') {
            $this->loadThemeTab();
        }

        if ($tab === 'menu') {
            $this->loadMenuPane();
        }

        if ($tab === 'legal') {
            $this->loadLegalTab();
        }

        if ($tab === 'pages') {
            $this->loadPagesTab();
        }
    }

    // -----------------------------------------------------------------------
    // Theme tab — per-tenant palette + home section layout (tenant DB)
    // -----------------------------------------------------------------------

    public function setThemePage(string $page): void
    {
        if (! array_key_exists($page, config('home_sections', []))) {
            return;
        }

        $this->themePage = $page;
        $this->activePane = $page;
        // Loading a different page resets the editor to the persisted state for
        // that page, so any pending changes are gone — drop the dirty flag too.
        $this->sectionsDirty = false;
        $this->loadThemeTab();
    }

    public function loadThemeTab(): void
    {
        $page = $this->themePage;

        try {
            [$palette, $logoRatio, $overlay, $marqueeEnabled, $displayConfig] = $this->tenant->run(function () use ($page): array {
                return [
                    Theme::selectedPalette(),
                    Theme::get('theme.logo.ratio', Theme::LOGO_RATIO_DEFAULT),
                    Settings::getArray("theme.sections.{$page}", []),
                    (bool) Theme::get('theme.marquee.enabled', false),
                    [
                        'cta_hidden' => (bool) Theme::get('theme.cta_buttons.hidden', false),
                        'hours_enabled' => (bool) Theme::get('theme.business_hours.enabled', false),
                        'hours_open' => (string) Theme::get('theme.business_hours.open', ''),
                        'hours_close' => (string) Theme::get('theme.business_hours.close', ''),
                        'hours_days' => (string) Theme::get('theme.business_hours.days', ''),
                    ],
                ];
            });

            $this->themePalette = $palette;
            $this->logoRatio = Theme::normalizeLogoRatio($logoRatio);
            $this->sectionRows = PageSectionLayout::editorRows($page, $overlay);
            $this->marqueeEnabled = $marqueeEnabled;
            $this->ctaButtonsHidden = $displayConfig['cta_hidden'];
            $this->businessHoursEnabled = $displayConfig['hours_enabled'];
            $this->businessHoursOpen = $displayConfig['hours_open'];
            $this->businessHoursClose = $displayConfig['hours_close'];
            $this->businessHoursDays = NavbarActions::canonicalDays(
                array_filter(explode(',', $displayConfig['hours_days']), static fn ($d) => $d !== ''),
            );
            $this->themeLoaded = true;
        } catch (\Throwable $e) {
            $this->themeLoaded = false;
            session()->flash('theme_error', 'Could not access tenant database: '.$e->getMessage());
        }
    }

    public function loadMenuPane(): void
    {
        try {
            $data = $this->tenant->run(function (): array {
                $locale = app()->getLocale() ?: 'en';
                $theme = Theme::all();
                $palette = Theme::colors();
                $variant = (string) Theme::get('theme.navbar_variant', 'classic');

                return [
                    'variant' => $variant,
                    'preview' => [
                        'locale' => $locale,
                        'supportedLocales' => Settings::supportedLocales(),
                        'contactNumbers' => array_values(array_filter([
                            Settings::get('org.phone_primary', Settings::get('org.phone')),
                            Settings::get('org.phone_secondary'),
                        ])),
                        'supportEmail' => Settings::get('org.email'),
                        'socialLinks' => array_filter([
                            'facebook' => Settings::get('org.social.facebook'),
                            'instagram' => Settings::get('org.social.instagram'),
                            'youtube' => Settings::get('org.social.youtube'),
                            'x' => Settings::get('org.social.x'),
                            'tiktok' => Settings::get('org.social.tiktok'),
                        ]),
                        'topbarColor' => $palette['topbar_background'],
                        'paletteColors' => $palette,
                        'logoRatioCss' => Theme::logoAspectCss(Theme::get('theme.logo.ratio', '2:1')),
                        'logoUrl' => $theme['theme.logo.primary_path'] ?? asset('icons/logo.png'),
                        'orgName' => Settings::get("org.name_{$locale}", Settings::get('org.name_en', config('app.name'))),
                        'navLinks' => NavLinkResolver::navbar($locale, Settings::enabledModules()),
                        // Pre-resolve the navbar-actions slot state INSIDE the
                        // tenant scope. The preview partials render on the central
                        // domain (no tenancy), so Theme::get() at Blade-render
                        // time would return central defaults — resolve here and
                        // pass it through as $navbarActions. Labels use the
                        // preview $locale so they match the chosen language.
                        'navbarActions' => NavbarActions::resolveState($locale),
                    ],
                ];
            });

            $this->menuVariant = $data['variant'] !== '' ? $data['variant'] : 'classic';
            $this->menuPreviewData = $data['preview'];
        } catch (\Throwable $e) {
            $this->themeLoaded = false;
            session()->flash('theme_error', 'Could not access tenant database: '.$e->getMessage());
        }
    }

    public function selectMenuVariant(string $slug): void
    {
        $variants = config('menu_variants', []);
        if (! array_key_exists($slug, $variants)) {
            session()->flash('theme_error', "Unknown menu variant '{$slug}'.");

            return;
        }

        try {
            $this->tenant->run(function () use ($slug): void {
                ThemeSetting::query()->updateOrCreate(
                    ['key' => 'theme.navbar_variant'],
                    [
                        'value_string' => $slug,
                        'value_bool' => null,
                        'value_json' => null,
                        'value_int' => null,
                        'updated_by' => null,
                    ]
                );
                Theme::clear();
            });
        } catch (\Throwable $e) {
            session()->flash('theme_error', 'Could not access tenant database: '.$e->getMessage());

            return;
        }

        $this->menuVariant = $slug;
        session()->flash('message', 'Menu variant updated.');
    }

    public function applyThemePreset(string $slug): void
    {
        if (! ThemePreset::get($slug)) {
            session()->flash('theme_error', "Unknown preset '{$slug}'.");

            return;
        }

        $page = $this->themePage;

        try {
            $this->tenant->run(fn () => ThemePreset::apply($slug, null, $page));
        } catch (\Throwable $e) {
            session()->flash('theme_error', 'Could not access tenant database: '.$e->getMessage());

            return;
        }

        $this->loadThemeTab();
        session()->flash('message', "Preset '".ThemePreset::get($slug)['label']."' applied.");
    }

    public function selectThemePalette(string $slug): void
    {
        if (! ColorPalette::get($slug)) {
            session()->flash('theme_error', "Unknown palette '{$slug}'.");

            return;
        }

        try {
            $this->tenant->run(fn () => Theme::selectPalette($slug));
        } catch (\Throwable $e) {
            session()->flash('theme_error', 'Could not access tenant database: '.$e->getMessage());

            return;
        }

        $this->themePalette = $slug;
        session()->flash('message', 'Palette updated.');
    }

    public function selectLogoRatio(string $ratio): void
    {
        if (! in_array($ratio, Theme::LOGO_RATIOS, true)) {
            session()->flash('theme_error', "Unknown logo ratio '{$ratio}'.");

            return;
        }

        try {
            $this->tenant->run(function () use ($ratio): void {
                ThemeSetting::query()->updateOrCreate(
                    ['key' => 'theme.logo.ratio'],
                    [
                        'value_string' => $ratio,
                        'value_bool' => null,
                        'value_json' => null,
                        'value_int' => null,
                        'updated_by' => null,
                    ]
                );
                Theme::clear();
            });
        } catch (\Throwable $e) {
            session()->flash('theme_error', 'Could not access tenant database: '.$e->getMessage());

            return;
        }

        $this->logoRatio = $ratio;
        session()->flash('message', 'Logo ratio updated.');
    }

    /**
     * Display Config — flip the public News & Notices marquee on/off for this
     * tenant. Immediate-save toggle (mirrors selectLogoRatio / selectMenuVariant):
     * persists ThemeSetting `theme.marquee.enabled` (value_bool) in the tenant DB
     * and clears the theme cache so the public site reflects it at once.
     */
    public function toggleMarqueeEnabled(): void
    {
        $next = ! $this->marqueeEnabled;
        try {
            $this->tenant->run(function () use ($next): void {
                ThemeSetting::query()->updateOrCreate(
                    ['key' => 'theme.marquee.enabled'],
                    [
                        'value_string' => null,
                        'value_bool' => $next,
                        'value_json' => null,
                        'value_int' => null,
                        'updated_by' => null,
                    ]
                );
                Theme::clear();
            });
        } catch (\Throwable $e) {
            session()->flash('theme_error', 'Could not access tenant database: '.$e->getMessage());

            return;
        }

        $this->marqueeEnabled = $next;
        session()->flash('message', $next ? 'News & Notices marquee enabled.' : 'News & Notices marquee disabled.');
    }

    /**
     * Display Config — hide/show the public navbar's Login + Become Member CTA
     * buttons for this tenant. Immediate-save (mirrors toggleMarqueeEnabled):
     * persists ThemeSetting `theme.cta_buttons.hidden` (value_bool) and clears
     * the theme cache so the public site reflects it at once.
     */
    public function toggleCtaHidden(): void
    {
        $next = ! $this->ctaButtonsHidden;
        try {
            $this->tenant->run(function () use ($next): void {
                ThemeSetting::query()->updateOrCreate(
                    ['key' => 'theme.cta_buttons.hidden'],
                    [
                        'value_string' => null,
                        'value_bool' => $next,
                        'value_json' => null,
                        'value_int' => null,
                        'updated_by' => null,
                    ]
                );
                Theme::clear();
            });
        } catch (\Throwable $e) {
            session()->flash('theme_error', 'Could not access tenant database: '.$e->getMessage());

            return;
        }

        $this->ctaButtonsHidden = $next;
        session()->flash('message', $next ? 'Login & Become Member buttons hidden.' : 'Login & Become Member buttons shown.');
    }

    /**
     * Display Config — flip the public navbar business-hours slot on/off.
     * Immediate-save toggle: persists ThemeSetting `theme.business_hours.enabled`
     * (value_bool) and clears the theme cache. The open/close/days fields are
     * persisted separately via saveBusinessHours().
     */
    public function toggleBusinessHoursEnabled(): void
    {
        $next = ! $this->businessHoursEnabled;
        try {
            $this->tenant->run(function () use ($next): void {
                ThemeSetting::query()->updateOrCreate(
                    ['key' => 'theme.business_hours.enabled'],
                    [
                        'value_string' => null,
                        'value_bool' => $next,
                        'value_json' => null,
                        'value_int' => null,
                        'updated_by' => null,
                    ]
                );
                Theme::clear();
            });
        } catch (\Throwable $e) {
            session()->flash('theme_error', 'Could not access tenant database: '.$e->getMessage());

            return;
        }

        $this->businessHoursEnabled = $next;
        session()->flash('message', $next ? 'Business hours enabled.' : 'Business hours disabled.');
    }

    /**
     * Display Config — persist the business-hours open/close times and working
     * days. The three values are written as value_string rows (open/close as
     * "HH:MM", days as a comma CSV of sun..sat) — never value_json, since
     * Theme::all() only selects value_string/value_bool. Clears the theme cache.
     */
    public function saveBusinessHours(): void
    {
        $validated = $this->validate([
            'businessHoursOpen' => ['nullable', 'date_format:H:i'],
            'businessHoursClose' => ['nullable', 'date_format:H:i'],
            'businessHoursDays' => ['array'],
            'businessHoursDays.*' => [Rule::in(self::BUSINESS_HOURS_DAYS)],
        ]);

        // Canonicalize the day list to fixed Sun → Sat order, deduplicated.
        // Reflect it back into the bound prop immediately so the checkbox row
        // shows the normalized order regardless of how the boxes were ticked.
        $days = NavbarActions::canonicalDays($validated['businessHoursDays'] ?? []);
        $this->businessHoursDays = $days;
        $daysCsv = implode(',', $days);

        $open = (string) ($validated['businessHoursOpen'] ?? '');
        $close = (string) ($validated['businessHoursClose'] ?? '');

        try {
            $this->tenant->run(function () use ($open, $close, $daysCsv): void {
                foreach ([
                    'theme.business_hours.open' => $open,
                    'theme.business_hours.close' => $close,
                    'theme.business_hours.days' => $daysCsv,
                ] as $key => $value) {
                    ThemeSetting::query()->updateOrCreate(
                        ['key' => $key],
                        [
                            'value_string' => $value === '' ? null : $value,
                            'value_bool' => null,
                            'value_json' => null,
                            'value_int' => null,
                            'updated_by' => null,
                        ]
                    );
                }
                Theme::clear();
            });
        } catch (\Throwable $e) {
            session()->flash('theme_error', 'Could not access tenant database: '.$e->getMessage());

            return;
        }

        session()->flash('message', 'Business hours saved.');
    }

    public function moveSectionUp(int $index): void
    {
        if ($index < 1 || ! isset($this->sectionRows[$index], $this->sectionRows[$index - 1])) {
            return;
        }

        [$this->sectionRows[$index - 1], $this->sectionRows[$index]] = [$this->sectionRows[$index], $this->sectionRows[$index - 1]];
        $this->sectionRows = array_values($this->sectionRows);
        $this->sectionsDirty = true;
    }

    public function moveSectionDown(int $index): void
    {
        if (! isset($this->sectionRows[$index], $this->sectionRows[$index + 1])) {
            return;
        }

        [$this->sectionRows[$index], $this->sectionRows[$index + 1]] = [$this->sectionRows[$index + 1], $this->sectionRows[$index]];
        $this->sectionRows = array_values($this->sectionRows);
        $this->sectionsDirty = true;
    }

    public function toggleSectionVisible(int $index): void
    {
        if (! isset($this->sectionRows[$index])) {
            return;
        }

        $this->sectionRows[$index]['visible'] = ! ($this->sectionRows[$index]['visible'] ?? true);
        $this->sectionsDirty = true;
    }

    public function setSectionVariant(int $index, string $variant): void
    {
        if (! isset($this->sectionRows[$index])) {
            return;
        }

        $allowed = $this->sectionRows[$index]['variants'] ?? ['default'];
        $this->sectionRows[$index]['variant'] = in_array($variant, $allowed, true) ? $variant : 'default';
        $this->sectionsDirty = true;
    }

    public function saveThemeSections(): void
    {
        $overlay = [];
        foreach (array_values($this->sectionRows) as $order => $row) {
            $overlay[] = [
                'key' => $row['key'],
                'visible' => (bool) ($row['visible'] ?? true),
                'order' => $order,
                'variant' => $row['variant'] ?? 'default',
            ];
        }

        $page = $this->themePage;

        try {
            $this->tenant->run(function () use ($overlay, $page): void {
                AppSetting::updateValue("theme.sections.{$page}", ['value_json' => $overlay]);
                Settings::flushCache();
            });
        } catch (\Throwable $e) {
            session()->flash('theme_error', 'Could not access tenant database: '.$e->getMessage());

            return;
        }

        $this->sectionsDirty = false;
        session()->flash('message', 'Section layout saved.');
    }

    // -----------------------------------------------------------------------
    // Legal tab — per-tenant Privacy Policy + Terms & Conditions (central DB)
    // -----------------------------------------------------------------------

    /**
     * Hydrate the two legal bodies from the central tenant_legal_documents
     * table. Storage is CENTRAL (keyed by tenant_id), so — unlike the Theme /
     * Menu tabs — no $tenant->run() / tenant-DB access is needed here.
     */
    public function loadLegalTab(): void
    {
        $tenantId = (string) $this->tenant->getKey();

        $docs = TenantLegalDocument::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('type', TenantLegalDocument::TYPES)
            ->pluck('body', 'type');

        $this->legalPrivacyBody = (string) ($docs[TenantLegalDocument::TYPE_PRIVACY] ?? '');
        $this->legalTermsBody = (string) ($docs[TenantLegalDocument::TYPE_TERMS] ?? '');
        $this->legalLoaded = true;
    }

    /**
     * Max stored body length (~200KB). Generous for any privacy/terms policy
     * while capping the longText column against runaway / abusive payloads.
     */
    public const LEGAL_BODY_MAX = 200000;

    /** Max stored page body (~200KB) — same ceiling as legal documents. */
    public const PAGE_BODY_MAX = 200000;

    public function savePrivacy(): void
    {
        $this->validate([
            'legalPrivacyBody' => ['nullable', 'string', 'max:'.self::LEGAL_BODY_MAX],
        ]);

        $this->saveLegalDocument(TenantLegalDocument::TYPE_PRIVACY, $this->legalPrivacyBody, 'Privacy Policy saved.');
    }

    public function saveTerms(): void
    {
        $this->validate([
            'legalTermsBody' => ['nullable', 'string', 'max:'.self::LEGAL_BODY_MAX],
        ]);

        $this->saveLegalDocument(TenantLegalDocument::TYPE_TERMS, $this->legalTermsBody, 'Terms & Conditions saved.');
    }

    /**
     * Sanitize and persist one legal document body to the central table.
     * The richtext Purifier profile strips script/style/iframe/on* — see
     * config/purifier.php.
     */
    private function saveLegalDocument(string $type, string $rawBody, string $successMessage): void
    {
        $clean = trim($rawBody) === ''
            ? null
            : Purifier::clean($rawBody, 'richtext');

        TenantLegalDocument::query()->updateOrCreate(
            ['tenant_id' => (string) $this->tenant->getKey(), 'type' => $type],
            ['body' => $clean, 'updated_by' => auth('superadmin')->id()],
        );

        // Reflect the sanitized result back into the editor-bound property so the
        // operator sees exactly what was stored (e.g. stripped markup).
        if ($type === TenantLegalDocument::TYPE_PRIVACY) {
            $this->legalPrivacyBody = (string) $clean;
        } else {
            $this->legalTermsBody = (string) $clean;
        }

        session()->flash('message', $successMessage);
    }

    /**
     * Public, store-ready URLs for each legal document, rooted at the tenant's
     * primary domain. Null when the tenant has no domain on record yet.
     *
     * @return array{privacy: ?string, terms: ?string}
     */
    public function getLegalLinksProperty(): array
    {
        return [
            'privacy' => LegalDocumentLink::urlFor($this->tenant, TenantLegalDocument::TYPE_PRIVACY),
            'terms' => LegalDocumentLink::urlFor($this->tenant, TenantLegalDocument::TYPE_TERMS),
        ];
    }

    // -----------------------------------------------------------------------
    // Pages tab — superadmin-authored per-tenant custom pages (central DB)
    // -----------------------------------------------------------------------

    /**
     * Hydrate the page list from the central tenant_custom_pages table.
     */
    public function loadPagesTab(): void
    {
        $host = LegalDocumentLink::canonicalHost($this->tenant);

        $this->pagesList = TenantCustomPage::query()
            ->where('tenant_id', (string) $this->tenant->getKey())
            ->orderBy('title')
            ->get(['id', 'title', 'slug', 'is_published', 'updated_at'])
            ->map(fn (TenantCustomPage $p): array => [
                'id' => $p->id,
                'title' => $p->title,
                'slug' => $p->slug,
                'is_published' => $p->is_published,
                'updated_at' => $p->updated_at?->format('M d, Y H:i'),
                'url' => $host ? 'https://'.$host.'/pages/'.$p->slug : null,
            ])
            ->all();

        $this->pagesLoaded = true;
    }

    /** Open the form pane in create mode. */
    public function newPage(): void
    {
        $this->resetPageForm();
        $this->pageFormOpen = true;
    }

    /** Open the form pane for an existing page (scoped to this tenant). */
    public function editPage(int $id): void
    {
        $page = TenantCustomPage::query()
            ->where('tenant_id', (string) $this->tenant->getKey())
            ->find($id);

        if ($page === null) {
            return; // foreign/unknown id — never hydrate cross-tenant rows
        }

        $this->resetPageForm();
        $this->pageEditingId = $page->id;
        $this->pageTitle = $page->title;
        $this->pageSlug = $page->slug;
        $this->pageSlugTouched = true; // existing slugs never auto-follow title edits
        $this->pageIsPublished = $page->is_published;
        $this->pageBody = (string) $page->body;
        $this->pageFormOpen = true;
    }

    /** Close the form pane, discarding unsaved edits. */
    public function cancelPageForm(): void
    {
        $this->resetPageForm();
    }

    /**
     * Auto-fill the slug from the title until the operator touches the slug.
     * (Livewire updated-hooks fire only on client round-trips, so the
     * programmatic assignment below does not re-enter updatedPageSlug.)
     */
    public function updatedPageTitle(string $value): void
    {
        if (! $this->pageSlugTouched) {
            $this->pageSlug = Str::slug($value);
        }
    }

    public function updatedPageSlug(): void
    {
        $this->pageSlugTouched = true;
    }

    public function savePage(): void
    {
        $tenantId = (string) $this->tenant->getKey();

        $this->pageSlug = trim($this->pageSlug);

        $this->validate([
            'pageTitle' => ['required', 'string', 'max:150'],
            'pageSlug' => [
                'required', 'string', 'max:100',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('central.tenant_custom_pages', 'slug')
                    ->where('tenant_id', $tenantId)
                    ->ignore($this->pageEditingId),
            ],
            'pageBody' => ['nullable', 'string', 'max:'.self::PAGE_BODY_MAX],
        ], [
            'pageSlug.regex' => 'Slug may only contain lowercase letters, numbers and hyphens.',
            'pageSlug.unique' => 'This tenant already has a page with this slug.',
        ]);

        // The richtext Purifier profile strips script/style/iframe/on* and
        // keeps img[src|alt|width|height] — see config/purifier.php.
        $clean = trim($this->pageBody) === ''
            ? null
            : Purifier::clean($this->pageBody, 'richtext');

        $attributes = [
            'title' => $this->pageTitle,
            'slug' => $this->pageSlug,
            'body' => $clean,
            'is_published' => $this->pageIsPublished,
            'updated_by' => auth('superadmin')->id(),
        ];

        if ($this->pageEditingId !== null) {
            $record = TenantCustomPage::query()
                ->where('tenant_id', $tenantId)
                ->where('id', $this->pageEditingId)
                ->first();

            if ($record === null) {
                // Row vanished mid-edit (e.g. concurrent delete) — fail soft
                // instead of throwing a full-page error that destroys the
                // operator's edits. Key follows the tab-scoped flash pattern
                // (theme_error / module_error / credentials_error).
                session()->flash('pages_error', 'This page was deleted; your changes were not saved.');
                $this->resetPageForm();
                $this->loadPagesTab();

                return;
            }

            $record->update($attributes);
        } else {
            $created = TenantCustomPage::create(['tenant_id' => $tenantId] + $attributes);
            $this->pageEditingId = $created->id; // stay in edit mode on the new row
        }

        // Reflect the sanitized result back into the editor-bound property so
        // the operator sees exactly what was stored (e.g. stripped markup).
        $this->pageBody = (string) $clean;
        $this->pageSlugTouched = true;

        $this->loadPagesTab();
        session()->flash('message', 'Page saved.');
    }

    public function deletePage(int $id): void
    {
        TenantCustomPage::query()
            ->where('tenant_id', (string) $this->tenant->getKey())
            ->where('id', $id)
            ->delete();

        if ($this->pageEditingId === $id) {
            $this->resetPageForm();
        }

        $this->loadPagesTab();
        session()->flash('message', 'Page deleted.');
    }

    private function resetPageForm(): void
    {
        $this->pageFormOpen = false;
        $this->pageEditingId = null;
        $this->pageTitle = '';
        $this->pageSlug = '';
        $this->pageSlugTouched = false;
        $this->pageIsPublished = false;
        $this->pageBody = '';
    }

    protected function mountMobileUiTab(): void
    {
        $this->renewalCardVariant = $this->tenant->renewal_card_variant;
        $this->sduiLayoutKey = data_get($this->tenant->platform_settings, 'sdui.layout_key');
        $this->sduiSource = data_get($this->tenant->platform_settings, 'sdui.source', 'asset');
    }

    public function saveMobileUi(): void
    {
        $this->validate([
            'renewalCardVariant' => ['required', Rule::in(Tenant::RENEWAL_CARD_VARIANTS)],
        ]);

        $settings = $this->tenant->platform_settings ?? [];
        data_set($settings, 'schema_version', Tenant::PLATFORM_UI_SCHEMA_VERSION);
        data_set($settings, 'ui.renewal_card_variant', $this->renewalCardVariant);

        $this->tenant->forceFill(['platform_settings' => $settings])->save();
        $this->tenant->refresh();

        session()->flash('mobile_ui_saved', 'Mobile UI variant saved.');
    }

    public function saveAppLayout(): void
    {
        // Validate source
        if (! in_array($this->sduiSource, ['asset', 'api'], true)) {
            $this->addError('sduiSource', 'Source must be "asset" or "api".');

            return;
        }

        // Validate layout key when provided
        if ($this->sduiLayoutKey !== null && $this->sduiLayoutKey !== '') {
            $exists = SduiLayout::where('key', $this->sduiLayoutKey)
                ->where('status', 'published')
                ->exists();

            if (! $exists) {
                $this->addError('sduiLayoutKey', 'The selected layout does not exist or is not published.');

                return;
            }
        }

        $s = $this->tenant->platform_settings ?? [];
        data_set($s, 'schema_version', Tenant::PLATFORM_UI_SCHEMA_VERSION);
        data_set($s, 'sdui.layout_key', ($this->sduiLayoutKey !== null && $this->sduiLayoutKey !== '') ? $this->sduiLayoutKey : null);
        data_set($s, 'sdui.source', $this->sduiSource);

        $this->tenant->forceFill(['platform_settings' => $s])->save();
        $this->tenant->refresh();

        session()->flash('app_layout_saved', 'App layout assignment saved.');
    }

    public function assignPlan(): void
    {
        $this->validate([
            'selectedPlanId' => ['required', 'integer', Rule::exists('central.plans', 'id')->where('is_active', true)],
            'selectedBillingCycle' => ['required', Rule::in(['monthly', 'yearly'])],
        ]);

        $plan = Plan::findOrFail($this->selectedPlanId);

        // Cancel any currently active/trial subscription for this tenant
        TenantSubscription::where('tenant_id', $this->tenant->getKey())
            ->whereIn('status', ['active', 'trial'])
            ->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
            ]);

        $start = now()->startOfDay();
        $end = $this->selectedBillingCycle === 'yearly'
            ? $start->copy()->addYear()->subDay()
            : $start->copy()->addMonth()->subDay();

        TenantSubscription::create([
            'tenant_id' => $this->tenant->getKey(),
            'plan_id' => $plan->id,
            'status' => 'active',
            'billing_cycle' => $this->selectedBillingCycle,
            'current_period_start' => $start->toDateString(),
            'current_period_end' => $end->toDateString(),
        ]);

        $this->selectedPlanId = null;
        $this->selectedBillingCycle = 'monthly';

        session()->flash('message', "Plan '{$plan->name}' assigned to {$this->tenant->name}.");
    }

    public function cancelSubscription(int $subscriptionId): void
    {
        $sub = TenantSubscription::where('tenant_id', $this->tenant->getKey())
            ->whereKey($subscriptionId)
            ->firstOrFail();

        $sub->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
        ]);

        session()->flash('message', 'Subscription cancelled.');
    }

    public function suspend(): void
    {
        $this->tenant->update([
            'status' => 'suspended',
            'suspended_at' => now(),
            'suspended_reason' => 'Suspended by superadmin',
        ]);
        $this->tenant->refresh();
        session()->flash('message', "Tenant '{$this->tenant->name}' has been suspended.");
    }

    public function reactivate(): void
    {
        $this->tenant->update([
            'status' => 'active',
            'suspended_at' => null,
            'suspended_reason' => null,
        ]);
        $this->tenant->refresh();
        session()->flash('message', "Tenant '{$this->tenant->name}' has been reactivated.");
    }

    public function requestDeletion(): void
    {
        $this->tenant->update([
            'status' => 'pending_deletion',
            'deletion_requested_at' => now(),
            'deletion_scheduled_at' => now()->addDays(30),
        ]);
        $this->tenant->refresh();
        session()->flash('message', 'Tenant marked for deletion in 30 days.');
    }

    public function cancelDeletion(): void
    {
        $this->tenant->update([
            'status' => 'active',
            'deletion_requested_at' => null,
            'deletion_scheduled_at' => null,
        ]);
        $this->tenant->refresh();
        session()->flash('message', 'Deletion cancelled.');
    }

    public function saveDetails(): void
    {
        $data = $this->validate([
            'edit_name' => ['required', 'string', 'max:255'],
            'edit_admin_name' => ['required', 'string', 'max:255'],
            'edit_admin_email' => ['required', 'email', 'max:255'],
            'edit_status' => ['required', Rule::in(['active', 'suspended', 'trial', 'pending_deletion', 'provisioning'])],
            'edit_sector_id' => ['required', 'integer', Rule::exists('central.sectors', 'id')],
        ]);

        $this->tenant->update([
            'name' => $data['edit_name'],
            'admin_name' => $data['edit_admin_name'],
            'admin_email' => $data['edit_admin_email'],
            'status' => $data['edit_status'],
            'sector_id' => $data['edit_sector_id'],
        ]);

        $this->tenant->refresh();

        session()->flash('message', 'Tenant details updated.');
    }

    public function updateAdminCredentials(): void
    {
        $rules = [
            'admin_username' => ['required', 'string', 'min:3', 'max:50', 'alpha_dash'],
            'admin_password' => ['nullable', 'string', 'min:8', 'max:255', 'confirmed'],
        ];

        $data = $this->validate($rules);

        $lookupEmail = $this->tenant->admin_email;
        if ($lookupEmail === null || $lookupEmail === '') {
            session()->flash('credentials_error', 'Tenant has no admin email recorded; cannot locate admin user.');

            return;
        }

        try {
            $result = $this->tenant->run(function () use ($data, $lookupEmail) {
                $admin = AdminUser::where('email', $lookupEmail)->first();
                if ($admin === null) {
                    return ['ok' => false, 'error' => "No admin user found in tenant DB for {$lookupEmail}."];
                }

                if ($data['admin_username'] !== $admin->username) {
                    $duplicate = AdminUser::where('username', $data['admin_username'])
                        ->whereKeyNot($admin->getKey())
                        ->exists();
                    if ($duplicate) {
                        return ['ok' => false, 'error' => "Username '{$data['admin_username']}' is already taken in this tenant."];
                    }
                    $admin->username = $data['admin_username'];
                }

                if (! empty($data['admin_password'])) {
                    $admin->password = Hash::make($data['admin_password']);
                }

                $admin->save();

                return ['ok' => true];
            });
        } catch (\Throwable $e) {
            session()->flash('credentials_error', 'Could not access tenant database: '.$e->getMessage());

            return;
        }

        if (! $result['ok']) {
            session()->flash('credentials_error', $result['error']);

            return;
        }

        $this->admin_password = '';
        $this->admin_password_confirmation = '';

        session()->flash('message', 'Admin credentials updated.');
    }

    private function resolveAdminUsername(): string
    {
        $email = $this->tenant->admin_email;
        if ($email === null || $email === '') {
            return '';
        }

        try {
            return $this->tenant->run(function () use ($email) {
                return (string) (AdminUser::where('email', $email)->value('username') ?? '');
            });
        } catch (\Throwable $e) {
            return '';
        }
    }

    public function installModule(string $moduleKey): void
    {
        $this->changeModuleInstalled($moduleKey, true);
    }

    public function uninstallModule(string $moduleKey): void
    {
        $this->changeModuleInstalled($moduleKey, false);
    }

    private function changeModuleInstalled(string $moduleKey, bool $installed): void
    {
        if (! ModuleRegistry::exists($moduleKey)) {
            session()->flash('module_error', "Module '{$moduleKey}' is not in the manifest.");

            return;
        }

        try {
            app(ModuleStateService::class)->setInstalled(
                $this->tenant,
                $moduleKey,
                $installed,
                null,
            );
        } catch (MissingDependenciesException $e) {
            session()->flash('module_error', "Cannot install '{$moduleKey}': missing dependencies — ".implode(', ', $e->missing).'.');

            return;
        } catch (HasDependentsException $e) {
            session()->flash('module_error', "Cannot uninstall '{$moduleKey}': installed dependents — ".implode(', ', $e->dependents).'.');

            return;
        } catch (SectorDoesNotAllowException $e) {
            session()->flash('module_error', "Module '{$moduleKey}' is not available for this tenant's sector.");

            return;
        } catch (TenantExcludedException $e) {
            // Denylist refusal (`exclude_tenants`) — same clean flash as the
            // sector refusal above, never an uncaught 500.
            session()->flash('module_error', "Module '{$moduleKey}' is not available for this tenant (exclude_tenants).");

            return;
        }

        session()->flash('message', $installed
            ? "Module '{$moduleKey}' installed."
            : "Module '{$moduleKey}' uninstalled.");
    }

    /**
     * Build the list of modules for the Modules tab, scoped to this tenant's sector.
     *
     * Sector membership is the install contract — out-of-sector modules are not
     * surfaced in the UI because installing one throws SectorDoesNotAllowException.
     * Tenant-locked modules (`only_tenants`, e.g. `ncda_business_directory`) are
     * an exception: they bypass the sector check entirely, so they're appended
     * here (via the tenant slug overlay) whenever this tenant is on their
     * allowlist, regardless of sector.
     *
     * @return array{sector_key: string, in_sector: array<int, array<string, mixed>>}
     */
    public function getModuleRowsProperty(): array
    {
        $sectorKey = $this->tenant->sector?->key ?? 'generic';
        $inSector = ModuleRegistry::forSector($sectorKey, $this->tenant->slug)->keyBy('key');

        $tenantModules = TenantModule::where('tenant_id', $this->tenant->id)
            ->get()
            ->keyBy('module_key');

        $rows = $inSector->map(function ($module) use ($tenantModules) {
            $row = $tenantModules->get($module->key);

            return [
                'key' => $module->key,
                'name' => $module->name,
                'description' => $module->description,
                'icon' => $module->icon,
                'color' => $module->color,
                'category' => $module->category,
                'requires' => $module->requires,
                'installed' => (bool) ($row?->is_installed),
                'has_row' => $row !== null,
                'installed_at' => $row?->installed_at,
                'uninstalled_at' => $row?->uninstalled_at,
            ];
        })->values()->all();

        return [
            'sector_key' => $sectorKey,
            'in_sector' => $rows,
        ];
    }

    public function getTenantStatsProperty(): array
    {
        $stats = ['members' => 0, 'admins' => 0, 'storage_mb' => 0];

        try {
            $this->tenant->run(function () use (&$stats) {
                $stats['members'] = User::count();
                $stats['admins'] = AdminUser::count();
            });
        } catch (\Throwable $e) {
            // Tenant DB may not be accessible
        }

        $stats['storage_mb'] = round(($this->tenant->storage_used_bytes ?? 0) / 1048576, 1);

        return $stats;
    }

    public function render(): View
    {
        $subscriptions = TenantSubscription::with('plan')
            ->where('tenant_id', $this->tenant->getKey())
            ->orderByDesc('id')
            ->get();

        $activeSubscription = $subscriptions->firstWhere(
            fn ($s) => in_array($s->status, ['active', 'trial'], true),
        );

        $availablePlans = Plan::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('price_monthly')
            ->get();

        // Precompute which pages have at least one section with >1 variants.
        // Pages where every section is locked to ['default'] (e.g. contact, about
        // today) render a read-only placeholder card instead of the section editor.
        $pageHasVariants = [];
        foreach (config('home_sections', []) as $page => $sections) {
            $pageHasVariants[$page] = collect($sections)->contains(fn ($variants) => count($variants) > 1);
        }

        return view('livewire.superadmin.tenants.tenant-detail', [
            'stats' => $this->tenantStats,
            'subscriptions' => $subscriptions,
            'activeSubscription' => $activeSubscription,
            'availablePlans' => $availablePlans,
            'moduleRows' => $this->moduleRows,
            'palettes' => ColorPalette::all(),
            'logoRatios' => Theme::LOGO_RATIOS,
            'presets' => ThemePreset::all(),
            'themePages' => array_keys(config('home_sections', [])),
            'menuVariants' => config('menu_variants', []),
            'pageHasVariants' => $pageHasVariants,
            'sduiLayouts' => SduiLayout::where('status', 'published')->orderBy('key')->get(),
        ])->layout('layouts.superadmin-dashboard', [
            'title' => $this->tenant->name,
        ]);
    }
}
