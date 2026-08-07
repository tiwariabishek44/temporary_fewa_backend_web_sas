<?php

declare(strict_types=1);

namespace App\Livewire\Admin\I18n;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Language;
use App\Models\TenantTranslation;
use App\Models\Translation;
use App\Support\I18n\TranslationCatalog;
use App\Support\I18n\TranslationOverlay;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Tenant admin: the terminology OVERRIDE editor (scope='tenant', tenant DB).
 *
 * Same group/key browser as the superadmin master editor, but writes tenant-scope
 * overrides (App\Models\TenantTranslation, on the tenant connection) for ANY key —
 * every string is overridable, there is no whitelist. The placeholder under each
 * cell is the resolved fallback the tenant is overriding: the master value if the
 * superadmin set one, otherwise the bundled file value. Overrides only take effect
 * for this tenant when the dynamic_i18n flag is on; the editor writes rows either
 * way. The overlay version is bumped once per save so caches recompile.
 */
class TerminologyManager extends Component
{
    use InteractsWithToasts;

    private const PER_PAGE = 50;

    #[Url(as: 'group')]
    public string $group = '';

    #[Url(as: 'q')]
    public string $search = '';

    public int $page = 0;

    /**
     * Input state, keyed by the visible-row INDEX (not the translation key):
     * [rowIndex][locale] => value. Indexing by position avoids Livewire treating
     * dots inside a translation key (e.g. `admin.dashboard`) as nested-array
     * path segments in the wire:model binding. The row index maps back to the
     * real key via visibleKeys(), which is deterministic for a given
     * group/search/page.
     *
     * @var array<int, array<string, string>>
     */
    public array $values = [];

