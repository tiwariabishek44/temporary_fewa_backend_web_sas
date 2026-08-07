<?php

namespace App\Support\Navigation;

use App\Models\AdrReport;
use App\Models\MembershipRequest;
use App\Models\Payment;
use App\Models\RemovalRequest;
use App\Models\SupportTicket;
use App\Support\Availability\BusinessSourceResolver;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Support\Collection;

/**
 * Admin navigation data — single source of truth.
 *
 * Builds the admin nav arrays consumed by THREE renderers:
 *   - the desktop sidebar (layouts/dashboard.blade.php)
 *   - the mobile home icon-grid (partials/admin-home-grid.blade.php)
 *   - the mobile bottom-bar "More" sheet (partials/admin-bottom-nav.blade.php)
 *
 * Keeping the gating/permissions/routes here (and ONLY here) prevents the
 * recurring "parallel menu resolver drifted → links silently vanished" class
 * of bug. Do NOT duplicate this list in a renderer; iterate the returned arrays.
 *
 * WHY THIS IS PHP AND NOT A BLADE PARTIAL (the @include-scope trap):
 * This logic used to live in a Blade partial (layouts/partials/admin-nav-data.blade.php)
 * that was pulled in with `@include`. Blade `@include` runs the included view in an
 * ISOLATED scope (Illuminate\Filesystem\Filesystem::getRequire uses a static closure
 * that `extract($data)`s only the variables PASSED IN). Variables a partial CREATES in
 * its own `@php` block do NOT propagate back to the including view. So after
 * `@include('admin-nav-data')`, the parent's `$isAdmin`, `$adminNavStandalone`, etc. were
 * UNDEFINED → every admin page returned HTTP 500 (P0 prod outage, 2026-06-15).
 *
 * A "single source of truth" for DATA must therefore live in PHP that RETURNS values,
 * not in a Blade partial that sets variables (a variable-setting partial can only ever
 * feed itself). Consumers call:
 *
 *     @php(extract(\App\Support\Navigation\AdminNavBuilder::build()))
 *
 * which runs in the consumer's OWN view scope, so `extract()` adds the keys there and
 * the variables become defined. Do NOT reintroduce a variable-setting include partial.
 *
 * Returns the keys:
 *   userGuard          — the 'web' guard instance
 *   adminGuard         — the 'admin' guard instance
 *   isAdminContext     — bool, true when the current route is an admin.* route
 *   isAdmin            — bool, true when in an authenticated admin context
 *   adminNavStandalone — Collection of top-level items (Dashboard), permission-filtered
 *   adminNavGroups     — array of grouped items (already permission-filtered)
 *   modules            — enabled-module map (also used elsewhere in the shell)
 *   navItems           — non-admin (user) nav items, when not in admin context
 */
class AdminNavBuilder
{
    /**
     * Memoised hasApprovedBusinessListing() results, keyed by
     * "<request id>:<user id>". Request-scoped (see MemberShortcuts for the same
     * pattern): the sidebar item and the /you Availability tile can both ask on
     * one page render, and it must cost one lookup, not two.
     *
     * @var array<string, bool>
     */
    private static array $approvedListingMemo = [];

