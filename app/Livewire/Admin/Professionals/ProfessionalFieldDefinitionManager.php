<?php

namespace App\Livewire\Admin\Professionals;

use App\Models\Professional;
use App\Models\ProfessionalFieldDefinition;
use App\Support\Forms\CalendarSystem;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;

class ProfessionalFieldDefinitionManager extends Component
{
    public int $categoryId;

    public string $newKey = '';

    public string $newLabelEn = '';

    public ?string $newLabelNe = null;

    // Layer B/C (dynamic i18n): the third language slot, only rendered +
    // validated when 'ko' is active in the registry (Settings::supportedLocales()).
    // Persists into the canonical `label` JSON column and surfaces via the
    // `label_ko` generated column. KO is optional.
    public ?string $newLabelKo = null;

    public bool $koActive = false;

    public string $newType = 'text';

    public bool $newRequired = false;

    public bool $newPublicVisible = true;

    public array $newAllowedCalendars = [];

    public ?int $pendingDeleteId = null;

    public int $deleteAffectedCount = 0;

    public function mount(int $categoryId): void
    {
        $this->categoryId = $categoryId;
        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    public function addField(): void
    {
        $rules = [
            'newKey' => ['required', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_]*$/'],
            'newLabelEn' => ['required', 'string', 'max:150'],
            'newLabelNe' => ['nullable', 'string', 'max:150'],
            'newType' => ['required', 'in:text,textarea,number,date,select,multiselect,file,image'],
            'newRequired' => ['boolean'],
            'newPublicVisible' => ['boolean'],
            'newAllowedCalendars' => ['nullable', 'array'],
            'newAllowedCalendars.*' => ['string', Rule::in(CalendarSystem::ALL)],
        ];

        // KO is always optional; rules exist only when the language is active.
        if ($this->koActive) {
            $rules['newLabelKo'] = ['nullable', 'string', 'max:150'];
        }

        $data = $this->validate($rules);

        ProfessionalFieldDefinition::query()->create([
            'professional_category_id' => $this->categoryId,
            'key' => $data['newKey'],
            'label_en' => $data['newLabelEn'],
            'label_ne' => $data['newLabelNe'] ?? null,
            // Layer B (dynamic i18n): writing `label_ko` through a model instance
            // is routed into the canonical `label` JSON by HasTranslatableJson;
            // pass the KO value only when the language is active, null otherwise.
            'label_ko' => $this->koActive ? ($data['newLabelKo'] ?? null) : null,
            'type' => $data['newType'],
            'required' => $data['newRequired'],
            'public_visible' => $data['newPublicVisible'],
            'allowed_calendars' => ($data['newType'] === 'date')
                ? ($this->newAllowedCalendars ?: null)
                : null,
            'position' => (ProfessionalFieldDefinition::query()
                ->where('professional_category_id', $this->categoryId)->max('position') ?? 0) + 10,
        ]);

        $this->reset(['newKey', 'newLabelEn', 'newLabelNe', 'newLabelKo', 'newType', 'newRequired', 'newPublicVisible', 'newAllowedCalendars']);
        $this->newType = 'text';
        $this->newPublicVisible = true;
        $this->newAllowedCalendars = [];
    }

    public function confirmDelete(int $id): void
    {
        $this->pendingDeleteId = $id;
        $field = ProfessionalFieldDefinition::query()->findOrFail($id);
        $this->deleteAffectedCount = Professional::query()
            ->where('professional_category_id', $field->professional_category_id)
            ->whereNotNull('custom_fields')
            ->whereRaw("JSON_CONTAINS_PATH(custom_fields, 'one', ?)", ['$."'.$field->key.'"'])
            ->count();
    }

    public function deleteField(): void
    {
        if ($this->pendingDeleteId === null) {
            return;
        }
        $field = ProfessionalFieldDefinition::query()->findOrFail($this->pendingDeleteId);

        DB::transaction(function () use ($field) {
            Professional::query()
                ->where('professional_category_id', $field->professional_category_id)
                ->whereNotNull('custom_fields')
                ->update(['custom_fields' => DB::raw("JSON_REMOVE(custom_fields, '$.\"".$field->key."\"')")]);
            $field->delete();
        });

        $this->pendingDeleteId = null;
        $this->deleteAffectedCount = 0;
    }

    public function render()
    {
        return view('livewire.admin.professionals.professional-field-definition-manager', [
            'fields' => ProfessionalFieldDefinition::query()
                ->where('professional_category_id', $this->categoryId)
                ->orderBy('position')->get(),
        ]);
    }
}
