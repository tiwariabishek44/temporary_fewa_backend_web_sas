<?php

namespace App\Livewire\Superadmin\Sdui;

use App\Models\SduiLayout;
use App\Models\SduiLayoutNav;
use App\Models\SduiLayoutSection;
use App\Models\Sector;
use App\Models\Tenant;
use App\Support\Sdui\SduiManifest;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Component;

class LayoutBuilder extends Component
{
    // ── List state ─────────────────────────────────────────────────────────
    /** @var string|null The key of the layout currently being edited, or null (list mode) */
    public ?string $selectedKey = null;

    // ── Edit state ──────────────────────────────────────────────────────────
    /** Ordered list of tab ids for the bottom-nav */
    public array $nav = [];

    /**
     * Ordered list of home widget sections.
     * Each entry: ['widget' => string, 'config' => string (JSON)]
     *
     * @var array<int, array{widget: string, config: string}>
     */
    public array $sections = [];

    /** Which nav slot is selected in the inspector panel (drives Panel B) */
    public ?string $selectedSurfaceSlot = null;

    // ── Create state ────────────────────────────────────────────────────────
    /** Whether the "New layout" form is open in list mode. */
    public bool $creating = false;

    /** Name typed into the "New layout" form; the key is derived from it. */
    public string $newName = '';

    /**
     * The nav a brand-new layout starts with.
     *
     * It must satisfy the floor immediately (home + you present, 3-5 tabs, no
     * duplicates), or the admin's first `save()` would fail on a layout they had
     * not yet touched.
     */
    private const STARTER_NAV = ['home', 'membership', 'you'];

    // ── Create / clone / publish / delete ───────────────────────────────────

    public function startCreate(): void
    {
        $this->creating = true;
        $this->newName = '';
        $this->resetValidation();
    }

    public function cancelCreate(): void
    {
        $this->creating = false;
        $this->newName = '';
        $this->resetValidation();
    }

    /**
     * Creates a layout and opens it.
     *
     * Until now the builder was edit-only: `save()` did
     * `SduiLayout::where('key', …)->firstOrFail()`, so a layout had to already
     * exist in the database. Creating one meant a developer writing a seeder —
     * which is why only `federation` ever existed, and why a fresh install showed
     * an un-actionable empty table.
     */
    public function createLayout(): void
    {
        $name = trim($this->newName);

        if ($name === '') {
            $this->addError('newName', 'Give the layout a name.');

            return;
        }

        $key = Str::slug($name, '_');

        if ($key === '') {
            $this->addError('newName', 'That name has no letters or digits to build a key from.');

            return;
        }

        if (SduiLayout::where('key', $key)->exists()) {
            $this->addError('newName', "A layout with the key \"{$key}\" already exists.");

            return;
        }

        DB::connection('central')->transaction(function () use ($key, $name): void {
            $layout = SduiLayout::create([
                'key' => $key,
                'name' => $name,
                'description' => null,
                // Draft, so it cannot be assigned to a tenant until an admin has
                // looked at it and published it.
                'status' => 'draft',
                'version' => 1,
            ]);

            foreach (self::STARTER_NAV as $position => $tabId) {
                SduiLayoutNav::create([
                    'layout_id' => $layout->id,
                    'position' => $position,
                    'tab_id' => $tabId,
                    'label' => ucfirst($tabId),
                ]);
            }
        });

        $this->creating = false;
        $this->newName = '';
        $this->select($key);

        session()->flash('status', "Layout \"{$name}\" created as a draft.");
    }

    /** Duplicates a layout, nav and sections, as a new draft. */
    public function cloneLayout(string $sourceKey): void
    {
        $source = SduiLayout::with(['navItems', 'sections'])->where('key', $sourceKey)->first();

        if (! $source) {
            return;
        }

        $key = $this->uniqueKey($source->key . '_copy');

        DB::connection('central')->transaction(function () use ($source, $key): void {
            $copy = SduiLayout::create([
                'key' => $key,
                'name' => $source->name . ' (copy)',
                'description' => $source->description,
                'status' => 'draft',
                'version' => 1,
            ]);

            foreach ($source->navItems as $nav) {
                SduiLayoutNav::create([
                    'layout_id' => $copy->id,
                    'position' => $nav->position,
                    'tab_id' => $nav->tab_id,
                    'label' => $nav->label,
                ]);
            }

            foreach ($source->sections as $section) {
                SduiLayoutSection::create([
                    'layout_id' => $copy->id,
                    'surface' => $section->surface,
                    'position' => $section->position,
                    'widget_tag' => $section->widget_tag,
                    'config' => $section->config,
                ]);
            }
        });

        $this->select($key);
    }