    public function mount(): void
    {
        // Defense-in-depth: the route middleware gates this too, but guard the
        // component directly so it can never mount for an under-privileged admin.
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'settings.terminology.manage'),
            403,
        );

        $groups = TranslationCatalog::groups();

        if ($this->group === '' || ! in_array($this->group, $groups, true)) {
            $this->group = $groups[0] ?? '';
        }

        $this->loadPage();
    }

    private function locales(): array
    {
        $codes = Language::activeCodes();

        return $codes !== [] ? $codes : Settings::supportedLocales();
    }

    /**
     * @return array<int, string>
     */
    private function allKeys(): array
    {
        $keys = TranslationCatalog::keysFor($this->group, $this->locales());

        $seen = array_fill_keys($keys, true);

        // Include any master keys (central) and existing tenant-override keys not
        // present in the files, so custom keys remain visible/overridable.
        $extra = array_merge($this->masterRowKeys(), $this->tenantRowKeys());
        foreach ($extra as $key) {
            if (! isset($seen[$key])) {
                $keys[] = $key;
                $seen[$key] = true;
            }
        }

        $term = trim($this->search);
        if ($term !== '') {
            $keys = array_values(array_filter($keys, fn (string $k) => str_contains(strtolower($k), strtolower($term))));
        }

        return array_values($keys);
    }

    /**
     * @return array<int, string>
     */
    private function masterRowKeys(): array
    {
        return Translation::query()
            ->where('scope', Translation::SCOPE_MASTER)
            ->where('group', $this->group)
            ->distinct()
            ->pluck('key')
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function tenantRowKeys(): array
    {
        return TenantTranslation::query()
            ->where('group', $this->group)
            ->distinct()
            ->pluck('key')
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function visibleKeys(): array
    {
        return array_slice($this->allKeys(), $this->page * self::PER_PAGE, self::PER_PAGE);
    }

    /**
     * Switch group via an explicit action (not a reactive property) so the page
     * being LEFT is auto-saved deterministically while $this->group still holds
     * the old group. Prevents FIX 2 cross-page data loss on group change.
     */
    public function switchGroup(string $group): void
    {
        if (! in_array($group, TranslationCatalog::groups(), true)) {
            return;
        }

        $this->persistCurrentPage();

        $this->group = $group;
        $this->page = 0;
        $this->search = '';
        $this->loadPage();
    }

    public function updatedSearch(): void
    {
        $this->persistCurrentPage();
        $this->page = 0;
        $this->loadPage();
    }

    public function nextPage(): void
    {
        if (($this->page + 1) * self::PER_PAGE < count($this->allKeys())) {
            $this->persistCurrentPage();
            $this->page++;
            $this->loadPage();
        }
    }

    public function prevPage(): void
    {
        if ($this->page > 0) {
            $this->persistCurrentPage();
            $this->page--;
            $this->loadPage();
        }
    }

    /** Preload input state for visible keys from existing tenant-override rows. */
    private function loadPage(): void
    {
        $this->values = [];

        if ($this->group === '') {
            return;
        }

        $visible = $this->visibleKeys();
        if ($visible === []) {
            return;
        }

        $locales = $this->locales();

        $rows = TenantTranslation::query()
            ->where('group', $this->group)
            ->whereIn('key', $visible)
            ->whereIn('locale', $locales)
            ->get(['locale', 'key', 'value']);

        $byKey = [];
        foreach ($rows as $row) {
            $byKey[$row->key][$row->locale] = (string) $row->value;
        }

        foreach ($visible as $i => $key) {
            foreach ($locales as $locale) {
                $this->values[$i][$locale] = $byKey[$key][$locale] ?? '';
            }
        }
    }

    /**
     * Persist the visible page and report. Delegates to the shared persistence
     * path used by save AND every navigation action, so edits are never dropped
     * when the admin paginates or switches group (FIX 2).
     */
    public function save(): void
    {
        $written = $this->persistCurrentPage();

        $this->toastSuccess(__('terminology.saved', ['count' => $written, 'group' => $this->group]));
    }

    /**
     * Persist the visible page as tenant overrides. A filled field upserts a
     * tenant row (wins over master/file); an emptied field deletes any tenant
     * row (revert to the master/file fallback). One version bump busts every
     * cached overlay for this tenant. Called by save() and, before navigating
     * away, by the pagination / group / search actions.
     */
    private function persistCurrentPage(): int
    {
        if ($this->group === '') {
            return 0;
        }

        $locales = $this->locales();
        $written = 0;

        foreach ($this->visibleKeys() as $i => $key) {
            foreach ($locales as $locale) {
                // NOTE: trim() also strips intentional leading/trailing spaces
                // from a value (a rare need for translation strings). Accepted
                // for now — an all-whitespace entry is treated as "clear".
                $value = trim((string) ($this->values[$i][$locale] ?? ''));

                if ($value !== '') {
                    TenantTranslation::query()->updateOrCreate(
                        ['scope' => Translation::SCOPE_TENANT, 'locale' => $locale, 'group' => $this->group, 'key' => $key],
                        ['value' => $value],
                    );
                    $written++;
                } else {
                    // FIX 3: scope the delete to tenant rows for symmetry with the
                    // upsert — a stray master-scoped row in the tenant DB must
                    // never be collaterally removed by an empty tenant field.
                    $written += TenantTranslation::query()
                        ->where('scope', Translation::SCOPE_TENANT)
                        ->where('locale', $locale)
                        ->where('group', $this->group)
                        ->where('key', $key)
                        ->delete();
                }
            }
        }

        if ($written > 0) {
            // Bump once per persisted batch so this tenant's overlays recompile.
            TranslationOverlay::bumpVersion();
        }

        return $written;
    }

    public function render(): View
    {
        $locales = $this->locales();
        $visible = $this->visibleKeys();

        // Fallback baselines shown as placeholders: master value if present,
        // otherwise the bundled file value.
        $fileLines = [];
        $masterLines = [];
        foreach ($locales as $locale) {
            $fileLines[$locale] = TranslationCatalog::fileLines($locale, $this->group);
            $masterLines[$locale] = Translation::query()
                ->where('scope', Translation::SCOPE_MASTER)
                ->where('locale', $locale)
                ->where('group', $this->group)
                ->pluck('value', 'key')
                ->all();
        }

        return view('livewire.admin.i18n.terminology-manager', [
            'groups' => TranslationCatalog::groups(),
            'locales' => $locales,
            'languages' => Language::query()->whereIn('code', $locales)->orderBy('sort')->get()->keyBy('code'),
            'visibleKeys' => $visible,
            'fileLines' => $fileLines,
            'masterLines' => $masterLines,
            'totalKeys' => count($this->allKeys()),
            'perPage' => self::PER_PAGE,
        ])->layout('layouts.dashboard', [
            'title' => __('terminology.page.heading'),
        ]);
    }
}
