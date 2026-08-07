<?php

declare(strict_types=1);

namespace App\Livewire\Superadmin\I18n;

use App\Models\Language;
use App\Models\Translation;
use App\Support\I18n\TranslationCatalog;
use App\Support\I18n\TranslationOverlay;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Superadmin: the MASTER terminology editor (central, scope='master').
 *
 * Browse a translation group + its keys and edit the master value per active
 * locale. The bundled file value is shown as the input placeholder, so an
 * unedited key visibly "falls back to English" (or the locale file). Saving a
 * value writes a master-scope Translation row via TranslationOverlay
 * (App\Models\Translation), clearing an empty field back to the file baseline;
 * the overlay version is bumped once per save so every cached overlay recompiles.
 *
 * Keys are paginated + searchable so very large groups stay usable.
 */
class MasterTranslations extends Component
{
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
        // Defense-in-depth: the route sits behind the `superadmin` guard, but
        // guard the component directly (mirrors TerminologyManager).
        abort_unless(auth('superadmin')->check(), 403);

        $groups = TranslationCatalog::groups();

        if ($this->group === '' || ! in_array($this->group, $groups, true)) {
            $this->group = $groups[0] ?? '';
        }

        $this->loadPage();
    }

    /** Active locales the editor exposes columns for (registry first, else config). */
    private function locales(): array
    {
        $codes = Language::activeCodes();

        return $codes !== [] ? $codes : Settings::supportedLocales();
    }

    /**
     * Every key for the current group: the union of the bundled-file keys and
     * any master rows already stored (custom keys not in files), filtered by the
     * search term.
     *
     * @return array<int, string>
     */
    private function allKeys(): array
    {
        $keys = TranslationCatalog::keysFor($this->group, $this->locales());

        $seen = array_fill_keys($keys, true);
        foreach ($this->masterRowKeys() as $key) {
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
     * The keys visible on the current page.
     *
     * @return array<int, string>
     */
    private function visibleKeys(): array
    {
        return array_slice($this->allKeys(), $this->page * self::PER_PAGE, self::PER_PAGE);
    }

    /**
     * Switch group via an explicit action (not a reactive property) so the
     * page being LEFT is auto-saved deterministically: this method runs after
     * all deferred value edits are hydrated, while $this->group still holds the
     * old group. Prevents FIX 2 cross-page data loss on group change.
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
        // group + page are unchanged here, so the current page's edits belong to
        // the same group — persist them before the visible set is refiltered.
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

    /** Preload the input state for the visible keys from existing master rows. */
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

        $rows = Translation::query()
            ->where('scope', Translation::SCOPE_MASTER)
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
     * Persist the currently-visible page and report. Delegates to the shared
     * persistence path used by save AND by every navigation action, so edits are
     * never dropped when the admin paginates or switches group (FIX 2).
     */
    public function save(): void
    {
        $written = $this->persistCurrentPage();

        session()->flash('message', "Saved. {$written} master value(s) updated for '{$this->group}'.");
    }

    /**
     * Persist the currently-visible page to master rows. A filled field upserts
     * a master row; an emptied field deletes any master row (revert to the file
     * value). One version bump after the batch busts every cached overlay.
     * Called by save() and, before navigating away, by the pagination / group /
     * search actions so no page's edits are ever lost.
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
                    Translation::query()->updateOrCreate(
                        ['scope' => Translation::SCOPE_MASTER, 'locale' => $locale, 'group' => $this->group, 'key' => $key],
                        ['value' => $value],
                    );
                    $written++;
                } else {
                    $written += Translation::query()
                        ->where('scope', Translation::SCOPE_MASTER)
                        ->where('locale', $locale)
                        ->where('group', $this->group)
                        ->where('key', $key)
                        ->delete();
                }
            }
        }

        if ($written > 0) {
            // Bump once per persisted batch so every compiled overlay recompiles.
            TranslationOverlay::bumpVersion();
        }

        return $written;
    }

    public function render(): View
    {
        $locales = $this->locales();
        $visible = $this->visibleKeys();

        // File baselines for the visible cells → shown as placeholders.
        $fileLines = [];
        foreach ($locales as $locale) {
            $fileLines[$locale] = TranslationCatalog::fileLines($locale, $this->group);
        }

        return view('livewire.superadmin.i18n.master-translations', [
            'groups' => TranslationCatalog::groups(),
            'locales' => $locales,
            'languages' => Language::query()->whereIn('code', $locales)->orderBy('sort')->get()->keyBy('code'),
            'visibleKeys' => $visible,
            'fileLines' => $fileLines,
            'totalKeys' => count($this->allKeys()),
            'perPage' => self::PER_PAGE,
        ])->layout('layouts.superadmin-dashboard', [
            'title' => 'Terminology',
        ]);
    }
}
