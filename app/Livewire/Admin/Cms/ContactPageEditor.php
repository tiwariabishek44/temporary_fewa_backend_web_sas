<?php

namespace App\Livewire\Admin\Cms;

use App\Livewire\Admin\Cms\Support\MediaUploads;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\ContactPage;
use App\Models\ContactPageDetail;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class ContactPageEditor extends Component
{
    use InteractsWithToasts;
    use MediaUploads;
    use WithFileUploads;

    public ContactPage $page;

    public array $form = [
        'banner_title_en' => '',
        'banner_title_ne' => '',
        'banner_title_ko' => null,
        'banner_subtitle_en' => null,
        'banner_subtitle_ne' => null,
        'banner_subtitle_ko' => null,
        'banner_image_path' => null,
        'intro_title_en' => null,
        'intro_title_ne' => null,
        'intro_title_ko' => null,
        'intro_body_en' => null,
        'intro_body_ne' => null,
        'intro_body_ko' => null,
        'form_heading_en' => null,
        'form_heading_ne' => null,
        'form_heading_ko' => null,
        'form_description_en' => null,
        'form_description_ne' => null,
        'form_description_ko' => null,
        'form_success_message_en' => null,
        'form_success_message_ne' => null,
        'form_success_message_ko' => null,
        'map_latitude' => null,
        'map_longitude' => null,
        'map_zoom' => null,
        'is_published' => true,
    ];

    /** @var array<int, array<string, mixed>> */
    public array $details = [];

    public ?TemporaryUploadedFile $bannerUpload = null;

    /**
     * Layer B (dynamic i18n): true when `ko` is an ACTIVE registry language
     * (Settings::supportedLocales()). Gates the Korean inputs on the `details`
     * repeater (contact_page_details is a hybrid JSON model). When false,
     * behaviour is unchanged for en/ne-only tenants and any existing KO
     * translations are preserved on save.
     */
    public bool $koActive = false;

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.contact.manage'), 403);

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);

        // Self-bootstrap the singleton row so tenants provisioned without
        // StaticPagesSeeder can still open the editor. `first() ?? create()`
        // assigns a non-null model in one expression so the typed property
        // never sees null.
        $this->page = ContactPage::query()->first()
            ?? ContactPage::query()->create([
                'banner_title_en' => 'Contact Us',
                'banner_image_path' => self::PLACEHOLDER_PATH,
                'is_published' => true,
            ]);

        $this->form = [
            'banner_title_en' => $this->page->banner_title_en ?? '',
            'banner_title_ne' => $this->page->banner_title_ne ?? '',
            'banner_title_ko' => $this->page->banner_title_ko,
            'banner_subtitle_en' => $this->page->banner_subtitle_en,
            'banner_subtitle_ne' => $this->page->banner_subtitle_ne,
            'banner_subtitle_ko' => $this->page->banner_subtitle_ko,
            'banner_image_path' => $this->page->banner_image_path,
            'intro_title_en' => $this->page->intro_title_en,
            'intro_title_ne' => $this->page->intro_title_ne,
            'intro_title_ko' => $this->page->intro_title_ko,
            'intro_body_en' => $this->page->intro_body_en,
            'intro_body_ne' => $this->page->intro_body_ne,
            'intro_body_ko' => $this->page->intro_body_ko,
            'form_heading_en' => $this->page->form_heading_en,
            'form_heading_ne' => $this->page->form_heading_ne,
            'form_heading_ko' => $this->page->form_heading_ko,
            'form_description_en' => $this->page->form_description_en,
            'form_description_ne' => $this->page->form_description_ne,
            'form_description_ko' => $this->page->form_description_ko,
            'form_success_message_en' => $this->page->form_success_message_en,
            'form_success_message_ne' => $this->page->form_success_message_ne,
            'form_success_message_ko' => $this->page->form_success_message_ko,
            'map_latitude' => $this->page->map_latitude,
            'map_longitude' => $this->page->map_longitude,
            'map_zoom' => $this->page->map_zoom,
            'is_published' => (bool) $this->page->is_published,
        ];

        $this->details = $this->page->details()
            ->orderBy('order_index')
            ->get()
            ->map(fn (ContactPageDetail $detail) => [
                'id' => $detail->id,
                'label_en' => $detail->label_en,
                'label_ne' => $detail->label_ne,
                'label_ko' => $detail->label_ko,
                'value_en' => $detail->value_en,
                'value_ne' => $detail->value_ne,
                'value_ko' => $detail->value_ko,
                'is_active' => (bool) $detail->is_active,
            ])
            ->values()
            ->toArray();

        if (empty($this->details)) {
            $this->addDetail();
        }
    }

    public function addDetail(): void
    {
        $this->details[] = [
            'id' => null,
            'label_en' => '',
            'label_ne' => '',
            'label_ko' => '',
            'value_en' => '',
            'value_ne' => '',
            'value_ko' => '',
            'is_active' => true,
        ];
    }

    public function removeDetail(int $index): void
    {
        unset($this->details[$index]);
        $this->details = array_values($this->details);
    }

    public function save(): void
    {
        $this->details = array_values(array_filter(
            $this->details,
            fn ($d) => trim($d['label_en'] ?? '') !== '' || trim($d['value_en'] ?? '') !== ''
        ));

        $validated = $this->validate($this->rules(), [], $this->attributes());

        DB::transaction(function () use ($validated): void {
            $data = $validated['form'];

            if ($this->bannerUpload) {
                $data['banner_image_path'] = $this->storeUpload($this->bannerUpload, 'static-pages/contact', $this->page->banner_image_path);
            }

            $data['is_published'] = (bool) $data['is_published'];
            $data['updated_by'] = auth('admin')->id();

            if (! $this->page->exists) {
                $data['created_by'] = auth('admin')->id();
                $this->page = ContactPage::query()->create($data);
            } else {
                $this->page->update($data);
            }

            $this->syncDetails(collect($validated['details'] ?? []));
        });

        $this->mount();
        $this->bannerUpload = null;

        $this->toastSuccess(__('cms.contact.saved'));
    }

    public function render(): View
    {
        return view('livewire.admin.cms.contact-page-editor');
    }

    private function rules(): array
    {
        $rules = [
            'form.banner_title_en' => ['required', 'string', 'max:160'],
            'form.banner_title_ne' => ['nullable', 'string', 'max:160'],
            'form.banner_subtitle_en' => ['nullable', 'string', 'max:255'],
            'form.banner_subtitle_ne' => ['nullable', 'string', 'max:255'],
            'form.intro_title_en' => ['nullable', 'string', 'max:160'],
            'form.intro_title_ne' => ['nullable', 'string', 'max:160'],
            'form.intro_body_en' => ['nullable', 'string'],
            'form.intro_body_ne' => ['nullable', 'string'],
            'form.form_heading_en' => ['nullable', 'string', 'max:160'],
            'form.form_heading_ne' => ['nullable', 'string', 'max:160'],
            'form.form_description_en' => ['nullable', 'string'],
            'form.form_description_ne' => ['nullable', 'string'],
            'form.form_success_message_en' => ['nullable', 'string', 'max:255'],
            'form.form_success_message_ne' => ['nullable', 'string', 'max:255'],
            'form.map_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'form.map_longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'form.map_zoom' => ['nullable', 'integer', 'between:1,20'],
            'form.is_published' => ['required', 'boolean'],
            'bannerUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'details' => ['nullable', 'array'],
            'details.*.label_en' => ['required', 'string', 'max:160'],
            'details.*.label_ne' => ['nullable', 'string', 'max:160'],
            'details.*.value_en' => ['required', 'string', 'max:255'],
            'details.*.value_ne' => ['nullable', 'string', 'max:255'],
            'details.*.is_active' => ['required', 'boolean'],
        ];

        // KO is optional; only validate the inputs when Korean is active. When
        // inactive, the KO keys are absent from the validated payload, so the
        // model trait leaves any stored KO parent-field translation untouched.
        if ($this->koActive) {
            $rules['form.banner_title_ko'] = ['nullable', 'string', 'max:160'];
            $rules['form.banner_subtitle_ko'] = ['nullable', 'string', 'max:255'];
            $rules['form.intro_title_ko'] = ['nullable', 'string', 'max:160'];
            $rules['form.intro_body_ko'] = ['nullable', 'string'];
            $rules['form.form_heading_ko'] = ['nullable', 'string', 'max:160'];
            $rules['form.form_description_ko'] = ['nullable', 'string'];
            $rules['form.form_success_message_ko'] = ['nullable', 'string', 'max:255'];
            $rules['details.*.label_ko'] = ['nullable', 'string', 'max:255'];
            $rules['details.*.value_ko'] = ['nullable', 'string', 'max:255'];
        }

        return $rules;
    }

    private function attributes(): array
    {
        return [
            'form.banner_title_en' => __('cms.contact.fields.banner_title_en'),
            'details.*.label_en' => __('cms.contact.fields.details.label_en'),
            'details.*.value_en' => __('cms.contact.fields.details.value_en'),
            'bannerUpload' => __('cms.contact.fields.banner_image'),
        ];
    }

    private function syncDetails(Collection $items): void
    {
        $existing = $this->page->details()->get()->keyBy('id');
        $keepIds = [];

        foreach ($items->values() as $index => $item) {
            $payload = [
                'label_en' => $item['label_en'],
                'label_ne' => $item['label_ne'] ?? null,
                'value_en' => $item['value_en'],
                'value_ne' => $item['value_ne'] ?? null,
                'is_active' => (bool) $item['is_active'],
                'order_index' => (($index + 1) * 10),
                'updated_by' => auth('admin')->id(),
            ];

            // Only write the KO suffixes (routed into the JSON base by the model)
            // when Korean is active. When inactive, omitting them preserves any
            // existing KO translation instead of blanking it.
            if ($this->koActive) {
                $payload['label_ko'] = $item['label_ko'] ?? null;
                $payload['value_ko'] = $item['value_ko'] ?? null;
            }

            if (! empty($item['id']) && $existing->has($item['id'])) {
                $existing[$item['id']]->update($payload);
                $keepIds[] = $item['id'];

                continue;
            }

            $payload['created_by'] = auth('admin')->id();
            $record = $this->page->details()->create($payload);
            $keepIds[] = $record->id;
        }

        $this->page->details()->whereNotIn('id', $keepIds)->delete();
    }
}
