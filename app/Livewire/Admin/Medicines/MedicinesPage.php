<?php

namespace App\Livewire\Admin\Medicines;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Mechanisms\ComponentRegistry;
use Throwable;

/**
 * Medicine Catalog v2 admin shell (spec: docs/specs/2026-07-14-medicine-catalog-v2-design.md §8).
 *
 * Two rows of tabs:
 *
 *   Row 1 ($tab)     DEFINITIONS │ GENERICS │ BRANDS │ SETTINGS
 *   Row 2 ($subTab)  per-tab, see TABS below. DEFINITIONS and SETTINGS have none
 *                    (each is a single page).
 *
 * Mechanics are deliberately identical to the existing precedent:
 *   - Row 1 → `#[Url] $tab` + `switchTab()` (was already here).
 *   - Row 2 → `#[Url] $subTab` + `setSubTab()` (copied from
 *     App\Livewire\Admin\BusinessDirectory\FieldsConfig).
 *
 * Every sub-tab names the Livewire component that fills it. Wave-1 tracks A–D
 * create those components; until then `componentExists()` returns false and the
 * slot renders either a legacy fallback (classification) or a "coming soon"
 * placeholder. Nothing here hard-references a class that does not exist yet, so
 * the shell can land on main ahead of the tracks.
 *
 * NOTE: the route regex in routes/tenant-web.php whitelists every value of
 * `{tab?}` — a new row-1 tab name that is not in that regex 404s.
 */
class MedicinesPage extends Component
{
    public const TAB_DEFINITIONS = 'definitions';

    public const TAB_GENERICS = 'generics';

    public const TAB_BRANDS = 'brands';

    public const TAB_SETTINGS = 'settings';

