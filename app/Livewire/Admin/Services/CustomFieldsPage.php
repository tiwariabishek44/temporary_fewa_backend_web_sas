<?php

namespace App\Livewire\Admin\Services;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Service;
use App\Models\ServiceFieldDefinition;
use App\Support\Forms\CalendarSystem;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;

class CustomFieldsPage extends Component
{
    use InteractsWithToasts;

    public ?int $editingId = null;

    public bool $showForm = false;

    // Layer B/C (dynamic i18n): the third language slot, only rendered +
    // validated when 'ko' is active in the registry (Settings::supportedLocales()).
    // Persists into the canonical `label` JSON column and surfaces via the
    // `label_ko` generated column. KO is optional.
    public bool $koActive = false;

    /** @var array<string, mixed> */
    public array $form = [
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
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'services.fields.manage')) {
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
            'form.label_en' => ['required', 'string', 'max:160'],
            'form.label_ne' => ['nullable', 'string', 'max:160'],
            'form.type' => ['required', 'in:'.implode(',', ServiceFieldDefinition::TYPES)],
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
        $def = ServiceFieldDefinition::findOrFail($id);

        $this->editingId = $id;
        $this->form = [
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

    /**
     * Append a blank option row (select/multiselect fields only).
     */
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
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'services.fields.manage')) {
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
            // Key is immutable on update — never regenerate it.
            $def = ServiceFieldDefinition::findOrFail($this->editingId);
            $def->update([
                'label_en' => $this->form['label_en'],
                'label_ne' => $this->form['label_ne'] ?: null,
                // KO preserved from the stored value when the language is inactive.
                'label_ko' => $this->koActive ? ($this->form['label_ko'] ?: null) : ($def->translations('label')['ko'] ?? null),
                'type' => $this->form['type'],
                'required' => $this->form['required'],
                'options' => $this->form['options'] ?: null,
                'allowed_calendars' => $allowedCalendars,
            ]);
        } else {
            ServiceFieldDefinition::create([
                'key' => $this->generateKey($this->form['label_en']),
                'label_en' => $this->form['label_en'],
                'label_ne' => $this->form['label_ne'] ?: null,
                // No existing model on create — KO is null when the language is inactive.
                'label_ko' => $this->koActive ? ($this->form['label_ko'] ?: null) : null,
                'type' => $this->form['type'],
                'required' => $this->form['required'],
                'options' => $this->form['options'] ?: null,
                'allowed_calendars' => $allowedCalendars,
                'sort_order' => ((int) ServiceFieldDefinition::query()->max('sort_order')) + 10,
            ]);
        }

        $this->editingId = null;
        $this->showForm = false;
        $this->resetForm();
        $this->toastSuccess(__('services.field_saved'));
    }

    public function delete(int $id): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'services.fields.manage')) {
            abort(403);
        }

        $field = ServiceFieldDefinition::findOrFail($id);

        DB::transaction(function () use ($field) {
            // Strip the key from custom_fields on all Service records that carry it.
            if (! preg_match('/^[a-z][a-z0-9_]*$/', $field->key)) {
                throw new \InvalidArgumentException("Unsafe key value: {$field->key}");
            }

            Service::query()
                ->whereNotNull('custom_fields')
                ->update(['custom_fields' => DB::raw("JSON_REMOVE(custom_fields, '$.\"".$field->key."\"')")]);
            $field->delete();
        });

        if ($this->editingId === $id) {
            $this->editingId = null;
            $this->showForm = false;
            $this->resetForm();
        }

        $this->toastSuccess(__('services.field_deleted'));
    }

    /**
     * Move a field one position up in the list.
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

    public function render(): View
    {
        $fields = ServiceFieldDefinition::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('livewire.admin.services.custom-fields-page', [
            'fields' => $fields,
            'availableTypes' => ServiceFieldDefinition::TYPES,
        ])->layout('layouts.dashboard');
    }

    /**
     * Auto-generate a stable snake_case key from the English label.
     * Only called on CREATE — never on update (key is immutable).
     */
    private function generateKey(string $labelEn): string
    {
        $base = preg_replace('/[^a-z0-9]+/', '_', strtolower($labelEn));
        $base = trim($base, '_');
        if ($base === '' || ! preg_match('/^[a-z]/', $base)) {
            $base = 'field_'.$base;
            $base = rtrim($base, '_');
        }
        $key = $base;
        $i = 2;
        while (ServiceFieldDefinition::where('key', $key)->exists()) {
            $key = $base.'_'.$i++;
        }

        return $key;
    }

    /**
     * Swap the sort_order of $id with its neighbour in $direction
     * (-1 = up, +1 = down). No-op at the list boundaries.
     */
    private function swapOrder(int $id, int $direction): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'services.fields.manage')) {
            abort(403);
        }

        $fields = ServiceFieldDefinition::query()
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
        // swap is observable, matching the BusinessDirectory FieldsConfig behaviour.
        if ($currentOrder === $neighbourOrder) {
            $base = $currentOrder * 2;
            $currentOrder = $base;
            $neighbourOrder = $base + 1;
            if ($direction < 0) {
                [$currentOrder, $neighbourOrder] = [$neighbourOrder, $currentOrder];
            }
        }

        ServiceFieldDefinition::query()->whereKey($current->id)->update(['sort_order' => $neighbourOrder]);
        ServiceFieldDefinition::query()->whereKey($neighbour->id)->update(['sort_order' => $currentOrder]);
    }

    private function resetForm(): void
    {
        $this->form = [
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