    /** Only a published layout can be assigned to a tenant. */
    public function togglePublished(string $key): void
    {
        $layout = SduiLayout::where('key', $key)->first();

        if (! $layout) {
            return;
        }

        $layout->update([
            'status' => $layout->status === 'published' ? 'draft' : 'published',
        ]);
    }

    /**
     * Deletes a layout, unless a tenant still resolves to it.
     *
     * The backend is the only component that knows which layouts are in use. Drop
     * one that a tenant points at and that tenant's app dies with
     * `404 sdui_layout_not_found` — the same class of failure as the unseeded
     * `generic` key.
     */
    public function deleteLayout(string $key): void
    {
        $layout = SduiLayout::where('key', $key)->first();

        if (! $layout) {
            return;
        }

        $usedBy = $this->tenantsUsing($key);

        if ($usedBy > 0) {
            $this->addError('delete', "\"{$key}\" is assigned to {$usedBy} tenant(s). Reassign them first.");
            session()->flash('error', "\"{$key}\" is still in use by {$usedBy} tenant(s).");

            return;
        }

        DB::connection('central')->transaction(function () use ($layout): void {
            $layout->navItems()->delete();
            $layout->sections()->delete();
            $layout->delete();
        });

        $this->backToList();
        session()->flash('status', "Layout \"{$key}\" deleted.");
    }

    /** How many tenants resolve to this layout, explicitly or via their sector. */
    public function tenantsUsing(string $key): int
    {
        $explicit = Tenant::query()
            ->get()
            ->filter(fn (Tenant $t): bool => data_get($t->platform_settings, 'sdui.layout_key') === $key)
            ->count();

        $bySector = Sector::where('default_layout_key', $key)
            ->withCount('tenants')
            ->get()
            ->sum('tenants_count');

        return $explicit + $bySector;
    }

    private function uniqueKey(string $base): string
    {
        $key = $base;
        $n = 2;

        while (SduiLayout::where('key', $key)->exists()) {
            $key = "{$base}_{$n}";
            $n++;
        }

        return $key;
    }

    // ── Navigation helpers ──────────────────────────────────────────────────

    public function select(string $key): void
    {
        $layout = SduiLayout::where('key', $key)->first();
        if (! $layout) {
            return;
        }

        $this->selectedKey = $key;

        $this->nav = $layout->navItems()->orderBy('position')->pluck('tab_id')->all();

        // Config is structured state, bound field-by-field to a schema-driven form.
        // It used to be a JSON string in a <textarea>, which meant an admin
        // hand-typed nested objects with icon ids and action shapes.
        $this->sections = $layout->sections()->orderBy('position')->get()->map(function (SduiLayoutSection $s): array {
            return [
                'widget' => $s->widget_tag,
                'config' => is_array($s->config) ? $s->config : [],
            ];
        })->all();

        $this->selectedSurfaceSlot = in_array('home', $this->nav, true) ? 'home' : ($this->nav[0] ?? null);

        $this->resetValidation();
    }

    public function backToList(): void
    {
        $this->selectedKey = null;
        $this->nav = [];
        $this->sections = [];
        $this->selectedSurfaceSlot = null;
        $this->resetValidation();
    }

    public function selectSlot(string $tabId): void
    {
        $this->selectedSurfaceSlot = $tabId;
    }

    // ── Nav actions ─────────────────────────────────────────────────────────

    public function addNav(string $tag): void
    {
        if (in_array($tag, $this->nav, true)) {
            return;
        }
        $this->nav[] = $tag;
    }

    public function removeNav(int $index): void
    {
        $removed = $this->nav[$index] ?? null;
        array_splice($this->nav, $index, 1);
        $this->nav = array_values($this->nav);

        if ($this->selectedSurfaceSlot === $removed) {
            $this->selectedSurfaceSlot = $this->nav[0] ?? null;
        }
    }