    /**
     * The whole IA in one place. Per sub-tab:
     *   label      → lang KEY (see below), rendered through __() by the view
     *   component  → Livewire component name the track will ship (or that exists today)
     *   key        → wire key (stable; tests assert on these)
     *   permission → admin permission required to see the sub-tab
     *   track      → which Wave-1 track ships it (only used by the placeholder copy)
     *   fallback   → legacy content to render while `component` does not exist
     *
     * EVERY `label` MUST be a dotted lang key (`medicines.tabs.*`,
     * `medicines.sub_tabs.*`), never a bare word — the view renders
     * `{{ __($label) }}`, and Laravel reads a dot-less key as a lang GROUP name.
     * These labels used to be bare ('Settings', 'Brands', …); on a
     * case-INSENSITIVE filesystem (macOS) __('Settings') resolved group
     * `Settings` → lang/en/settings.php and returned that file's whole 16-element
     * array, so Blade blew up with `htmlspecialchars(): Argument #1 ($string)
     * must be of type string, array given`. Linux (prod/CI) is case-sensitive and
     * fell through to the literal string, which is why the landmine sat latent
     * and only ever fired locally. __('Services') vs lang/en/services.php has
     * already cost this repo the same session once.
     *
     * The label is NOT the tab key. The array keys here (`definitions`,
     * `generics`, `brands`, `settings`, and the sub-tab keys) are public `$tab` /
     * `$subTab` values, are whitelisted by the `{tab?}` regex in
     * routes/tenant-web.php, are clamped by normaliseState(), and are aliased by
     * LEGACY_TABS. Relabelling is free; renaming a key is not.
     */
    public const TABS = [
        // FIRST, and therefore the default landing tab (see $tab below). The
        // glossary is what teaches the rest of the module's vocabulary, and the
        // module is new enough that no admin muscle memory breaks by leading
        // with it. No sub-tabs — same single-page shape as SETTINGS.
        self::TAB_DEFINITIONS => [
            'label' => 'medicines.tabs.definitions',
            'permission' => 'medicines.manage',
            'sub_tabs' => [],
        ],
        self::TAB_GENERICS => [
            'label' => 'medicines.tabs.generics',
            'sub_tabs' => [
                'about' => [
                    'label' => 'medicines.sub_tabs.generics_about',
                    'component' => 'admin.medicines.about-generics',
                    'key' => 'med-generics-about',
                    'permission' => 'medicines.manage',
                    'track' => 'B',
                    'fallback' => 'overview',
                ],
                'generics' => [
                    'label' => 'medicines.sub_tabs.generics_generics',
                    'component' => 'admin.medicines.generic-table',
                    'key' => 'med-generics-list',
                    'permission' => 'medicines.manage',
                ],
                'classification' => [
                    'label' => 'medicines.sub_tabs.generics_classification',
                    'component' => 'admin.medicines.classification-panel',
                    'key' => 'med-generics-classification',
                    'permission' => 'medicines.manage',
                    'track' => 'A',
                    'fallback' => 'classification',
                ],
                'indications' => [
                    'label' => 'medicines.sub_tabs.generics_indications',
                    'component' => 'admin.medicines.indication-table',
                    'key' => 'med-generics-indications',
                    'permission' => 'medicines.manage',
                ],
                'pregnancy' => [
                    'label' => 'medicines.sub_tabs.generics_pregnancy',
                    'component' => 'admin.medicines.pregnancy-table',
                    'key' => 'med-generics-pregnancy',
                    'permission' => 'medicines.manage',
                    'track' => 'A',
                ],
            ],
        ],
        self::TAB_BRANDS => [
            'label' => 'medicines.tabs.brands',
            'sub_tabs' => [
                'about' => [
                    'label' => 'medicines.sub_tabs.brands_about',
                    'component' => 'admin.medicines.about-brands',
                    'key' => 'med-brands-about',
                    'permission' => 'medicines.manage',
                    'track' => 'B',
                ],
                'brands' => [
                    'label' => 'medicines.sub_tabs.brands_brands',
                    'component' => 'admin.medicines.medicine-table',
                    'key' => 'med-brands-list',
                    'permission' => 'medicines.manage',
                ],
                'companies' => [
                    'label' => 'medicines.sub_tabs.brands_companies',
                    'component' => 'admin.medicines.company-table',
                    'key' => 'med-brands-companies',
                    'permission' => 'medicines.manage',
                ],
                'units' => [
                    'label' => 'medicines.sub_tabs.brands_units',
                    'component' => 'admin.medicines.units-tiers-panel',
                    'key' => 'med-brands-units',
                    'permission' => 'medicines.manage',
                    'track' => 'C',
                    // UnitTable + UnitForm + the units.create/units.edit routes
                    // ALL shipped in Wave 1 — only the combined units+tiers panel
                    // did not. Without this fallback the whole unit vocabulary was
                    // unreachable from the admin UI (owner report T8: "unable to
                    // add units ... no add option"), because this slot is the only
                    // surface that links to it. Same shape as `classification`
                    // below: shipped tables fill a slot whose track has not landed.
                    'fallback' => 'units',
                ],
                'submissions' => [
                    'label' => 'medicines.sub_tabs.brands_submissions',
                    'component' => 'admin.medicines.submissions-queue',
                    'key' => 'med-brands-submissions',
                    'permission' => 'medicines.moderate',
                    'track' => 'D',
                ],
                'claims' => [
                    'label' => 'medicines.sub_tabs.brands_claims',
                    'component' => 'admin.medicines.claims-table',
                    'key' => 'med-brands-claims',
                    'permission' => 'medicines.moderate',
                    'track' => 'D',
                ],
            ],
        ],
        self::TAB_SETTINGS => [
            'label' => 'medicines.tabs.settings',
            'permission' => 'medicines.settings',
            'sub_tabs' => [],
        ],
    ];

    /**
     * Pre-v2 tab names, kept alive so bookmarks and the in-app redirect from
     * MedicineForm (`['tab' => 'medicines']`) keep landing somewhere sane.
     * `generics` is deliberately absent — it is a row-1 tab name in v2.
     * `definitions` was never a legacy name, so it is absent too.
     *
     * `import` IS ALSO GONE, along with the CSV import feature itself. The alias
     * pointed at a Generics → Import sub-tab that no longer exists; leaving it
     * would have kept advertising an HTTP surface for a deleted feature (the
     * clamp would have silently landed the caller on some other tab instead).
     * The route's `{tab?}` regex drops `import` to match, so
     * /admin/medicines/import now 404s rather than pretending.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const LEGACY_TABS = [
        'overview' => [self::TAB_GENERICS, 'about'],
        'medicines' => [self::TAB_BRANDS, 'brands'],
        'companies' => [self::TAB_BRANDS, 'companies'],
        'classification' => [self::TAB_GENERICS, 'classification'],
        'indications' => [self::TAB_GENERICS, 'indications'],
        'lookups' => [self::TAB_BRANDS, 'units'],
    ];

    /**
     * DEFAULT = DEFINITIONS, but only for an admin who may actually see it.
     *
     * This property is the default LANDING tab, not the effective one. An admin
     * holding only `medicines.settings` may not see Definitions, and must land on
     * Settings rather than bounce off a tab they cannot open. normaliseState()
     * already delivers exactly that: it clamps an unpermitted `$tab` to
     * `allowedTabs()[0]`, and allowedTabs() walks TABS in declaration order — so
     * "first permitted tab" falls out of the clamp, and the default below only
     * decides where a fully-permitted admin lands. Reordering TABS reorders the
     * fallback with it; that coupling is deliberate.
     */
    #[Url(except: self::TAB_DEFINITIONS)]
    public string $tab = self::TAB_DEFINITIONS;

