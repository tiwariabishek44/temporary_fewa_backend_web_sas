<?php

namespace App\Livewire\Admin\NcdaBusinessDirectory;

use App\Models\NcdaBusinessListingFieldDefinition;
use App\Services\NcdaBusinessDirectory\SeedDefaultFieldDefinitions;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class FieldsConfig extends Component
{
    public ?int $editingId = null;

    /** @var array<string, mixed> */
    public array $form = [
        'key' => '',
        'label_en' => '',
        'label_ne' => '',
        'label_ko' => '',
        'type' => NcdaBusinessListingFieldDefinition::TYPE_TEXT,
        'is_required' => false,
        'is_public' => true,
        'options_json' => [],
        'sort_order' => 0,
    ];

    // Layer B/C (dynamic i18n): whether the KO label input is rendered +
    // validated. KO persists into the canonical `label` JSON column and surfaces
    // via the `label_ko` generated column. KO is always optional.
    public bool $koActive = false;

    public bool $showForm = false;

    /**
     * Active sub-tab inside the Directory Fields panel:
     *  - 'list' → table of existing fields
     *  - 'form' → create / edit one field
     */
    public string $subTab = 'list';

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'ncda_business_directory.fields.manage')) {
            abort(403);
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        $isSelect = ($this->form['type'] ?? null) === NcdaBusinessListingFieldDefinition::TYPE_SELECT;

        $rules = [
            'form.key' => ['required', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_]*$/'],
            'form.label_en' => ['required', 'string', 'max:160'],
            'form.label_ne' => ['required', 'string', 'max:160'],
            'form.type' => ['required', 'in:'.implode(',', NcdaBusinessListingFieldDefinition::ALL_TYPES)],
            'form.is_required' => ['boolean'],
            'form.is_public' => ['boolean'],
            'form.sort_order' => ['integer', 'min:0'],
            'form.options_json' => $isSelect ? ['required', 'array', 'min:1'] : ['nullable', 'array'],
            'form.options_json.*.value' => $isSelect ? ['required', 'string', 'max:120'] : ['nullable', 'string'],
            'form.options_json.*.label_en' => $isSelect ? ['required', 'string', 'max:160'] : ['nullable', 'string'],
            'form.options_json.*.label_ne' => $isSelect ? ['required', 'string', 'max:160'] : ['nullable', 'string'],
        ];

        if ($this->koActive) {
            $rules['form.label_ko'] = ['nullable', 'string', 'max:160'];
        }

        return $rules;
    }

    public function setSubTab(string $tab): void
    {
        if ($tab === 'list') {
            $this->subTab = 'list';
            $this->showForm = false;
        } elseif ($tab === 'form') {
            // Switching to the form tab without an explicit edit() starts a new field.
            if (! $this->showForm) {
                $this->startNew();
            }
            $this->subTab = 'form';
        }
    }

    public function startNew(): void
    {
        $this->editingId = null;
        $this->resetForm();
        // New fields append to the end of the list. Ordering is then managed
        // via the up/down arrows + drag-and-drop on the list tab, not a manual
        // numeric input.
        $this->form['sort_order'] = ((int) NcdaBusinessListingFieldDefinition::query()->max('sort_order')) + 10;
        $this->showForm = true;
        $this->subTab = 'form';
    }

    public function edit(int $id): void
    {
        $def = NcdaBusinessListingFieldDefinition::findOrFail($id);

        $this->editingId = $id;
        $this->form = [
            'key' => $def->key,
            'label_en' => $def->label_en,
            'label_ne' => $def->label_ne,
            'label_ko' => $def->translations('label')['ko'] ?? '',
            'type' => $def->type,
            'is_required' => $def->is_required,
            'is_public' => $def->is_public,
            'options_json' => $def->options_json ?? [],
            'sort_order' => $def->sort_order,
        ];
        $this->showForm = true;
        $this->subTab = 'form';
    }

    public function cancel(): void
    {
        $this->editingId = null;
        $this->resetForm();
        $this->showForm = false;
        $this->subTab = 'list';
    }

    /**
     * Append a blank option to the options list (select-type fields only).
     * Each entry is `{value, label_en, label_ne}` to match how
     * `NcdaBusinessListingFieldDefinition::options_json` is consumed elsewhere
     * (the fork's default-field seeder and the form renderer both rely on
     * this shape — see SeedDefaultFieldDefinitions).
     */
    public function addOption(): void
    {
        $this->form['options_json'][] = ['value' => '', 'label_en' => '', 'label_ne' => ''];
    }

    public function removeOption(int $index): void
    {
        unset($this->form['options_json'][$index]);
        // Re-key so Livewire's array re-render doesn't leave gaps.
        $this->form['options_json'] = array_values($this->form['options_json']);
    }

    public function save(): void
    {
        // Re-check on the action: mount() ran once when the component was
        // created, but Livewire state persists server-side across requests, so
        // an admin whose permission is revoked mid-session must not be able to
        // mutate the DB here. Mirrors reorder()/swapOrder()/resetToDefaults().
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'ncda_business_directory.fields.manage')) {
            abort(403);
        }

        $this->validate();

        // Drop the options list entirely for non-select types so the JSON
        // column stays null rather than carrying stale entries.
        $isSelect = $this->form['type'] === NcdaBusinessListingFieldDefinition::TYPE_SELECT;
        if (! $isSelect) {
            $this->form['options_json'] = [];
        } else {
            // Strip rows whose value is blank — empty rows are user noise.
            $this->form['options_json'] = array_values(array_filter(
                $this->form['options_json'],
                fn ($opt) => trim((string) ($opt['value'] ?? '')) !== '',
            ));
        }

        $admin = auth('admin')->user();

        $def = $this->editingId !== null
            ? NcdaBusinessListingFieldDefinition::findOrFail($this->editingId)
            : new NcdaBusinessListingFieldDefinition;

        // Layer B (dynamic i18n): write the canonical `label` JSON map instead of
        // the (now read-only generated) `_en`/`_ne`/`_ko` columns. KO is
        // preserved from the stored value when the language is inactive.
        $labelKo = $this->koActive
            ? (($this->form['label_ko'] ?? '') ?: null)
            : ($def->translations('label')['ko'] ?? null);

        $payload = collect($this->form)
            ->except(['label_en', 'label_ne', 'label_ko'])
            ->all();
        $payload['label'] = [
            'en' => $this->form['label_en'],
            'ne' => $this->form['label_ne'],
            'ko' => $labelKo,
        ];

        if ($this->editingId === null) {
            $payload['created_by'] = $admin?->id;
        }

        $def->fill($payload)->save();

        $this->editingId = null;
        $this->resetForm();
        $this->showForm = false;
        $this->subTab = 'list';
        session()->flash('ok', __('ncda_business_directory.admin.field_saved_ok'));
    }

    public function delete(int $id): void
    {
        // Re-check on the action (see save()): Livewire state persists between
        // requests, so a mid-session permission revocation must still block
        // this destructive mutation rather than relying on mount()'s gate.
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'ncda_business_directory.fields.manage')) {
            abort(403);
        }

        $def = NcdaBusinessListingFieldDefinition::findOrFail($id);
        $def->delete();
        session()->flash('ok', __('ncda_business_directory.admin.field_deleted_ok'));
    }

    /**
     * Move a field one position up in the list (swap sort_order with the
     * previous field). Mirrors the Board MemberTable reorder pattern.
     */
    public function moveUp(int $id): void
    {
        $this->swapOrder($id, -1);
    }

    /**
     * Move a field one position down in the list.
     */
    public function moveDown(int $id): void
    {
        $this->swapOrder($id, 1);
    }

    /**
     * Persist an explicit drag-and-drop ordering. Re-spreads sort_order across
     * the supplied ids (0,10,20,…) so future arrow-moves keep clean gaps.
     * Ids not currently known are ignored; missing ids keep their prior value.
     *
     * @param  array<int, int|string>  $orderedIds
     */
    public function reorder(array $orderedIds): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'ncda_business_directory.fields.manage')) {
            abort(403);
        }

        $known = NcdaBusinessListingFieldDefinition::query()->pluck('id')->all();
        $position = 0;

        foreach ($orderedIds as $id) {
            $id = (int) $id;
            if (! in_array($id, $known, true)) {
                continue;
            }
            NcdaBusinessListingFieldDefinition::query()
                ->whereKey($id)
                ->update(['sort_order' => $position * 10]);
            $position++;
        }

        session()->flash('ok', __('ncda_business_directory.admin.fields_reordered_ok'));
    }

    /**
     * Swap the sort_order of $id with its neighbour in $direction
     * (-1 = up, +1 = down). No-op at the list boundaries.
     */
    private function swapOrder(int $id, int $direction): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'ncda_business_directory.fields.manage')) {
            abort(403);
        }

        $fields = NcdaBusinessListingFieldDefinition::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'sort_order']);

        $index = $fields->search(fn ($f) => $f->id === $id);
        if ($index === false) {
            return;
        }

        $swapIndex = $index + $direction;
        if ($swapIndex < 0 || $swapIndex >= $fields->count()) {
            return;
        }

        $current = $fields[$index];
        $neighbour = $fields[$swapIndex];

        $currentOrder = (int) $current->sort_order;
        $neighbourOrder = (int) $neighbour->sort_order;

        // Equal sort_orders (legacy rows) get a deterministic re-spread so the
        // swap is observable, matching the Board MemberTable behaviour.
        if ($currentOrder === $neighbourOrder) {
            $base = $currentOrder * 2;
            $currentOrder = $base;
            $neighbourOrder = $base + 1;
            if ($direction < 0) {
                [$currentOrder, $neighbourOrder] = [$neighbourOrder, $currentOrder];
            }
        }

        NcdaBusinessListingFieldDefinition::query()->whereKey($current->id)->update(['sort_order' => $neighbourOrder]);
        NcdaBusinessListingFieldDefinition::query()->whereKey($neighbour->id)->update(['sort_order' => $currentOrder]);
    }

    /**
     * Re-run the default-field seeder. Idempotent: existing rows with
     * matching keys are upserted; nothing is deleted. Useful after a
     * tenant has accidentally edited away a baseline field and wants to
     * restore it without losing customizations to other rows.
     *
     * Permission gated separately (mount() already validated `fields.manage`,
     * but this action is destructive enough to re-check defensively).
     */
    public function resetToDefaults(SeedDefaultFieldDefinitions $seeder): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'ncda_business_directory.fields.manage')) {
            abort(403);
        }

        $seeder->run();

        session()->flash('ok', __('ncda_business_directory.admin.fields_reset_ok'));
    }

    public function render(): View
    {
        $fields = NcdaBusinessListingFieldDefinition::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('livewire.admin.ncda-business-directory.fields-config', [
            'fields' => $fields,
            'availableTypes' => NcdaBusinessListingFieldDefinition::ALL_TYPES,
        ]);
    }

    private function resetForm(): void
    {
        $this->form = [
            'key' => '',
            'label_en' => '',
            'label_ne' => '',
            'label_ko' => '',
            'type' => NcdaBusinessListingFieldDefinition::TYPE_TEXT,
            'is_required' => false,
            'is_public' => true,
            'options_json' => [],
            'sort_order' => 0,
        ];
    }
}
