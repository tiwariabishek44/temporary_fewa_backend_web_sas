<?php

namespace App\Livewire\Admin\Associates;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AssociateType;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Types tab — list of associate types with an inline add/edit form.
 *
 * A type carries the per-type placement (config/associates.php) that governs
 * where its associates appear on the public site, plus bilingual name and
 * description used as the grouped /associates page heading.
 */
class AssociateTypeTable extends Component
{
    use InteractsWithToasts;

    public bool $showForm = false;

    public ?int $editingId = null;

    /**
     * @var array<string, mixed>
     */
    public array $form = [
        'name_en' => '',
        'name_ne' => null,
        'name_ko' => null,
        'description_en' => null,
        'description_ne' => null,
        'description_ko' => null,
        'placement' => 'home_section',
        'is_active' => true,
        'order_index' => 100,
    ];

    /**
     * Layer B (dynamic i18n): render/validate the KO inputs only when 'ko' is an
     * ACTIVE registry language (Settings::supportedLocales()); values persist
     * into the canonical `name`/`description` JSON columns and surface via the
     * `*_ko` generated columns.
     */
    public bool $koActive = false;

    public function mount(): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'cms.associates.manage'),
            403
        );

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    public function add(): void
    {
        $this->resetForm();
        $this->editingId = null;
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $type = AssociateType::query()->findOrFail($id);

        $this->editingId = $type->id;
        $this->form = [
            'name_en' => $type->name_en,
            'name_ne' => $type->name_ne,
            'name_ko' => $type->name_ko,
            'description_en' => $type->description_en,
            'description_ne' => $type->description_ne,
            'description_ko' => $type->description_ko,
            'placement' => $type->placement,
            'is_active' => (bool) $type->is_active,
            'order_index' => $type->order_index,
        ];
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->showForm = false;
        $this->editingId = null;
        $this->resetForm();
        $this->resetValidation();
    }

    public function save(): void
    {
        $validated = $this->validate($this->rules(), [], $this->attributes());

        // Layer B (dynamic i18n): must write the canonical `name`/`description`
        // JSON base columns via a MODEL instance — the `_en`/`_ne`/`_ko` columns
        // are STORED generated (read-only), so the previous
        // `AssociateType::query()->whereKey()->update([...name_en...])` builder
        // write hit the read-only column and errored (MySQL 3105). When KO is
        // inactive, preserve any existing KO value so toggling it off never wipes
        // translated content.
        $type = $this->editingId
            ? AssociateType::query()->findOrFail($this->editingId)
            : new AssociateType;

        $nameKo = $this->koActive
            ? ($validated['form']['name_ko'] ?? null)
            : ($type->translations('name')['ko'] ?? null);
        $descriptionKo = $this->koActive
            ? ($validated['form']['description_ko'] ?? null)
            : ($type->translations('description')['ko'] ?? null);

        $type->fill([
            'name' => [
                'en' => $validated['form']['name_en'],
                'ne' => $validated['form']['name_ne'] ?? null,
                'ko' => $nameKo,
            ],
            'description' => [
                'en' => $validated['form']['description_en'] ?? null,
                'ne' => $validated['form']['description_ne'] ?? null,
                'ko' => $descriptionKo,
            ],
            'placement' => $validated['form']['placement'],
            'is_active' => (bool) ($this->form['is_active'] ?? true),
            'order_index' => (int) ($this->form['order_index'] ?? 100),
        ]);

        if (! $type->exists) {
            $type->created_by = auth('admin')->id();
        }
        $type->updated_by = auth('admin')->id();
        $type->save();

        $this->showForm = false;
        $this->editingId = null;
        $this->resetForm();

        $this->toastSuccess(__('associates.notifications.type_saved'));
    }

    public function delete(int $id): void
    {
        AssociateType::query()->whereKey($id)->delete();

        $this->toastSuccess(__('associates.notifications.type_deleted'));
    }

    public function render(): View
    {
        $types = AssociateType::query()
            ->ordered()
            ->withCount('associates')
            ->get();

        return view('livewire.admin.associates.associate-type-table', [
            'types' => $types,
            'placements' => config('associates.placements'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $rules = [
            'form.name_en' => ['required', 'string', 'max:160'],
            'form.name_ne' => ['nullable', 'string', 'max:160'],
            'form.description_en' => ['nullable', 'string', 'max:500'],
            'form.description_ne' => ['nullable', 'string', 'max:500'],
            'form.placement' => ['required', 'string', 'in:'.implode(',', array_keys(config('associates.placements')))],
            'form.is_active' => ['boolean'],
            'form.order_index' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ];

        // KO is always optional (only en is required); rules exist only when the
        // language is active so an inactive KO input can never fail validation.
        if ($this->koActive) {
            $rules['form.name_ko'] = ['nullable', 'string', 'max:160'];
            $rules['form.description_ko'] = ['nullable', 'string', 'max:500'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    protected function attributes(): array
    {
        return [
            'form.name_en' => __('associates.fields.name_en'),
            'form.name_ne' => __('associates.fields.name_ne'),
            'form.description_en' => __('associates.fields.description_en'),
            'form.description_ne' => __('associates.fields.description_ne'),
            'form.placement' => __('associates.fields.placement'),
        ];
    }

    private function resetForm(): void
    {
        $this->form = [
            'name_en' => '',
            'name_ne' => null,
            'name_ko' => null,
            'description_en' => null,
            'description_ne' => null,
            'description_ko' => null,
            'placement' => 'home_section',
            'is_active' => true,
            'order_index' => 100,
        ];
    }
}