    public function moveNav(int $index, int $direction): void
    {
        $target = $index + $direction;
        if ($target < 0 || $target >= count($this->nav)) {
            return;
        }
        [$this->nav[$index], $this->nav[$target]] = [$this->nav[$target], $this->nav[$index]];
    }

    // ── Widget / section actions ─────────────────────────────────────────────

    public function addWidget(string $tag): void
    {
        // Seed only the fields an admin may author, at their declared defaults.
        $this->sections[] = ['widget' => $tag, 'config' => $this->manifest()->blankConfig($tag)];
    }

    // ── Repeater actions (list<object> fields: shortcuts.tiles, marquee.items) ──

    /** Appends a blank row to a list field, shaped by the field's item schema. */
    public function addListItem(int $sectionIndex, string $field): void
    {
        $tag = $this->sections[$sectionIndex]['widget'] ?? null;
        if ($tag === null) {
            return;
        }

        $spec = collect($this->manifest()->adminSchema($tag))->firstWhere('name', $field);
        if ($spec === null || ($spec['type'] ?? '') !== 'list') {
            return;
        }

        $row = [];
        foreach ($spec['item']['fields'] ?? [] as $sub) {
            $row[$sub['name']] = $sub['default'] ?? null;
        }

        $this->sections[$sectionIndex]['config'][$field][] = $row;
    }

    public function removeListItem(int $sectionIndex, string $field, int $rowIndex): void
    {
        $rows = $this->sections[$sectionIndex]['config'][$field] ?? [];
        array_splice($rows, $rowIndex, 1);
        $this->sections[$sectionIndex]['config'][$field] = array_values($rows);
    }

    public function moveListItem(int $sectionIndex, string $field, int $rowIndex, int $direction): void
    {
        $rows = $this->sections[$sectionIndex]['config'][$field] ?? [];
        $target = $rowIndex + $direction;

        if ($target < 0 || $target >= count($rows)) {
            return;
        }

        [$rows[$rowIndex], $rows[$target]] = [$rows[$target], $rows[$rowIndex]];
        $this->sections[$sectionIndex]['config'][$field] = array_values($rows);
    }

    private function manifest(): SduiManifest
    {
        return new SduiManifest;
    }