    #[Url(except: '')]
    public string $subTab = '';

    public function mount(?string $tab = null): void
    {
        $allowed = $this->allowedTabs();

        abort_if($allowed === [], 403);

        if ($tab !== null && $tab !== '' && isset(self::LEGACY_TABS[$tab])) {
            [$tab, $legacySubTab] = self::LEGACY_TABS[$tab];

            // Only honour the legacy sub-tab when the URL did not carry an
            // explicit `subTab` of its own.
            if ($this->subTab === '') {
                $this->subTab = $legacySubTab;
            }
        }

        if ($tab !== null && in_array($tab, $allowed, true)) {
            $this->tab = $tab;
        }

        $this->normaliseState();
    }

    public function switchTab(string $tab): void
    {
        if (! in_array($tab, $this->allowedTabs(), true)) {
            return;
        }

        $this->tab = $tab;
        $this->subTab = '';
        $this->normaliseSubTab();
    }

    public function setSubTab(string $subTab): void
    {
        if (in_array($subTab, $this->allowedSubTabs($this->tab), true)) {
            $this->subTab = $subTab;
        }
    }

    /**
     * `$tab` and `$subTab` are PUBLIC Livewire properties, so the browser can
     * write them directly (`$wire.set('subTab', 'generics')` → /livewire/update)
     * without ever going through switchTab()/setSubTab(). These hooks — and the
     * clamp at the top of render() — are what make that harmless.
     *
     * Defense in depth, not the sole guard: each child component now enforces
     * its own permission in mount() — the Table components (GenericTable,
     * MedicineTable, CompanyTable, SystemicTable, TherapeuticTable,
     * IndicationTable, UnitTable) and the create/edit Form components abort 403
     * without `medicines.manage`. This route's middleware now admits any
     * `medicines.*` so that moderate/settings admins can reach their own tabs,
     * which is why the children can no longer lean on it. The clamp still
     * matters: it stops the shell from ever rendering — and thereby handing a
     * live Livewire handle on — a child a settings-only admin has no business
     * mounting (e.g. `tab=brands, subTab=brands` → MedicineTable). The child's
     * own abort is the backstop; the clamp keeps that path from being exercised
     * in the first place.
     */
    public function updatedTab(): void
    {
        $this->normaliseState();
    }

    public function updatedSubTab(): void
    {
        $this->normaliseState();
    }

    /**
     * Row-1 tabs this admin may see: a tab is visible when at least one of its
     * sub-tabs is permitted (SETTINGS, which has none, carries its own key).
     *
     * @return list<string>
     */
    public function allowedTabs(): array
    {
        $tabs = [];

        foreach (self::TABS as $tab => $config) {
            if ($config['sub_tabs'] === []) {
                if ($this->can($config['permission'] ?? null)) {
                    $tabs[] = $tab;
                }

                continue;
            }

            if ($this->allowedSubTabs($tab) !== []) {
                $tabs[] = $tab;
            }
        }

        return $tabs;
    }

    /**
     * @return list<string>
     */
    public function allowedSubTabs(string $tab): array
    {
        $subTabs = self::TABS[$tab]['sub_tabs'] ?? [];

        $allowed = [];

        foreach ($subTabs as $key => $config) {
            if ($this->can($config['permission'] ?? null)) {
                $allowed[] = $key;
            }
        }

        return $allowed;
    }

    /**
     * Does the Livewire component backing a slot exist yet? Wave-1 tracks add
     * these one by one; until then the slot renders a fallback/placeholder
     * instead of blowing up with a ComponentNotFoundException.
     */
    public function componentExists(string $name): bool
    {
        try {
            $class = app(ComponentRegistry::class)->getClass($name);
        } catch (Throwable) {
            return false;
        }

        return is_string($class) && class_exists($class) && is_subclass_of($class, Component::class);
    }

