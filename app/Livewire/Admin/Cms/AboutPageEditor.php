<?php

namespace App\Livewire\Admin\Cms;

use App\Livewire\Admin\Cms\Support\MediaUploads;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AboutPage;
use App\Models\AboutPageFaq;
use App\Models\AboutPageMotto;
use App\Models\AboutPageValue;
use App\Rules\ApproximateAspectRatio;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class AboutPageEditor extends Component
{
    use InteractsWithToasts;
    use MediaUploads;
    use WithFileUploads;

    public AboutPage $page;

    public array $form = [
        'banner_title_en' => '',
        'banner_title_ne' => '',
        'banner_title_ko' => null,
        'banner_subtitle_en' => null,
        'banner_subtitle_ne' => null,
        'banner_subtitle_ko' => null,
        'banner_image_path' => null,
        'story_title_en' => '',
        'story_title_ne' => '',
        'story_title_ko' => null,
        'story_body_en' => '',
        'story_body_ne' => null,
        'story_body_ko' => null,
        'story_image_path' => null,
        'story_image_alt_en' => null,
        'story_image_alt_ne' => null,
        'story_image_alt_ko' => null,
        'is_published' => true,
    ];

    /** @var array<int, array<string, mixed>> */
    public array $mottos = [];

    /** @var array<int, array<string, mixed>> */
    public array $values = [];

    /** @var array<int, array<string, mixed>> */
    public array $faqs = [];

    public ?TemporaryUploadedFile $bannerUpload = null;

    public ?TemporaryUploadedFile $storyImageUpload = null;

    /**
     * Layer B (dynamic i18n): true when `ko` is an ACTIVE registry language
     * (Settings::supportedLocales()). Gates the Korean inputs on the `mottos`
     * and `faqs` repeaters (about_page_mottoes / about_page_faqs are hybrid
     * JSON models). When false, behaviour is unchanged for en/ne-only tenants
     * and any existing KO translations are preserved on save.
     */
    public bool $koActive = false;

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.about.manage'), 403);

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);

        // Self-bootstrap the singleton row so tenants provisioned without
        // StaticPagesSeeder can still open the editor. `first() ?? create()`
        // assigns a non-null model in one expression so the typed property
        // never sees null.
        $this->page = AboutPage::query()->first()
            ?? AboutPage::query()->create([
                'banner_title_en' => 'About Us',
                'story_title_en' => 'Our Story',
                'story_body_en' => '',
                'banner_image_path' => self::PLACEHOLDER_PATH,
                'story_image_path' => self::PLACEHOLDER_PATH,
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
            'story_title_en' => $this->page->story_title_en ?? '',
            'story_title_ne' => $this->page->story_title_ne ?? '',
            'story_title_ko' => $this->page->story_title_ko,
            'story_body_en' => $this->page->story_body_en ?? '',
            'story_body_ne' => $this->page->story_body_ne,
            'story_body_ko' => $this->page->story_body_ko,
            'story_image_path' => $this->page->story_image_path,
            'story_image_alt_en' => $this->page->story_image_alt_en,
            'story_image_alt_ne' => $this->page->story_image_alt_ne,
            'story_image_alt_ko' => $this->page->story_image_alt_ko,
            'is_published' => (bool) $this->page->is_published,
        ];

        $this->mottos = $this->page->mottos()
            ->orderBy('order_index')
            ->get()
            ->map(fn (AboutPageMotto $motto) => [
                'id' => $motto->id,
                'title_en' => $motto->title_en,
                'title_ne' => $motto->title_ne,
                'title_ko' => $motto->title_ko,
                'description_en' => $motto->description_en,
                'description_ne' => $motto->description_ne,
                'description_ko' => $motto->description_ko,
                'is_active' => (bool) $motto->is_active,
            ])
            ->values()
            ->toArray();

        if (empty($this->mottos)) {
            $this->addMotto();
        }

        $this->values = $this->page->values()
            ->orderBy('order_index')
            ->get()
            ->map(fn (AboutPageValue $value) => [
                'id' => $value->id,
                'value_en' => $value->value_en,
                'value_ne' => $value->value_ne,
                'value_ko' => $value->value_ko,
                'is_active' => (bool) $value->is_active,
            ])
            ->values()
            ->toArray();

        if (empty($this->values)) {
            $this->addValue();
        }

        $this->faqs = $this->page->faqs()
            ->orderBy('order_index')
            ->get()
            ->map(fn (AboutPageFaq $faq) => [
                'id' => $faq->id,
                'question_en' => $faq->question_en,
                'question_ne' => $faq->question_ne,
                'question_ko' => $faq->question_ko,
                'answer_en' => $faq->answer_en,
                'answer_ne' => $faq->answer_ne,
                'answer_ko' => $faq->answer_ko,
                'is_active' => (bool) $faq->is_active,
            ])
            ->values()
            ->toArray();

        if (empty($this->faqs)) {
            $this->addFaq();
        }
    }

    public function addMotto(): void
    {
        $this->mottos[] = [
            'id' => null,
            'title_en' => '',
            'title_ne' => '',
            'title_ko' => '',
            'description_en' => '',
            'description_ne' => '',
            'description_ko' => '',
            'is_active' => true,
        ];
    }

    public function removeMotto(int $index): void
    {
        unset($this->mottos[$index]);
        $this->mottos = array_values($this->mottos);
    }

    public function addValue(): void
    {
        $this->values[] = [
            'id' => null,
            'value_en' => '',
            'value_ne' => '',
            'value_ko' => '',
            'is_active' => true,
        ];
    }

    public function removeValue(int $index): void
    {
        unset($this->values[$index]);
        $this->values = array_values($this->values);
    }

    public function addFaq(): void
    {
        $this->faqs[] = [
            'id' => null,
            'question_en' => '',
            'question_ne' => '',
            'question_ko' => '',
            'answer_en' => '',
            'answer_ne' => '',
            'answer_ko' => '',
            'is_active' => true,
        ];
    }

    public function removeFaq(int $index): void
    {
        unset($this->faqs[$index]);
        $this->faqs = array_values($this->faqs);
    }

    public function save(): void
    {
        $this->mottos = array_values(array_filter(
            $this->mottos,
            fn ($m) => trim($m['title_en'] ?? '') !== '' || trim($m['description_en'] ?? '') !== ''
        ));
        $this->values = array_values(array_filter(
            $this->values,
            fn ($v) => trim($v['value_en'] ?? '') !== ''
        ));
        $this->faqs = array_values(array_filter(
            $this->faqs,
            fn ($f) => trim($f['question_en'] ?? '') !== '' || trim($f['answer_en'] ?? '') !== ''
        ));

        $validated = $this->validate($this->rules(), [], $this->attributes());

        DB::transaction(function () use ($validated): void {
            $data = $validated['form'];

            if ($this->bannerUpload) {
                $data['banner_image_path'] = $this->storeBanner($this->bannerUpload);
            }

            if ($this->storyImageUpload) {
                $data['story_image_path'] = $this->storeStoryImage($this->storyImageUpload);
            }

            $data['is_published'] = (bool) $data['is_published'];
            $data['updated_by'] = auth('admin')->id();

            if (! $this->page->exists) {
                $data['created_by'] = auth('admin')->id();
                $this->page = AboutPage::query()->create($data);
            } else {
                $this->page->update($data);
            }

            $this->syncMottos(collect($validated['mottos'] ?? []));
            $this->syncValues(collect($validated['values'] ?? []));
            $this->syncFaqs(collect($validated['faqs'] ?? []));
        });

        $this->mount();
        $this->bannerUpload = null;
        $this->storyImageUpload = null;

        $this->toastSuccess(__('cms.about.saved'));
    }

    public function render(): View
    {
        return view('livewire.admin.cms.about-page-editor');
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        $rules = [
            'form.banner_title_en' => ['required', 'string', 'max:160'],
            'form.banner_title_ne' => ['nullable', 'string', 'max:160'],
            'form.banner_subtitle_en' => ['nullable', 'string', 'max:255'],
            'form.banner_subtitle_ne' => ['nullable', 'string', 'max:255'],
            'form.story_title_en' => ['required', 'string', 'max:160'],
            'form.story_title_ne' => ['nullable', 'string', 'max:160'],
            'form.story_body_en' => ['nullable', 'string'],
            'form.story_body_ne' => ['nullable', 'string'],
            'form.story_image_alt_en' => ['nullable', 'string', 'max:160'],
            'form.story_image_alt_ne' => ['nullable', 'string', 'max:160'],
            'form.is_published' => ['required', 'boolean'],
            'mottos' => ['nullable', 'array'],
            'mottos.*.title_en' => ['required', 'string', 'max:160'],
            'mottos.*.title_ne' => ['nullable', 'string', 'max:160'],
            'mottos.*.description_en' => ['required', 'string'],
            'mottos.*.description_ne' => ['nullable', 'string'],
            'mottos.*.is_active' => ['required', 'boolean'],
            'values' => ['nullable', 'array'],
            'values.*.value_en' => ['required', 'string', 'max:255'],
            'values.*.value_ne' => ['nullable', 'string', 'max:255'],
            'values.*.is_active' => ['required', 'boolean'],
            'faqs' => ['nullable', 'array'],
            'faqs.*.question_en' => ['required', 'string', 'max:255'],
            'faqs.*.question_ne' => ['nullable', 'string', 'max:255'],
            'faqs.*.answer_en' => ['required', 'string'],
            'faqs.*.answer_ne' => ['nullable', 'string'],
            'faqs.*.is_active' => ['required', 'boolean'],
            'bannerUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'storyImageUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', new ApproximateAspectRatio(1)],
        ];

        // KO is optional; only validate the inputs when Korean is active. When
        // inactive, the KO keys are absent from the validated payload, so the
        // model trait leaves any stored KO parent-field translation untouched.
        if ($this->koActive) {
            $rules['form.banner_title_ko'] = ['nullable', 'string', 'max:160'];
            $rules['form.banner_subtitle_ko'] = ['nullable', 'string', 'max:255'];
            $rules['form.story_title_ko'] = ['nullable', 'string', 'max:160'];
            $rules['form.story_body_ko'] = ['nullable', 'string'];
            $rules['form.story_image_alt_ko'] = ['nullable', 'string', 'max:160'];
            $rules['mottos.*.title_ko'] = ['nullable', 'string', 'max:160'];
            $rules['mottos.*.description_ko'] = ['nullable', 'string'];
            $rules['values.*.value_ko'] = ['nullable', 'string', 'max:255'];
            $rules['faqs.*.question_ko'] = ['nullable', 'string', 'max:255'];
            $rules['faqs.*.answer_ko'] = ['nullable', 'string'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    private function attributes(): array
    {
        return [
            'form.banner_title_en' => __('cms.about.fields.banner_title_en'),
            'form.banner_title_ne' => __('cms.about.fields.banner_title_ne'),
            'form.story_title_en' => __('cms.about.fields.story_title_en'),
            'form.story_body_en' => __('cms.about.fields.story_body_en'),
            'mottos.*.title_en' => __('cms.about.fields.mottos.title_en'),
            'mottos.*.description_en' => __('cms.about.fields.mottos.description_en'),
            'values.*.value_en' => __('cms.about.fields.values.value_en'),
            'faqs.*.question_en' => __('cms.about.fields.faqs.question_en'),
            'faqs.*.answer_en' => __('cms.about.fields.faqs.answer_en'),
            'bannerUpload' => __('cms.about.fields.banner_image'),
            'storyImageUpload' => __('cms.about.fields.story_image'),
        ];
    }

    private function syncMottos(Collection $items): void
    {
        $existing = $this->page->mottos()->get()->keyBy('id');
        $keepIds = [];

        foreach ($items->values() as $index => $item) {
            $payload = [
                'title_en' => $item['title_en'],
                'title_ne' => $item['title_ne'] ?? null,
                'description_en' => $item['description_en'],
                'description_ne' => $item['description_ne'] ?? null,
                'is_active' => (bool) $item['is_active'],
                'order_index' => (($index + 1) * 10),
                'updated_by' => auth('admin')->id(),
            ];

            // Only write the KO suffixes (routed into the JSON base by the model)
            // when Korean is active. When inactive, omitting them preserves any
            // existing KO translation instead of blanking it.
            if ($this->koActive) {
                $payload['title_ko'] = $item['title_ko'] ?? null;
                $payload['description_ko'] = $item['description_ko'] ?? null;
            }

            if (! empty($item['id']) && $existing->has($item['id'])) {
                $existing[$item['id']]->update($payload);
                $keepIds[] = $item['id'];

                continue;
            }

            $payload['created_by'] = auth('admin')->id();
            $record = $this->page->mottos()->create($payload);
            $keepIds[] = $record->id;
        }

        $this->page->mottos()->whereNotIn('id', $keepIds)->delete();
    }

    private function syncValues(Collection $items): void
    {
        $existing = $this->page->values()->get()->keyBy('id');
        $keepIds = [];

        foreach ($items->values() as $index => $item) {
            $payload = [
                'value_en' => $item['value_en'],
                'value_ne' => $item['value_ne'] ?? null,
                'is_active' => (bool) $item['is_active'],
                'order_index' => (($index + 1) * 10),
                'updated_by' => auth('admin')->id(),
            ];

            // KO merges into the canonical `value` JSON via the model trait.
            // Only when active, so an inactive KO input never wipes a stored value.
            if ($this->koActive) {
                $payload['value_ko'] = $item['value_ko'] ?? null;
            }

            if (! empty($item['id']) && $existing->has($item['id'])) {
                $existing[$item['id']]->update($payload);
                $keepIds[] = $item['id'];

                continue;
            }

            $payload['created_by'] = auth('admin')->id();
            $record = $this->page->values()->create($payload);
            $keepIds[] = $record->id;
        }

        $this->page->values()->whereNotIn('id', $keepIds)->delete();
    }

    private function syncFaqs(Collection $items): void
    {
        $existing = $this->page->faqs()->get()->keyBy('id');
        $keepIds = [];

        foreach ($items->values() as $index => $item) {
            $payload = [
                'question_en' => $item['question_en'],
                'question_ne' => $item['question_ne'] ?? null,
                'answer_en' => $item['answer_en'],
                'answer_ne' => $item['answer_ne'] ?? null,
                'is_active' => (bool) $item['is_active'],
                'order_index' => (($index + 1) * 10),
                'updated_by' => auth('admin')->id(),
            ];

            // Only write the KO suffixes (routed into the JSON base by the model)
            // when Korean is active. When inactive, omitting them preserves any
            // existing KO translation instead of blanking it.
            if ($this->koActive) {
                $payload['question_ko'] = $item['question_ko'] ?? null;
                $payload['answer_ko'] = $item['answer_ko'] ?? null;
            }

            if (! empty($item['id']) && $existing->has($item['id'])) {
                $existing[$item['id']]->update($payload);
                $keepIds[] = $item['id'];

                continue;
            }

            $payload['created_by'] = auth('admin')->id();
            $record = $this->page->faqs()->create($payload);
            $keepIds[] = $record->id;
        }

        $this->page->faqs()->whereNotIn('id', $keepIds)->delete();
    }

    private function storeBanner(TemporaryUploadedFile $upload): string
    {
        return $this->storeUpload($upload, 'static-pages/banners', $this->page->banner_image_path);
    }

    private function storeStoryImage(TemporaryUploadedFile $upload): string
    {
        return $this->storeUpload($upload, 'static-pages/about', $this->page->story_image_path);
    }
}