    /**
     * Drops nulls and empty strings before persisting.
     *
     * An untouched optional input posts back as `''`, and the app's widgets
     * null-coalesce absent keys anyway. Storing `"subtitle": ""` would put an
     * empty string on the wire where the widget expected nothing.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function pruneEmpty(array $config): array
    {
        $out = [];

        foreach ($config as $key => $value) {
            if (is_array($value)) {
                $rows = array_values(array_filter(
                    array_map(fn ($row): mixed => is_array($row) ? $this->pruneEmpty($row) : $row, $value),
                    fn ($row): bool => $row !== [] && $row !== null && $row !== '',
                ));

                if ($rows !== []) {
                    $out[$key] = $rows;
                }

                continue;
            }

            if ($value !== null && $value !== '') {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    public function removeWidget(int $index): void
    {
        array_splice($this->sections, $index, 1);
        $this->sections = array_values($this->sections);
    }

    public function moveWidget(int $index, int $direction): void
    {
        $target = $index + $direction;
        if ($target < 0 || $target >= count($this->sections)) {
            return;
        }
        [$this->sections[$index], $this->sections[$target]] = [$this->sections[$target], $this->sections[$index]];
    }

    // ── Save ────────────────────────────────────────────────────────────────

    public function save(): void
    {
        $this->resetValidation();

        $manifest = new SduiManifest();
        $validNavTags = collect($manifest->navTags())->pluck('tag')->all();
        $validWidgetTags = collect($manifest->homeWidgets())->pluck('tag')->all();

        $errors = [];

        // Nav rules
        if (! in_array('home', $this->nav, true)) {
            $errors[] = 'The "home" tab is required.';
        }
        if (! in_array('you', $this->nav, true)) {
            $errors[] = 'The "you" tab is required.';
        }
        $navCount = count($this->nav);
        if ($navCount < 3) {
            $errors[] = "Bottom nav must have at least 3 tabs (currently {$navCount}).";
        }
        if ($navCount > 5) {
            $errors[] = "Bottom nav must have at most 5 tabs (currently {$navCount}).";
        }
        if (count($this->nav) !== count(array_unique($this->nav))) {
            $errors[] = 'Duplicate tab ids found in nav.';
        }
        foreach ($this->nav as $tabId) {
            if (! in_array($tabId, $validNavTags, true)) {
                $errors[] = "Unknown nav tab: \"{$tabId}\".";
            }
        }

        // Section rules
        foreach ($this->sections as $i => $section) {
            $tag = $section['widget'] ?? '';
            if (! in_array($tag, $validWidgetTags, true)) {
                $errors[] = 'Section #'.($i + 1).": unknown widget tag \"{$tag}\".";

                continue;
            }

            // Only the fields an admin authors are demanded. `content_rail.items`
            // and `membership_card.member_name` are `required` in the payload but
            // filled by the composer and the viewer — never typed here.
            foreach ($manifest->requiredAdminFields($tag) as $name) {
                $value = $section['config'][$name] ?? null;

                if ($value === null || $value === '' || $value === []) {
                    $errors[] = 'Section #'.($i + 1)." ({$tag}): \"{$name}\" is required.";
                }
            }
        }

        if (! empty($errors)) {
            foreach ($errors as $error) {
                $this->addError('save', $error);
            }

            session()->flash('error', implode(' ', $errors));

            return;
        }

        // Persist
        DB::connection('central')->transaction(function () use ($manifest): void {
            $layout = SduiLayout::where('key', $this->selectedKey)->firstOrFail();

            $layout->navItems()->delete();
            $layout->sections()->delete();

            foreach ($this->nav as $position => $tabId) {
                $navTag = $manifest->navTag($tabId);
                SduiLayoutNav::create([
                    'layout_id' => $layout->id,
                    'position'  => $position,
                    'tab_id'    => $tabId,
                    'label'     => $navTag['label'] ?? ucfirst($tabId),
                ]);
            }

            foreach ($this->sections as $position => $section) {
                $config = $this->pruneEmpty($section['config'] ?? []);
                SduiLayoutSection::create([
                    'layout_id'  => $layout->id,
                    'surface'    => 'home',
                    'position'   => $position,
                    'widget_tag' => $section['widget'],
                    'config'     => $config,
                ]);
            }

            $layout->increment('version');
        });

        // Reload state from DB
        $this->select($this->selectedKey);

        session()->flash('message', 'Layout saved successfully.');
    }

    // ── Render ──────────────────────────────────────────────────────────────

    public function render(): View
    {
        $manifest = new SduiManifest();

        $layouts = SduiLayout::withCount(['navItems', 'sections'])->get();

        $navTagsAll = collect($manifest->navTags());
        $navTagsMap = $navTagsAll->keyBy('tag')->all();

        $homeWidgets = $manifest->homeWidgets();

        // Available nav tags: those not already in the current $nav
        $availableNavTags = $navTagsAll->filter(
            fn (array $t): bool => ! in_array($t['tag'], $this->nav, true)
        )->values()->all();

        // Resolve the selected slot's surface_type for Panel B
        $selectedSlotMeta = $this->selectedSurfaceSlot
            ? ($navTagsMap[$this->selectedSurfaceSlot] ?? null)
            : null;

        // Map widget tags → label for display in Panel C
        $widgetMeta = collect($homeWidgets)->keyBy('tag')->all();

        // The schema-driven config form. Only fields an admin may author: the
        // composer fills content_rail.items, and membership_card's identity comes
        // from the authenticated member. Both are `required` and neither is typed.
        $adminSchemas = [];
        foreach ($this->sections as $i => $section) {
            $adminSchemas[$i] = $this->manifest()->adminSchema($section['widget'] ?? '');
        }

        return view('livewire.superadmin.sdui.layout-builder', [
            'adminSchemas'     => $adminSchemas,
            'iconIds'          => array_column($manifest->iconIds(), 'id'),
            'actionTypes'      => $manifest->actionTypes(),
            'layouts'          => $layouts,
            'navTagsMap'       => $navTagsMap,
            'availableNavTags' => $availableNavTags,
            'homeWidgets'      => $homeWidgets,
            'selectedSlotMeta' => $selectedSlotMeta,
            'widgetMeta'       => $widgetMeta,
        ])->layout('layouts.superadmin-dashboard', [
            'title' => 'SDUI Layout Builder',
        ]);
    }
}
