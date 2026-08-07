<?php

namespace App\Livewire\Admin\Remittance;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\RemittanceEntry;
use App\Models\RemittanceFieldDefinition;
use App\Models\RemittancePage;
use App\Support\Forms\CalendarSystem;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Component;

class RemittanceFieldsPage extends Component
{
    use InteractsWithToasts;

    public ?int $editingId = null;

    public bool $showForm = false;

    // Layer B/C (dynamic i18n): the third language slot, only rendered +
    // validated when 'ko' is active in the registry (Settings::supportedLocales()).
    // Persists into the canonical `label` JSON column and surfaces via the
    // `label_ko` generated column. KO is optional; only the top-level field
    // label gets KO — select option choices remain EN/NE only.
    public bool $koActive = false;

    /** @var array<string, mixed> */
    public array $form = [
        'scope' => 'entry',
        'label_en' => '',
        'label_ne' => '',
        'label_ko' => '',
        'type' => 'text',
        'required' => false,
        'options' => [],
        'allowed_calendars' => [],
    ];

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'remittance.fields.manage')) {
            abort(403);
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        $isSelect = in_array($this->form['type'] ?? null, ['select', 'multiselect'], true);

        $rules = [
            'form.scope' => ['required', Rule::in(RemittanceFieldDefinition::SCOPES)],
            'form.label_en' => ['required', 'string', 'max:160'],
            'form.label_ne' => ['nullable', 'string', 'max:160'],
            'form.type' => ['required', 'in:'.implode(',', RemittanceFieldDefinition::TYPES)],
            'form.required' => ['boolean'],
            'form.options' => $isSelect ? ['required', 'array', 'min:1'] : ['nullable', 'array'],
            'form.options.*.value' => $isSelect ? ['required', 'string', 'max:120'] : ['nullable', 'string'],
            'form.options.*.label_en' => $isSelect ? ['required', 'string', 'max:160'] : ['nullable', 'string'],
            'form.options.*.label_ne' => ['nullable', 'string', 'max:160'],
            'form.allowed_calendars' => ['nullable', 'array'],
            'form.allowed_calendars.*' => ['string', Rule::in(CalendarSystem::ALL)],
        ];

        // KO is always optional; the rule exists only when the language is active.
        if ($this->koActive) {
            $rules['form.label_ko'] = ['nullable', 'string', 'max:160'];
        }

        return $rules;
    }

    public function startNew(): void
    {
        $this->editingId = null;
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $def = RemittanceFieldDefinition::findOrFail($id);

        $this->editingId = $id;
        $this->form = [
            'scope' => $def->scope,
            'label_en' => $def->label_en,
            'label_ne' => $def->label_ne ?? '',
            'label_ko' => $def->label_ko ?? '',
            'type' => $def->type,
            'required' => $def->required,
            'options' => $def->options ?? [],
            'allowed_calendars' => $def->allowed_calendars ?? [],
        ];
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->editingId = null;
        $this->showForm = false;
        $this->resetForm();
    }

    public function addOption(): void
    {
        $this->form['options'][] = ['value' => '', 'label_en' => '', 'label_ne' => ''];
    }

    public function removeOption(int $index): void
    {
        unset($this->form['options'][$index]);
        $this->form['options'] = array_values($this->form['options']);
    }

    public function save(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'remittance.fields.manage')) {
            abort(403);
        }

        $this->validate();

        $isSelect = in_array($this->form['type'], ['select', 'multiselect'], true);
        if (! $isSelect) {
            $this->form['options'] = [];
        } else {
            $this->form['options'] = array_values(array_filter(
                $this->form['options'],
                fn ($opt) => trim((string) ($opt['value'] ?? '')) !== '',
            ));
        }

        $isDate = $this->form['type'] === 'date';
        $allowedCalendars = $isDate ? ($this->form['allowed_calendars'] ?: null) : null;

        if ($this->editingId !== null) {
            // Key AND scope are immutable on update — never regenerate them.
            $def = RemittanceFieldDefinition::findOrFail($this->editingId);
            $def->update([
                'label_en' => $this->form['label_en'],
                'label_ne' => $this->form['label_ne'] ?: null,
                // KO writes through the model instance into the canonical `label`
                // JSON (safe); preserve the stored value when the language is inactive.
                'label_ko' => $this->koActive ? ($this->form['label_ko'] ?: null) : ($def->translations('label')['ko'] ?? null),
                'type' => $this->form['type'],
                'required' => $this->form['required'],
                'options' => $this->form['options'] ?: null,
                'allowed_calendars' => $allowedCalendars,
            ]);
        } else {
            $scope = $this->form['scope'];
            RemittanceFieldDefinition::create([
                'key' => $this->generateKey($this->form['label_en'], $scope),
                'scope' => $scope,
                'label_en' => $this->form['label_en'],
                'label_ne' => $this->form['label_ne'] ?: null,
                // No existing model: KO is null when the language is inactive.
                'label_ko' => $this->koActive ? ($this->form['label_ko'] ?: null) : null,
                'type' => $this->form['type'],
                'required' => $this->form['required'],
                'options' => $this->form['options'] ?: null,
                'allowed_calendars' => $allowedCalendars,
                'sort_order' => ((int) RemittanceFieldDefinition::query()->where('scope', $scope)->max('sort_order')) + 10,
            ]);
        }

        $this->editingId = null;
        $this->showForm = false;
        $this->resetForm();
        $this->toastSuccess(__('remittance.field_saved'));
    }

    public function delete(int $id): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'remittance.fields.manage')) {
            abort(403);
        }

        $field = RemittanceFieldDefinition::findOrFail($id);

        if (! preg_match('/^[a-z][a-z0-9_]*$/', $field->key)) {
            throw new \InvalidArgumentException("Unsafe key value: {$field->key}");
        }

        // Before removing an image field, delete its stored files so they don't
        // orphan on disk (only entry-scope holds per-provider image dirs).
        if ($field->type === 'image' && $field->scope === 'entry') {
            $this->purgeImageFiles($field->key);
        }

        DB::transaction(function () use ($field) {
            $json = "JSON_REMOVE(custom_fields, '$.\"".$field->key."\"')";

            if ($field->scope === 'entry') {
                RemittanceEntry::query()
                    ->whereNotNull('custom_fields')
                    ->update(['custom_fields' => DB::raw($json)]);
            } else {
                RemittancePage::query()
                    ->whereNotNull('custom_fields')
                    ->update(['custom_fields' => DB::raw($json)]);
            }

            $field->delete();
        });

        if ($this->editingId === $id) {
            $this->editingId = null;
            $this->showForm = false;
            $this->resetForm();
        }

        $this->toastSuccess(__('remittance.field_deleted'));
    }

    public function moveUp(int $id): void
    {
        $this->swapOrder($id, -1);
    }

    public function moveDown(int $id): void
    {
        $this->swapOrder($id, 1);
    }

    public function render(): View
    {
        $fields = RemittanceFieldDefinition::query()
            ->orderBy('scope')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('livewire.admin.remittance.remittance-fields-page', [
            'fields' => $fields,
            'availableTypes' => RemittanceFieldDefinition::TYPES,
            'availableScopes' => RemittanceFieldDefinition::SCOPES,
        ])->layout('layouts.dashboard');
    }

    /**
     * Delete every entry's stored file for an image field key, then drop the
     * now-empty per-provider directories where possible.
     */
    private function purgeImageFiles(string $key): void
    {
        $disk = Storage::disk('public');

        RemittanceEntry::query()
            ->whereNotNull('custom_fields')
            ->get()
            ->each(function (RemittanceEntry $entry) use ($key, $disk) {
                $path = $entry->custom_fields[$key] ?? null;
                if (is_string($path) && $path !== '') {
                    $disk->delete($path);
                }
            });
    }

    /**
     * Auto-generate a stable snake_case key from the English label, unique
     * WITHIN the given scope (the same key may exist in the other scope).
     */
    private function generateKey(string $labelEn, string $scope): string
    {
        $base = preg_replace('/[^a-z0-9]+/', '_', strtolower($labelEn));
        $base = trim($base, '_');
        if ($base === '' || ! preg_match('/^[a-z]/', $base)) {
            $base = 'field_'.$base;
            $base = rtrim($base, '_');
        }
        $key = $base;
        $i = 2;
        while (RemittanceFieldDefinition::where('key', $key)->where('scope', $scope)->exists()) {
            $key = $base.'_'.$i++;
        }

        return $key;
    }

    /**
     * Swap the sort_order of $id with its neighbour WITHIN its own scope.
     */
    private function swapOrder(int $id, int $direction): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'remittance.fields.manage')) {
            abort(403);
        }

        $field = RemittanceFieldDefinition::find($id);
        if ($field === null) {
            return;
        }

        $fields = RemittanceFieldDefinition::query()
            ->where('scope', $field->scope)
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

        if ($currentOrder === $neighbourOrder) {
            $base = $currentOrder * 2;
            $currentOrder = $base;
            $neighbourOrder = $base + 1;
            if ($direction < 0) {
                [$currentOrder, $neighbourOrder] = [$neighbourOrder, $currentOrder];
            }
        }

        RemittanceFieldDefinition::query()->whereKey($current->id)->update(['sort_order' => $neighbourOrder]);
        RemittanceFieldDefinition::query()->whereKey($neighbour->id)->update(['sort_order' => $currentOrder]);
    }

    private function resetForm(): void
    {
        $this->form = [
            'scope' => 'entry',
            'label_en' => '',
            'label_ne' => '',
            'label_ko' => '',
            'type' => 'text',
            'required' => false,
            'options' => [],
            'allowed_calendars' => [],
        ];
    }
}
