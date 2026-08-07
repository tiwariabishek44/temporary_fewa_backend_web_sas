<?php

namespace App\Livewire\Admin\Availability;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AvailabilityNetwork;
use App\Models\AvailabilityNetworkField;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;

class AvailabilityFieldsPage extends Component
{
    use InteractsWithToasts;

    public int $networkId;

    /** @var array{id: int|null, label_en: string, label_ne: ?string, label_ko: ?string, type: string, is_required: bool} */
    public array $form = [
        'id' => null,
        'label_en' => '',
        'label_ne' => null,
        'label_ko' => null,
        'type' => 'text',
        'is_required' => false,
    ];

    // Layer B (dynamic i18n): KO input renders/validates only when 'ko' is an
    // active registry language. Persists into the canonical `label` JSON column.
    public bool $koActive = false;

    public function mount(AvailabilityNetwork $network): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'availability.manage')) {
            abort(403);
        }

        $this->networkId = $network->id;
        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    protected function rules(): array
    {
        $rules = [
            'form.label_en' => ['required', 'string', 'max:160'],
            'form.label_ne' => ['nullable', 'string', 'max:160'],
            'form.type' => ['required', Rule::in(AvailabilityNetworkField::TYPES)],
            'form.is_required' => ['boolean'],
        ];

        if ($this->koActive) {
            $rules['form.label_ko'] = ['nullable', 'string', 'max:160'];
        }

        return $rules;
    }

    public function edit(int $id): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'availability.manage')) {
            abort(403);
        }

        $field = AvailabilityNetworkField::where('network_id', $this->networkId)->findOrFail($id);
        $this->form = [
            'id' => $field->id,
            'label_en' => $field->label_en,
            'label_ne' => $field->label_ne,
            'label_ko' => $field->translations('label')['ko'] ?? null,
            'type' => $field->type,
            'is_required' => (bool) $field->is_required,
        ];
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function save(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'availability.manage')) {
            abort(403);
        }

        $this->validate();

        if ($this->form['id'] === null) {
            $key = $this->uniqueKey($this->form['label_en']);
            if ($key === null) {
                $this->addError('form.label_en', __('availability.duplicate_key'));

                return;
            }

            AvailabilityNetworkField::create([
                'network_id' => $this->networkId,
                'key' => $key,
                'type' => $this->form['type'],
                // Layer B (dynamic i18n): write the canonical `label` JSON map;
                // the `label_en`/`label_ne`/`label_ko` columns are read-only
                // STORED generated columns. KO is collected only when active.
                'label' => $this->labelMap(),
                'is_required' => $this->form['is_required'],
                'sort_order' => (int) (AvailabilityNetworkField::where('network_id', $this->networkId)->max('sort_order') ?? 0) + 10,
            ]);
        } else {
            $field = AvailabilityNetworkField::where('network_id', $this->networkId)->findOrFail($this->form['id']);
            // key is immutable on edit
            $field->update([
                'type' => $this->form['type'],
                'label' => $this->labelMap($field),
                'is_required' => $this->form['is_required'],
            ]);
        }

        $this->resetForm();
        $this->toastSuccess(__('availability.field_saved'));
    }

    public function delete(int $id): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'availability.manage')) {
            abort(403);
        }

        AvailabilityNetworkField::where('network_id', $this->networkId)->findOrFail($id)->delete();
        $this->toastSuccess(__('availability.field_deleted'));
    }

    /** snake_case key from label, unique within this network; null if it collides. */
    private function uniqueKey(string $label): ?string
    {
        $key = Str::slug($label, '_') ?: 'field';

        $exists = AvailabilityNetworkField::where('network_id', $this->networkId)
            ->where('key', $key)
            ->exists();

        return $exists ? null : $key;
    }

    /**
     * Build the canonical `label` JSON map from the buffer. KO is taken from the
     * input only when active; otherwise the existing KO value on the edited field
     * is preserved so toggling KO off never wipes it.
     *
     * @return array<string, ?string>
     */
    private function labelMap(?AvailabilityNetworkField $existing = null): array
    {
        $ko = $this->koActive
            ? ($this->form['label_ko'] ?? null)
            : ($existing?->translations('label')['ko'] ?? null);

        return ['en' => $this->form['label_en'], 'ne' => $this->form['label_ne'], 'ko' => $ko];
    }

    private function resetForm(): void
    {
        $this->form = ['id' => null, 'label_en' => '', 'label_ne' => null, 'label_ko' => null, 'type' => 'text', 'is_required' => false];
    }

    public function render(): View
    {
        $network = AvailabilityNetwork::findOrFail($this->networkId);
        $fields = AvailabilityNetworkField::where('network_id', $this->networkId)
            ->orderBy('sort_order')
            ->get();

        return view('livewire.admin.availability.availability-fields-page', [
            'network' => $network,
            'fields' => $fields,
            'types' => AvailabilityNetworkField::TYPES,
        ])->layout('layouts.dashboard');
    }
}