    /**
     * @return array{
     *     userGuard: Guard,
     *     adminGuard: Guard,
     *     isAdminContext: bool,
     *     isAdmin: bool,
     *     adminNavStandalone: Collection,
     *     adminNavGroups: array,
     *     modules: array,
     *     navItems: array
     * }
     */
    public static function build(): array
    {
        $userGuard = auth('web');
        $adminGuard = auth('admin');
        $isAdminContext = request()->routeIs('admin.*');
        $isAdmin = $isAdminContext && $adminGuard->check();
        $adminNavGroups = [];
        $navItems = [];
        $modules = [];
        $adminNavStandalone = collect();

        if ($isAdmin) {
            $standaloneItems = [
                ['label' => __('nav.admin.dashboard'), 'route' => 'admin.dashboard', 'permission' => 'admin.dashboard.view', 'icon' => 'nav-admin-dashboard'],
            ];

            $adminNavStandalone = collect($standaloneItems)
                ->filter(fn ($item) => PermissionHelper::adminCan($adminGuard->user(), $item['permission']))
                ->values();

            $modules = Settings::enabledModules();

            $contentItems = [];
            if ($modules['events']) {
                $contentItems[] = ['label' => __('nav.admin.events'), 'route' => 'admin.events.index', 'permission' => 'cms.events.manage', 'icon' => 'nav-admin-events'];
            }
            $contentItems[] = ['label' => __('nav.admin.news'), 'route' => 'admin.news.index', 'permission' => 'cms.news.manage', 'icon' => 'nav-admin-news'];
            $contentItems[] = ['label' => __('nav.admin.notices'), 'route' => 'admin.notices.index', 'permission' => 'cms.notices.manage', 'icon' => 'nav-admin-notices'];
            if ($modules['press_releases'] ?? false) {
                $contentItems[] = ['label' => __('nav.admin.press_releases'), 'route' => 'admin.press-releases.index', 'permission' => 'cms.press_releases.manage', 'icon' => 'nav-admin-press-releases'];
            }
            if ($modules['app_slider']) {
                $contentItems[] = ['label' => __('nav.admin.app_manage'), 'route' => 'admin.app-manage.index', 'permission' => 'cms.app-slider.manage', 'icon' => 'nav-admin-app-manage'];
            }
            if ($modules['ad_banner'] ?? false) {
                $contentItems[] = ['label' => __('nav.admin.ad_banners'), 'route' => 'admin.ad-banners.index', 'permission' => 'ad_banner.view', 'icon' => 'nav-admin-ad-banners'];
            }
            if ($modules['cms_pages']) {
                $contentItems[] = ['label' => __('nav.admin.cms'), 'route' => 'admin.cms.pages.index', 'permission' => 'cms.home.manage', 'icon' => 'nav-admin-cms-pages'];
                $contentItems[] = ['label' => __('nav.admin.menu_builder'), 'route' => 'admin.cms.menu-builder', 'permission' => 'cms.home.manage', 'icon' => 'nav-admin-menu-builder'];
                $contentItems[] = ['label' => __('nav.admin.associates'), 'route' => 'admin.associates.index', 'permission' => 'cms.associates.manage', 'icon' => 'nav-admin-associates'];
            }
            if ($modules['board_members'] ?? false) {
                $contentItems[] = ['label' => __('nav.admin.board_members'), 'route' => 'admin.board-members.index', 'permission' => 'board.manage', 'icon' => 'nav-admin-board'];
                $contentItems[] = ['label' => __('nav.admin.vision'), 'route' => 'admin.vision.edit', 'permission' => 'board.manage', 'icon' => 'nav-admin-cms-about'];
            }
            if ($modules['media_gallery']) {
                $contentItems[] = ['label' => __('nav.admin.media_gallery'), 'route' => 'admin.media.albums.index', 'permission' => 'media.manage', 'icon' => 'nav-admin-media'];
            }
            if ($modules['downloads'] ?? false) {
                $contentItems[] = ['label' => __('nav.admin.downloads'), 'route' => 'admin.downloads.index', 'permission' => 'downloads.manage', 'icon' => 'nav-admin-downloads'];
            }
            $supportPendingCount = PermissionHelper::adminCan($adminGuard->user(), 'support.tickets.manage')
                ? SupportTicket::query()->whereIn('status', [SupportTicket::STATUS_OPEN, SupportTicket::STATUS_PENDING_ADMIN])->count()
                : 0;
            $contentItems[] = ['label' => __('nav.admin.support_tickets'), 'route' => 'admin.support.tickets.index', 'permission' => 'support.tickets.manage', 'icon' => 'nav-admin-support', 'badge' => $supportPendingCount];
            $contentItems[] = ['label' => __('nav.admin.cms_contact_messages'), 'route' => 'admin.cms.contact.messages', 'permission' => 'cms.contact.messages.view', 'icon' => 'nav-admin-cms-contact-messages'];
            $removalPendingCount = PermissionHelper::adminCan($adminGuard->user(), 'cms.removal-requests.view')
                ? RemovalRequest::query()->where('status', RemovalRequest::STATUS_PENDING)->count()
                : 0;
            $contentItems[] = ['label' => __('nav.admin.cms_removal_requests'), 'route' => 'admin.cms.removal-requests', 'permission' => 'cms.removal-requests.view', 'icon' => 'nav-admin-cms-removal-requests', 'badge' => $removalPendingCount];

            // Unseen-count badges (mirror the removal-request pattern): permission-gated inline counts.
            $membershipPendingCount = PermissionHelper::adminCan($adminGuard->user(), 'membership.members.manage')
                ? MembershipRequest::query()->where('status', 'pending_review')->count()
                : 0;
            $paymentPendingCount = PermissionHelper::adminCan($adminGuard->user(), 'invoices.view')
                ? Payment::query()->where('status', Payment::STATUS_PENDING_REVIEW)->count()
                : 0;

            $rawGroups = [
                [
                    'title' => __('nav.sections.member_management'),
                    'items' => [
                        ['label' => __('nav.admin.members'), 'route' => 'admin.membership.index', 'permission' => 'membership.members.manage', 'icon' => 'nav-admin-members', 'badge' => $membershipPendingCount],
                        ['label' => __('nav.admin.renewals'), 'route' => 'admin.renewals.dashboard', 'permission' => 'membership.renewals.view', 'icon' => 'nav-admin-renewals'],
                    ],
                ],
                [
                    'title' => __('nav.sections.payment_management'),
                    'items' => [
                        ['label' => __('nav.admin.payments'), 'route' => 'admin.payments.index', 'permission' => 'invoices.view', 'icon' => 'nav-admin-invoices', 'badge' => $paymentPendingCount],
                    ],
                ],
                [
                    'title' => __('nav.sections.content_management'),
                    'items' => $contentItems,
                ],
            ];

            if ($modules['fund_raiser'] ?? false) {
                $rawGroups[] = [
                    'title' => __('nav.sections.fundraising'),
                    'items' => [
                        ['label' => __('nav.admin.fundraiser'), 'route' => 'admin.fundraiser.index', 'permission' => 'fundraiser.campaigns.manage', 'icon' => 'nav-admin-fundraiser'],
                        ['label' => __('nav.admin.fundraiser_reports'), 'route' => 'admin.fundraiser.reports.index', 'permission' => 'fundraiser.reports.view', 'icon' => 'nav-admin-fundraiser-reports'],
                    ],
                ];
            }

            if ($modules['business_directory'] ?? false) {
                $rawGroups[] = [
                    'title' => __('nav.admin.business_directory'),
                    'items' => [
                        ['label' => __('nav.admin.business_listings'), 'route' => 'admin.business-directory.index', 'permission' => 'business_directory.view', 'icon' => 'nav-admin-business-directory'],
                    ],
                ];
            }

            // The NCDA fork gets its OWN title. It used to reuse
            // `nav.admin.business_directory`, so a tenant holding both modules
            // (NCDA did) rendered two sidebar groups with the IDENTICAL label —
            // the visible "duplicate directory" symptom, and indistinguishable
            // to an admin. Distinct labels keep the two legible even if a tenant
            // ever legitimately runs both.
            if ($modules['ncda_business_directory'] ?? false) {
                $rawGroups[] = [
                    'title' => __('nav.admin.ncda_business_directory'),
                    'items' => [
                        ['label' => __('nav.admin.ncda_business_listings'), 'route' => 'admin.ncda-business-directory.index', 'permission' => 'ncda_business_directory.view', 'icon' => 'nav-admin-business-directory'],
                    ],
                ];
            }

            if ($modules['loans'] ?? false) {
                $rawGroups[] = [
                    'title' => __('nav.sections.loan_management'),
                    'collapsible' => true,
                    'label' => __('nav.sections.loan_management'),
                    'icon' => 'nav-admin-loans',
                    'items' => [
                        ['label' => __('nav.admin.loans_dashboard'), 'route' => 'admin.loans.dashboard', 'permission' => 'loans.view', 'icon' => 'nav-admin-loans-dashboard'],
                        ['label' => __('nav.admin.loans_active'), 'route' => 'admin.loans.index', 'permission' => 'loans.view', 'icon' => 'nav-admin-loans-active'],
                        ['label' => __('nav.admin.loans_overdue'), 'route' => 'admin.loans.overdue', 'permission' => 'loans.view', 'icon' => 'nav-admin-loans-overdue'],
                        ['label' => __('nav.admin.loans_due_reminders'), 'route' => 'admin.loans.due-reminders', 'permission' => 'loans.view', 'icon' => 'nav-admin-loans-due-reminders'],
                        ['label' => __('nav.admin.loans_history'), 'route' => 'admin.loans.history', 'permission' => 'loans.view_reports', 'icon' => 'nav-admin-loans-history'],
                        ['label' => __('nav.admin.loans_frequencies'), 'route' => 'admin.loans.settings.frequencies', 'permission' => 'loans.settings.manage', 'icon' => 'nav-admin-loans-frequencies'],
                        ['label' => __('nav.admin.loans_notification_rules'), 'route' => 'admin.loans.settings.notification-rules', 'permission' => 'loans.settings.manage', 'icon' => 'nav-admin-loans-notification-rules'],
                        ['label' => __('nav.admin.loans_notification_timing'), 'route' => 'admin.loans.settings.notification-timing', 'permission' => 'loans.settings.manage', 'icon' => 'nav-admin-loans-notification-timing'],
                    ],
                ];
            }

            if ($modules['accounting'] ?? false) {
                $rawGroups[] = [
                    'title' => __('nav.sections.accounting'),
                    'collapsible' => true,
                    'label' => __('nav.sections.accounting'),
                    'icon' => 'nav-admin-accounting-reports',
                    'items' => [
                        ['label' => __('nav.admin.accounting_dashboard'), 'route' => 'admin.accounting.dashboard', 'permission' => 'accounting.view', 'icon' => 'nav-admin-accounting-dashboard'],
                        ['label' => __('nav.admin.accounting_transactions'), 'route' => 'admin.accounting.transactions.index', 'permission' => 'accounting.view', 'icon' => 'nav-admin-accounting-transactions'],
                        ['label' => __('nav.admin.accounting_categories'), 'route' => 'admin.accounting.categories', 'permission' => 'accounting.manage_categories', 'icon' => 'nav-admin-accounting-categories'],
                        ['label' => __('nav.admin.accounting_reports'), 'route' => 'admin.accounting.reports', 'permission' => 'accounting.view_reports', 'icon' => 'nav-admin-accounting-reports'],
                        ['label' => __('nav.admin.accounting_settings'), 'route' => 'admin.accounting.settings', 'permission' => 'accounting.manage_categories', 'icon' => 'nav-admin-accounting-settings'],
                    ],
                ];
            }

            if ($modules['saving_schemes'] ?? false) {
                $rawGroups[] = [
                    'title' => __('nav.admin.saving_schemes'),
                    'collapsible' => true,
                    'label' => __('nav.admin.saving_schemes'),
                    'icon' => 'nav-admin-saving-categories',
                    'items' => [
                        ['label' => __('nav.admin.saving_schemes_list'), 'route' => 'admin.saving-schemes.index', 'permission' => 'saving_schemes.view', 'icon' => 'nav-admin-saving-schemes'],
                        ['label' => __('nav.admin.saving_scheme_categories'), 'route' => 'admin.saving-schemes.categories.index', 'permission' => 'saving_schemes.view', 'icon' => 'nav-admin-saving-categories'],
                    ],
                ];
            }

            if ($modules['voting'] ?? false) {
                $rawGroups[] = [
                    'title' => __('voting.polls'),
                    'items' => [
                        ['label' => __('voting.polls'), 'route' => 'admin.voting.index', 'permission' => 'voting.view', 'icon' => 'nav-admin-voting'],
                    ],
                ];
            }

            if ($modules['adr_reporting'] ?? false) {
                // ADR reports awaiting review carry the unreviewed status 'submitted' (no model constant defined).
                $adrPendingCount = PermissionHelper::adminCan($adminGuard->user(), 'adr.reports.view')
                    ? AdrReport::query()->where('status', 'submitted')->count()
                    : 0;
                $rawGroups[] = [
                    'title' => __('nav.admin.adr_reporting'),
                    'items' => [
                        ['label' => __('nav.admin.adr_reports'), 'route' => 'admin.adr.reports.index', 'permission' => 'adr.reports.view', 'icon' => 'nav-admin-adr', 'badge' => $adrPendingCount],
                    ],
                ];
            }

            if ($modules['recall_reporting'] ?? false) {
                $rawGroups[] = [
                    'title' => __('nav.admin.recall_reporting'),
                    'items' => [
                        ['label' => __('nav.admin.recalls'), 'route' => 'admin.recalls.index', 'permission' => 'recall.notices.view', 'icon' => 'nav-admin-recalls'],
                    ],
                ];
            }

            if ($modules['legal_documents'] ?? false) {
                $rawGroups[] = [
                    'title' => __('nav.admin.legal'),
                    'items' => [
                        ['label' => __('nav.admin.legal'), 'route' => 'admin.legal.index', 'permission' => 'legal.view', 'icon' => 'nav-admin-legal'],
                    ],
                ];
            }

            if ($modules['medicines'] ?? false) {
                $rawGroups[] = [
                    'title' => __('medicines.title'),
                    'items' => [
                        ['label' => __('medicines.title'), 'route' => 'admin.medicines.index', 'permission' => 'medicines.manage', 'icon' => 'nav-admin-medicines'],
                    ],
                ];
            }

            if ($modules['form_generator'] ?? false) {
                $rawGroups[] = [
                    'title' => __('nav.admin.forms'),
                    'items' => [
                        ['label' => __('nav.admin.forms'), 'route' => 'admin.forms.index', 'permission' => 'form_generator.view', 'icon' => 'nav-admin-forms'],
                    ],
                ];
            }

            if ($modules['bulk_sms']) {
                $rawGroups[] = [
                    'title' => __('nav.sections.messaging'),
                    'items' => [
                        ['label' => __('nav.admin.bulk_sms'), 'route' => 'admin.messaging.sms.index', 'permission' => 'messaging.sms.manage', 'icon' => 'nav-admin-bulk-sms'],
                    ],
                ];
            }

            if ($modules['admin_mailbox'] ?? false) {
                $rawGroups[] = [
                    'title' => __('nav.sections.mailbox'),
                    'items' => [
                        ['label' => __('nav.admin.mailbox'), 'route' => 'admin.mailbox.index', 'permission' => 'mailbox.access', 'icon' => 'nav-admin-mailbox'],
                    ],
                ];
            }

            if ($modules['chats'] ?? false) {
                $rawGroups[] = [
                    'title' => __('chat.page.heading'),
                    'items' => [
                        ['label' => __('nav.admin.chats'), 'route' => 'admin.chats.index', 'permission' => 'chats.manage', 'icon' => 'nav-admin-chats'],
                        ['label' => __('nav.admin.chat_reports'), 'route' => 'admin.chats.reports', 'permission' => 'chats.manage', 'icon' => 'nav-admin-chat-reports'],
                    ],
                ];
            }

            if ($modules['certificates']) {
                $rawGroups[] = [
                    'title' => __('nav.sections.certificate_management'),
                    'items' => [
                        ['label' => __('nav.admin.certificates'), 'route' => 'admin.certificates.index', 'permission' => 'certificates.design', 'icon' => 'nav-admin-certificates-design'],
                    ],
                ];
            }

            if ($modules['training'] ?? false) {
                $rawGroups[] = [
                    'title' => __('nav.admin.training'),
                    'items' => [
                        ['label' => __('nav.admin.training'), 'route' => 'admin.training.index', 'permission' => 'training.manage', 'icon' => 'nav-admin-training'],
                    ],
                ];
            }

            if ($modules['id_cards'] ?? false) {
                $rawGroups[] = [
                    // Gated on id_cards.GENERATE, never id_cards.design: the
                    // 2026_07_12_000002_revoke_id_cards_design_from_tenant_roles
                    // migration revokes `design` from EVERY tenant role (design is
                    // assigned centrally by the platform superadmin), so gating the
                    // nav entry on it hid the ID-cards page from every tenant admin
                    // — the page was only reachable by typing the URL. The page and
                    // its route are gated on id_cards.generate (routes/tenant-web.php),
                    // so the nav entry must match it.
                    'title' => __('nav.admin.id_card_management'),
                    'items' => [
                        ['label' => __('nav.admin.id_cards'), 'route' => 'admin.id-cards.index', 'permission' => 'id_cards.generate', 'icon' => 'nav-admin-id-cards'],
                    ],
                ];
            }

            if ($modules['services'] ?? false) {
                $rawGroups[] = [
                    'title' => __('nav.admin.services'),
                    'items' => [
                        // Single entry → the hub landing (Categories + Custom Fields
                        // now live behind hub cards, not separate sidebar items).
                        ['label' => __('services.services'), 'route' => 'admin.services.index', 'permission' => 'services.view', 'icon' => 'nav-admin-services'],
                    ],
                ];
            }

            if ($modules['remittance'] ?? false) {
                $rawGroups[] = [
                    'title' => __('remittance.hub_title'),
                    'items' => [
                        // Single entry → the hub landing (Providers / Page Content /
                        // Custom Fields live behind hub cards, not sidebar items).
                        ['label' => __('remittance.hub_title'), 'route' => 'admin.remittance.index', 'permission' => 'remittance.view', 'icon' => 'nav-admin-remittance'],
                    ],
                ];
            }

            if ($modules['availability_networks'] ?? false) {
                $rawGroups[] = [
                    'title' => __('availability.hub_title'),
                    'items' => [
                        ['label' => __('availability.hub_title'), 'route' => 'admin.availability.index', 'permission' => 'availability.view', 'icon' => 'nav-admin-availability'],
                    ],
                ];
            }

            if ($modules['product_listings'] ?? false) {
                $rawGroups[] = [
                    'title' => __('nav.admin.product_listings'),
                    'items' => [
                        ['label' => __('nav.admin.products'), 'route' => 'admin.product-listings.index', 'permission' => 'product_listings.view', 'icon' => 'nav-admin-products'],
                        ['label' => __('nav.admin.categories'), 'route' => 'admin.product-listings.categories', 'permission' => 'product_listings.categories.manage', 'icon' => 'nav-admin-product-categories'],
                        ['label' => __('nav.admin.settings'), 'route' => 'admin.product-listings.settings', 'permission' => 'product_listings.settings.manage', 'icon' => 'nav-admin-product-settings'],
                    ],
                ];
            }

            if ($modules['professionals'] ?? false) {
                $rawGroups[] = [
                    'title' => __('professionals.professionals'),
                    'items' => [
                        ['label' => __('professionals.professionals'), 'route' => 'admin.professionals.index', 'permission' => 'professionals.view', 'icon' => 'nav-admin-professionals'],
                    ],
                ];
            }

            if ($modules['activities'] ?? false) {
                $rawGroups[] = [
                    'title' => __('activities.activities'),
                    'items' => [
                        // Single entry → the tabbed hub; the Categories taxonomy
                        // lives behind the hub's "categories" tab.
                        ['label' => __('activities.activities'), 'route' => 'admin.activities.index', 'permission' => 'activities.view', 'icon' => 'nav-admin-activities'],
                    ],
                ];
            }

            if ($modules['price_list'] ?? false) {
                $rawGroups[] = [
                    'title' => __('price_list.price_list'),
                    'items' => [
                        ['label' => __('price_list.price_list'), 'route' => 'admin.price-list.index', 'permission' => 'price_list.view', 'icon' => 'nav-admin-price-list'],
                        ['label' => __('price_list.categories'), 'route' => 'admin.price-list.categories', 'permission' => 'price_list.categories.manage', 'icon' => 'nav-admin-price-categories'],
                    ],
                ];
            }

            // Sub-Organizations (Task 11): master-only — a suborg-scoped admin
            // is never in this branch's audience since the isAdmin check above
            // doesn't distinguish master/suborg admins, so the component-level
            // isMasterAdmin() guard (not this nav gate) is what actually keeps
            // suborg admins out of the routes. Gate on suborgs.manage (not
            // suborgs.view) since that's what the route middleware actually
            // requires (routes/tenant-web.php) — an admin with only
            // suborgs.view would otherwise see a link that 403s.
            if ($modules['suborgs'] ?? false) {
                $rawGroups[] = [
                    'title' => __('suborgs.title'),
                    'items' => [
                        ['label' => __('suborgs.title'), 'route' => 'admin.sub-orgs.index', 'permission' => 'suborgs.manage', 'icon' => 'nav-admin-sub-orgs'],
                        // Task 10/12: same suborgs.manage gate as the list above --
                        // both are master-only Livewire components with their own
                        // isMasterAdmin() guard (routes/tenant-web.php).
                        ['label' => __('suborgs.sharing_title'), 'route' => 'admin.sub-orgs.sharing', 'permission' => 'suborgs.manage', 'icon' => 'nav-admin-sub-orgs-sharing'],
                        ['label' => __('suborgs.approvals_title'), 'route' => 'admin.sub-orgs.approvals', 'permission' => 'suborgs.manage', 'icon' => 'nav-admin-sub-orgs-approvals'],
                    ],
                ];
            }

            $locationNavItems = [
                ['label' => __('nav.sections.reports'), 'route' => 'admin.reports.index', 'permission' => 'reports.financial.view', 'icon' => 'nav-admin-reports-financial'],
            ];
            if (Settings::getBool('membership.require_location', false) || Settings::isModuleEnabled('gps_tracking')) {
                $locationNavItems[] = ['label' => __('nav.admin.location_analytics'), 'route' => 'admin.location.analytics', 'permission' => 'reports.financial.view', 'icon' => 'nav-admin-location-analytics'];
            }
            $rawGroups[] = [
                'title' => __('nav.sections.reports'),
                'items' => $locationNavItems,
            ];

            if ($modules['admin_todos']) {
                $rawGroups[] = [
                    'title' => __('nav.admin.todos'),
                    'items' => [
                        ['label' => __('nav.admin.todos'), 'route' => 'admin.todos.index', 'permission' => 'admin.dashboard.view', 'icon' => 'nav-admin-todos'],
                    ],
                ];
            }

            if ($modules['admin_notes']) {
                $rawGroups[] = [
                    'title' => __('nav.admin.notes'),
                    'items' => [
                        ['label' => __('nav.admin.notes'), 'route' => 'admin.notes.index', 'permission' => 'admin.dashboard.view', 'icon' => 'nav-admin-notes'],
                    ],
                ];
            }

            if ($modules['projects']) {
                $rawGroups[] = [
                    'title' => __('nav.admin.projects'),
                    'items' => [
                        ['label' => __('nav.admin.projects'), 'route' => 'admin.projects.index', 'permission' => 'admin.dashboard.view', 'icon' => 'nav-admin-projects'],
                    ],
                ];
            }

            $rawGroups[] = [
                'title' => __('nav.admin.app_store'),
                'items' => [
                    ['label' => __('nav.admin.app_store'), 'route' => 'admin.app-store', 'permission' => 'settings.manage', 'icon' => 'nav-admin-app-store'],
                ],
            ];

            $rawGroups[] = [
                'title' => __('nav.sections.system_management'),
                'items' => [
                    ['label' => __('nav.admin.users'), 'route' => 'admin.access.users.index', 'permission' => 'rbac.manage', 'icon' => 'nav-admin-users'],
                    ['label' => __('nav.admin.roles'), 'route' => 'admin.access.roles.index', 'permission' => 'rbac.manage', 'icon' => 'nav-admin-roles'],
                    ['label' => __('nav.admin.permissions'), 'route' => 'admin.access.permissions.index', 'permission' => 'rbac.manage', 'icon' => 'nav-admin-permissions'],
                    ['label' => __('nav.admin.billing'), 'route' => 'admin.billing.index', 'permission' => 'settings.manage', 'icon' => 'nav-admin-billing'],
                    ['label' => __('nav.admin.settings'), 'route' => 'admin.settings', 'permission' => 'settings.manage', 'icon' => 'nav-admin-general'],
                    ['label' => __('nav.admin.terminology'), 'route' => 'admin.terminology', 'permission' => 'settings.terminology.manage', 'icon' => 'nav-admin-general'],
                ],
            ];

            $adminNavGroups = collect($rawGroups)
                ->map(function (array $group) use ($adminGuard) {
                    $items = collect($group['items'])
                        ->filter(fn ($item) => PermissionHelper::adminCan($adminGuard->user(), $item['permission']))
                        ->values();

                    return array_merge($group, ['items' => $items]);
                })
                ->values()
                ->all();
        } else {
            $navItems = [];

            // Tabbed member dashboard (Overview / Payments / Renewal). The route
            // name 'dashboard.overview*' covers all three tab segments so the item
            // stays active across them.
            $navItems[] = ['label' => __('member_dashboard.nav.dashboard'), 'route' => 'dashboard.overview', 'icon' => 'nav-user-dashboard'];
            $navItems[] = ['label' => __('member_dashboard.nav.payments'), 'route' => 'dashboard.overview', 'routeParams' => ['tab' => 'payments'], 'icon' => 'nav-user-invoices'];
            $navItems[] = ['label' => __('nav.user.profile'), 'route' => 'dashboard.profile.index', 'icon' => 'nav-user-profile'];

            // Availability Networks (Phase 2, Tasks 5-6): only surfaced when the
            // module is enabled AND the user actually has an approved listing on
            // one of the two business-directory sources — otherwise the page
            // would always render its empty state. Mirrors the eligibility check
            // NetworksPanel itself performs per-network via BusinessSourceResolver.
            if (Settings::isModuleEnabled('availability_networks') && self::hasApprovedBusinessListing($userGuard->id())) {
                $navItems[] = ['label' => __('availability.owner_nav'), 'route' => 'user.availability.index', 'icon' => 'nav-admin-availability'];
            }
        }

        return compact(
            'userGuard',
            'adminGuard',
            'isAdminContext',
            'isAdmin',
            'adminNavStandalone',
            'adminNavGroups',
            'modules',
            'navItems',
        );
    }