    public function render(): View
    {
        // Authoritative clamp. render() is the ONLY place a component name is
        // turned into a rendered child, so it must never trust $tab/$subTab —
        // they are client-writable, and a mid-session permission revocation can
        // also strand this component on a tab the admin no longer holds.
        $this->normaliseState();

        $tabs = $this->allowedTabs();
        $subTabs = $this->allowedSubTabs($this->tab);

        $panel = self::TABS[$this->tab]['sub_tabs'][$this->subTab] ?? null;

        if ($panel !== null) {
            $panel['exists'] = $this->componentExists($panel['component']);
        }

        return view('livewire.admin.medicines.medicines-page', [
            'tabs' => $tabs,
            'subTabs' => $subTabs,
            'panel' => $panel,
            // DEFINITIONS and SETTINGS carry no sub-tabs, so `$panel` is null for
            // both and the view dispatches on the tab itself. Without these two
            // flags each would fall through to the "coming soon" placeholder.
            'definitionsExists' => $this->componentExists('admin.medicines.definition-table'),
            'settingsExists' => $this->componentExists('admin.medicines.settings-panel'),
        ])->layout('layouts.dashboard', [
            'title' => __('medicines.title'),
        ]);
    }

    /**
     * Clamp BOTH rows back to something this admin may actually see. 403s when
     * they may see nothing at all (permissions revoked mid-session).
     */
    private function normaliseState(): void
    {
        $allowed = $this->allowedTabs();

        abort_if($allowed === [], 403);

        if (! in_array($this->tab, $allowed, true)) {
            $this->tab = $allowed[0];
        }

        $this->normaliseSubTab();
    }

    /**
     * Does this sub-tab put real CONTENT in the panel, or only the "coming soon"
     * placeholder? True when the owning track has shipped its component, or when
     * the slot carries a legacy `fallback` the shell renders instead.
     *
     * Read by normaliseSubTab() when it has to INVENT a default. Not a
     * permission check — allowedSubTabs() is still the gate.
     *
     * PRIVATE on purpose: a public method on a Livewire component is callable
     * from the browser via /livewire/update, and nothing (view or test) needs
     * this one from outside. Harmless today — it only reads the TABS const —
     * but there is no reason to expose it.
     */
    private function subTabHasContent(string $tab, string $subTab): bool
    {
        $config = self::TABS[$tab]['sub_tabs'][$subTab] ?? null;

        if ($config === null) {
            return false;
        }

        if (isset($config['fallback'])) {
            return true;
        }

        return $this->componentExists($config['component'] ?? '');
    }

    /**
     * Clamp `$subTab` to something the admin may actually see on `$tab`.
     * SETTINGS has no sub-tabs, so it clamps to ''.
     *
     * WHEN IT HAS TO PICK A DEFAULT it skips slots that would render nothing but
     * the "coming soon" box. Wave-1 declared every sub-tab up front so the
     * tracks could land one at a time, and `about` is FIRST in both GENERICS and
     * BRANDS — so `$allowed[0]` used to land BRANDS on `admin.medicines.about-brands`,
     * a Track-B component that has never shipped. The effect for the tenant admin
     * was that opening Brands showed a dashed placeholder (leaking the internal
     * component name) instead of the brand list, and the list looked missing —
     * the owner reported it as "unable to see the medicine list".
     *
     * Deliberately asymmetric: this only governs the DEFAULT. A sub-tab the admin
     * explicitly clicked is still honoured even when it is a placeholder, because
     * the button is visible and refusing the click would be the more confusing
     * bug. Deleting the not-yet-shipped TABS entries would fix the landing too,
     * but Tracks B/C are meant to fill them in place, so the shell skips them
     * instead and self-heals the moment a component appears under the expected
     * name.
     */
    private function normaliseSubTab(): void
    {
        $allowed = $this->allowedSubTabs($this->tab);

        if ($allowed === []) {
            $this->subTab = '';

            return;
        }

        if (in_array($this->subTab, $allowed, true)) {
            return;
        }

        foreach ($allowed as $candidate) {
            if ($this->subTabHasContent($this->tab, $candidate)) {
                $this->subTab = $candidate;

                return;
            }
        }

        // Every permitted slot on this tab is still vapour — land on the first
        // one anyway so the tab is at least self-describing.
        $this->subTab = $allowed[0];
    }

    private function can(?string $permission): bool
    {
        if ($permission === null) {
            return false;
        }

        return PermissionHelper::adminCan(auth('admin')->user(), $permission);
    }
}
