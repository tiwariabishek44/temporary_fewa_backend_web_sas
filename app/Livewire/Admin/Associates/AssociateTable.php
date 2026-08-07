<?php

namespace App\Livewire\Admin\Associates;

use App\Livewire\Admin\Cms\Support\MediaUploads;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Associate;
use App\Models\AssociateType;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Associates tab — list of associates with an inline add/edit form.
 *
 * Each associate belongs to a (required) type, carries a public-disk logo, an
 * optional outbound link, an active flag and an order. Logo handling reuses the
 * MediaUploads trait (public disk) shared with the home page editor.
 */
class AssociateTable extends Component
{
    use InteractsWithToasts;
    use MediaUploads;
    use WithFileUploads;

    public bool $showForm = false;

    public ?int $editingId = null;

    /**
     * @var array<string, mixed>
     */
    public array $form = [
        'associate_type_id' => null,
        'name_en' => '',
        'name_ne' => null,
        'name_ko' => null,
        'logo_path' => null,
        'logo_alt_en' => null,
        'logo_alt_ne' => null,
        'logo_alt_ko' => null,
        'link_url' => null,
        'is_active' => true,
        'order_index' => 100,
    ];

    public ?TemporaryUploadedFile $logoUpload = null;

    /**
     * Layer B (dynamic i18n): render/validate the KO inputs only when 'ko' is an
     * ACTIVE registry language; values persist into the canonical `name`/
     * `logo_alt` JSON columns and surface via the `*_ko` generated columns.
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
        // Pre-select the first active type so the required Type select is never
        // empty when at least one type exists.
        $this->form['associate_type_id'] = AssociateType::query()->active()->ordered()->value('id');
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $associate = Associate::query()->findOrFail($id);

        $this->editingId = $associate->id;
        $this->form = [
            'associate_type_id' => $associate->associate_type_id,
            'name_en' => $associate->name_en,
            'name_ne' => $associate->name_ne,
            'name_ko' => $associate->name_ko,
            'logo_path' => $associate->logo_path,
            'logo_alt_en' => $associate->logo_alt_en,
            'logo_alt_ne' => $associate->logo_alt_ne,
            'logo_alt_ko' => $associate->logo_alt_ko,
            'link_url' => $associate->link_url,
            'is_active' => (bool) $associate->is_active,
            'order_index' => $associate->order_index,
        ];
        $this->logoUpload = null;
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->showForm = false;
        $this->editingId = null;
        $this->logoUpload = null;
        $this->resetForm();
        $this->resetValidation();
    }

    public function save(): void
    {
        $validated = $this->validate($this->rules(), [], $this->attributes());

        $associate = $this->editingId
            ? Associate::query()->findOrFail($this->editingId)
            : null;

        // Resolve the logo: a fresh upload wins, else keep the existing path.
        $logoPath = $associate?->logo_path;

        if ($this->logoUpload instanceof TemporaryUploadedFile) {
            $logoPath = $this->storeUpload(
                $this->logoUpload,
                'associates/logos',
                $associate?->logo_path
            );
        }

        if (! $logoPath) {
            throw ValidationException::withMessages([
                'logoUpload' => __('associates.validation.logo_required'),
            ]);
        }

        // Layer B (dynamic i18n): write the canonical `name`/`logo_alt` JSON base
        // columns (the `_en`/`_ne`/`_ko` columns are STORED generated/read-only).
        // KO is collected only when active; otherwise the existing KO value is
        // preserved so toggling KO off never wipes translated content.
        $nameKo = $this->koActive
            ? (filled($validated['form']['name_ko'] ?? null) ? $validated['form']['name_ko'] : null)
            : ($associate?->translations('name')['ko'] ?? null);
        $logoAltKo = $this->koActive
            ? ($validated['form']['logo_alt_ko'] ?? null)
            : ($associate?->translations('logo_alt')['ko'] ?? null);

        $payload = [
            'associate_type_id' => (int) $validated['form']['associate_type_id'],
            // Name is optional; normalise a blank input to a true null.
            'name' => [
                'en' => filled($validated['form']['name_en'] ?? null) ? $validated['form']['name_en'] : null,
                'ne' => filled($validated['form']['name_ne'] ?? null) ? $validated['form']['name_ne'] : null,
                'ko' => $nameKo,
            ],
            'logo_path' => $logoPath,
            'logo_alt' => [
                'en' => $validated['form']['logo_alt_en'] ?? null,
                'ne' => $validated['form']['logo_alt_ne'] ?? null,
                'ko' => $logoAltKo,
            ],
            'link_url' => $validated['form']['link_url'] ?? null,
            'is_active' => (bool) ($this->form['is_active'] ?? true),
            'order_index' => (int) ($this->form['order_index'] ?? 100),
            'updated_by' => auth('admin')->id(),
        ];

        if ($associate) {
            $associate->update($payload);
        } else {
            $payload['created_by'] = auth('admin')->id();
            Associate::query()->create($payload);
        }

        $this->showForm = false;
        $this->editingId = null;
        $this->logoUpload = null;
        $this->resetForm();

        $this->toastSuccess(__('associates.notifications.associate_saved'));
    }

    public function delete(int $id): void
    {
        $associate = Associate::query()->find($id);

        if ($associate) {
            $this->deleteIfStored($associate->logo_path);
            $associate->delete();
        }

        $this->toastSuccess(__('associates.notifications.associate_deleted'));
    }

    public function render(): View
    {
        $associates = Associate::query()
            ->with('associateType')
            ->ordered()
            ->get();

        return view('livewire.admin.associates.associate-table', [
            'associates' => $associates,
            'types' => AssociateType::query()->active()->ordered()->get(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $rules = [
            'form.associate_type_id' => ['required', 'integer', 'exists:associate_types,id'],
            'form.name_en' => ['nullable', 'string', 'max:160'],
            'form.name_ne' => ['nullable', 'string', 'max:160'],
            'form.logo_alt_en' => ['nullable', 'string', 'max:160'],
            'form.logo_alt_ne' => ['nullable', 'string', 'max:160'],
            'form.link_url' => ['nullable', 'url', 'max:500'],
            'form.is_active' => ['boolean'],
            'form.order_index' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'logoUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1024'],
        ];

        // KO is always optional; rules exist only when the language is active.
        if ($this->koActive) {
            $rules['form.name_ko'] = ['nullable', 'string', 'max:160'];
            $rules['form.logo_alt_ko'] = ['nullable', 'string', 'max:160'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    protected function attributes(): array
    {
        return [
            'form.associate_type_id' => __('associates.fields.type'),
            'form.name_en' => __('associates.fields.name_en'),
            'form.name_ne' => __('associates.fields.name_ne'),
            'form.link_url' => __('associates.fields.link_url'),
            'logoUpload' => __('associates.fields.logo'),
        ];
    }

    private function resetForm(): void
    {
        $this->form = [
            'associate_type_id' => null,
            'name_en' => '',
            'name_ne' => null,
            'name_ko' => null,
            'logo_path' => null,
            'logo_alt_en' => null,
            'logo_alt_ne' => null,
            'logo_alt_ko' => null,
            'link_url' => null,
            'is_active' => true,
            'order_index' => 100,
        ];
    }
}