    /**
     * True when the user has an approved (`status='active'`) listing on
     * EITHER business-directory source Availability Networks can be built on
     * (generic `business_listings` or the NCDA fork `ncda_business_listings`).
     * Gracefully false for a guest (`$userId === null`) or when neither
     * directory table exists yet in this tenant (BusinessSourceResolver
     * sources degrade to null rather than throwing).
     *
     * PUBLIC because it is the ONE definition of "may this member see the
     * Availability page": the dark sidebar item above and the /you Availability
     * tile (App\Support\Members\MemberShortcuts) both gate on it. Two copies of
     * this rule would drift, and a drifted copy is how the feature would go
     * missing from one surface again.
     *
     * Memoised per request (both callers can run on the same page render).
     */
    public static function hasApprovedBusinessListing(?int $userId): bool
    {
        if ($userId === null) {
            return false;
        }

        $key = spl_object_id(request()).':'.$userId;

        if (array_key_exists($key, self::$approvedListingMemo)) {
            return self::$approvedListingMemo[$key];
        }

        $resolver = app(BusinessSourceResolver::class);

        $approved = false;
        foreach (['business_listings', 'ncda_business_listings'] as $source) {
            if ($resolver->for($source)->forUser($userId)?->isApproved()) {
                $approved = true;
                break;
            }
        }

        return self::$approvedListingMemo[$key] = $approved;
    }
}
