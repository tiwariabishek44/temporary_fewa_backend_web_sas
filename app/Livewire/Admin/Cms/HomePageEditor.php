<?php

namespace App\Livewire\Admin\Cms;

use App\Livewire\Admin\Cms\Support\MediaUploads;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\HomePage;
use App\Models\HomePageStat;
use App\Rules\ApproximateAspectRatio;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class HomePageEditor extends Component
{
    use InteractsWithToasts;
    use MediaUploads;
    use WithFileUploads;

    public HomePage $page;

    /**
     * @var array<string, mixed>
     */
    public array $form = [
        'banner_image_path' => null,
        'banner_image_alt_en' => null,
        'banner_image_alt_ne' => null,
        'banner_mobile_image_path' => null,
        'who_title_en' => '',
        'who_title_ne' => '',
        'who_title_ko' => null,
        'who_subtitle_en' => '',
        'who_subtitle_ne' => '',
        'who_description_en' => '',
        'who_description_ne' => '',
        'who_description_ko' => null,
        'who_image_path' => null,
        'who_image_alt_en' => null,
        'who_image_alt_ne' => null,
        'vision_en' => '',
        'vision_ne' => '',
        'vision_ko' => null,
        'mission_en' => '',
        'mission_ne' => '',
        'mission_ko' => null,
        'objectives_en' => '',
        'objectives_ne' => '',
        'objectives_ko' => null,
        'president_body_en' => '',
        'president_body_ne' => null,
        'president_body_ko' => null,
        'president_photo_path' => null,
        'president_name_en' => '',
        'president_name_ne' => null,
        'president_name_ko' => null,
        'associates_title_en' => '',
        'associates_title_ne' => null,
        'associates_subtitle_en' => null,
        'associates_subtitle_ne' => null,
        'latest_news_title_en' => '',
        'latest_news_title_ne' => null,
        'latest_news_title_ko' => null,
        'latest_news_cta_en' => '',
        'latest_news_cta_ne' => null,
        'latest_news_cta_ko' => null,
        'latest_news_limit' => 3,
        'is_published' => true,
        'mobile_app_is_active' => true,
        'mobile_app_title_en' => '',
        'mobile_app_title_ne' => null,
        'mobile_app_title_ko' => null,
        'mobile_app_body_en' => '',
        'mobile_app_body_ne' => null,
        'mobile_app_body_ko' => null,
        'mobile_app_cta_label_en' => '',
        'mobile_app_cta_label_ne' => null,
        'mobile_app_cta_label_ko' => null,
        'mobile_app_cta_url' => null,
        'mobile_app_ios_url' => null,
        'mobile_app_android_url' => null,
        'mobile_app_apk_url' => null,
        'mobile_app_image_path' => null,
        'mobile_app_image_alt_en' => null,
        'mobile_app_image_alt_ne' => null,
        'mobile_app_image_alt_ko' => null,
        'mobile_app_image_2_path' => null,
        'mobile_app_image_2_alt_en' => null,
        'mobile_app_image_2_alt_ne' => null,
        'mobile_app_image_2_alt_ko' => null,
    ];

    /**
     * @var array<int, array<string, mixed>>
     */
    public array $stats = [];

    // Layer B/C (dynamic i18n): the translatable home-page bases (and the stats
    // `description`) are stored as canonical JSON; this flag gates the optional
    // KO input for every field group (only when Korean is an active language).
    // en/ne are unaffected. When KO is inactive, an existing stored KO value is
    // preserved on save (never wiped by an absent input).
    public bool $koActive = false;

    public string $activeTab = 'banners';

    protected ?string $pendingSection = null;

    public ?TemporaryUploadedFile $bannerImageUpload = null;

    public ?TemporaryUploadedFile $bannerMobileImageUpload = null;

    public ?TemporaryUploadedFile $presidentPhotoUpload = null;

    public ?TemporaryUploadedFile $mobileAppImageUpload = null;

    public ?TemporaryUploadedFile $mobileAppImage2Upload = null;

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.home.manage'), 403);

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);

        // Self-bootstrap the singleton row so tenants provisioned without
        // StaticPagesSeeder (the default — see SeedTemplate::defaultSeederList)
        // can still open the editor. `first() ?? create()` assigns a non-null
        // model in one expression so the typed property never sees null.
        $this->page = HomePage::query()
            ->with([
                'stats' => fn ($query) => $query->orderBy('order_index')->orderBy('id'),
            ])
            ->first()
            ?? HomePage::query()->create([
                'who_title_en' => 'Who We Are',
                'who_description_en' => '',
                'president_title_en' => 'President Message',
                'president_body_en' => '',
                'president_name_en' => '',
                'president_position_en' => '',
                'associates_title_en' => 'Our Associates',
                'latest_news_title_en' => 'Latest News',
                'latest_news_cta_en' => 'View more',
                'latest_news_limit' => 3,
                'mobile_app_is_active' => true,
                'mobile_app_title_en' => 'Download our mobile app',
                'mobile_app_body_en' => '',
                'mobile_app_cta_label_en' => 'Download',
                'is_published' => true,
                'created_by' => auth('admin')->id(),
                'updated_by' => auth('admin')->id(),
            ]);

        $this->hydrateFormState();
    }

    public function tabs(): array
    {
        return [
            'banners' => ['label' => __('cms.home.sections.banner')],
            'who' => ['label' => __('cms.home.sections.who_we_are')],
            'stats' => ['label' => __('cms.home.sections.stats')],
            'vision' => ['label' => __('cms.home.sections.vision')],
            'president' => ['label' => __('cms.home.sections.president_message')],
            'mobile_app' => ['label' => __('cms.home.sections.mobile_app')],
            'latest_news' => ['label' => __('cms.home.sections.latest_news')],
        ];
    }

    public function setActiveTab(string $tab): void
    {
        if (array_key_exists($tab, $this->tabs())) {
            $this->activeTab = $tab;
        }
    }

    public function addStat(): void
    {
        $this->stats[] = [
            'id' => null,
            'stat_value' => '',
            'description_en' => '',
            'description_ne' => '',
            'description_ko' => '',
            'order_index' => (count($this->stats) + 1) * 10,
            'is_active' => true,
        ];
    }

    public function removeStat(int $index): void
    {
        if (! isset($this->stats[$index])) {
            return;
        }

        unset($this->stats[$index]);
        $this->stats = array_values($this->stats);
    }

    public function saveSection(string $section): void
    {
        $this->pendingSection = $section;
        $this->save();
    }

    public function save(): void
    {
        $sections = $this->determineSectionsToPersist();
        $rules = $this->rulesForSections($sections);

        $validated = [];
        if (! empty($rules)) {
            $validated = $this->validate($rules, [], $this->attributes());
        }

        DB::transaction(function () use ($sections, $validated): void {
            $payload = $this->prepareFormPayload($sections);

            if (! empty($payload)) {
                $this->page->update($payload);
            }

            if (in_array('stats', $sections, true)) {
                $this->syncStats(collect($validated['stats'] ?? []));
            }
        });

        if (in_array('banners', $sections, true)) {
            $this->bannerImageUpload = null;
            $this->bannerMobileImageUpload = null;
        }

        if (in_array('president', $sections, true)) {
            $this->presidentPhotoUpload = null;
        }

        if (in_array('mobile_app', $sections, true)) {
            $this->mobileAppImageUpload = null;
            $this->mobileAppImage2Upload = null;
        }

        $this->page->refresh()->load(['stats']);
        $this->hydrateFormState();

        $message = count($sections) > 1
            ? __('cms.home.saved')
            : __('cms.home.saved_section', ['section' => $this->sectionLabel($sections[0] ?? null)]);

        $this->toastSuccess($message);
    }

    private function sectionLabel(?string $section): string
    {
        $tabs = $this->tabs();

        return $section && isset($tabs[$section])
            ? $tabs[$section]['label']
            : __('cms.home.heading');
    }

    private function determineSectionsToPersist(): array
    {
        $tabs = array_keys($this->tabs());
        $section = $this->pendingSection;
        $this->pendingSection = null;

        if ($section && in_array($section, $tabs, true)) {
            return [$section];
        }

        return $tabs;
    }

    private function rulesForSections(array $sections): array
    {
        $ruleSets = $this->sectionRuleSets();
        $rules = [];

        foreach ($sections as $section) {
            if (isset($ruleSets[$section])) {
                $rules = array_merge($rules, $ruleSets[$section]);
            }
        }

        return $rules;
    }

    public function rules(): array
    {
        return $this->rulesForSections(array_keys($this->tabs()));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function sectionRuleSets(): array
    {
        $ruleSets = [
            'banners' => [
                'bannerImageUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
                'bannerMobileImageUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            ],
            'who' => [
                'form.who_title_en' => ['required', 'string', 'max:255'],
                'form.who_title_ne' => ['nullable', 'string', 'max:255'],
                'form.who_description_en' => ['required', 'string', 'max:20000'],
                'form.who_description_ne' => ['nullable', 'string', 'max:20000'],
            ],
            'stats' => [
                'stats' => ['required', 'array', 'min:1'],
                'stats.*.id' => ['nullable', 'integer'],
                'stats.*.stat_value' => ['required', 'string', 'max:30'],
                'stats.*.description_en' => ['nullable', 'string', 'max:30'],
                'stats.*.description_ne' => ['nullable', 'string', 'max:30'],
                'stats.*.description_ko' => ['nullable', 'string', 'max:30'],
                'stats.*.is_active' => ['required', 'boolean'],
            ],
            'vision' => [
                'form.vision_en' => ['nullable', 'string', 'max:2000'],
                'form.vision_ne' => ['nullable', 'string', 'max:2000'],
                'form.mission_en' => ['nullable', 'string', 'max:2000'],
                'form.mission_ne' => ['nullable', 'string', 'max:2000'],
                'form.objectives_en' => ['nullable', 'string', 'max:2000'],
                'form.objectives_ne' => ['nullable', 'string', 'max:2000'],
            ],
            'president' => [
                'form.president_body_en' => ['required', 'string', 'max:2000'],
                'form.president_body_ne' => ['nullable', 'string', 'max:2000'],
                'form.president_name_en' => ['required', 'string', 'max:160'],
                'form.president_name_ne' => ['nullable', 'string', 'max:160'],
                'form.president_photo_path' => ['nullable', 'string', 'max:255'],
                'presidentPhotoUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096', new ApproximateAspectRatio(3 / 4)],
            ],
            'mobile_app' => [
                'form.mobile_app_is_active' => ['required', 'boolean'],
                'form.mobile_app_title_en' => ['required', 'string', 'max:160'],
                'form.mobile_app_title_ne' => ['nullable', 'string', 'max:160'],
                'form.mobile_app_body_en' => ['nullable', 'string', 'max:600'],
                'form.mobile_app_body_ne' => ['nullable', 'string', 'max:600'],
                'form.mobile_app_cta_label_en' => ['required', 'string', 'max:80'],
                'form.mobile_app_cta_label_ne' => ['nullable', 'string', 'max:80'],
                'form.mobile_app_cta_url' => ['nullable', 'url', 'max:500'],
                'form.mobile_app_ios_url' => ['nullable', 'url', 'max:500'],
                'form.mobile_app_android_url' => ['nullable', 'url', 'max:500'],
                'form.mobile_app_apk_url' => ['nullable', 'url', 'max:500'],
                'form.mobile_app_image_alt_en' => ['nullable', 'string', 'max:160'],
                'form.mobile_app_image_alt_ne' => ['nullable', 'string', 'max:160'],
                'form.mobile_app_image_2_alt_en' => ['nullable', 'string', 'max:160'],
                'form.mobile_app_image_2_alt_ne' => ['nullable', 'string', 'max:160'],
                'mobileAppImageUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
                'mobileAppImage2Upload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            ],
            'latest_news' => [
                'form.latest_news_title_en' => ['required', 'string', 'max:160'],
                'form.latest_news_title_ne' => ['nullable', 'string', 'max:160'],
                'form.latest_news_cta_en' => ['required', 'string', 'max:80'],
                'form.latest_news_cta_ne' => ['nullable', 'string', 'max:80'],
                'form.latest_news_limit' => ['required', 'integer', 'min:1', 'max:6'],
                'form.is_published' => ['required', 'boolean'],
            ],
        ];

        // KO is always optional (only `_en` is required). Rules exist only when
        // the language is active so an inactive KO input can never fail
        // validation. Max lengths mirror the matching `_en` rule.
        if ($this->koActive) {
            $koRuleSets = [
                'who' => [
                    'form.who_title_ko' => ['nullable', 'string', 'max:255'],
                    'form.who_description_ko' => ['nullable', 'string', 'max:20000'],
                ],
                'vision' => [
                    'form.vision_ko' => ['nullable', 'string', 'max:2000'],
                    'form.mission_ko' => ['nullable', 'string', 'max:2000'],
                    'form.objectives_ko' => ['nullable', 'string', 'max:2000'],
                ],
                'president' => [
                    'form.president_body_ko' => ['nullable', 'string', 'max:2000'],
                    'form.president_name_ko' => ['nullable', 'string', 'max:160'],
                ],
                'mobile_app' => [
                    'form.mobile_app_title_ko' => ['nullable', 'string', 'max:160'],
                    'form.mobile_app_body_ko' => ['nullable', 'string', 'max:600'],
                    'form.mobile_app_cta_label_ko' => ['nullable', 'string', 'max:80'],
                    'form.mobile_app_image_alt_ko' => ['nullable', 'string', 'max:160'],
                    'form.mobile_app_image_2_alt_ko' => ['nullable', 'string', 'max:160'],
                ],
                'latest_news' => [
                    'form.latest_news_title_ko' => ['nullable', 'string', 'max:160'],
                    'form.latest_news_cta_ko' => ['nullable', 'string', 'max:80'],
                ],
            ];

            foreach ($koRuleSets as $section => $rules) {
                $ruleSets[$section] = array_merge($ruleSets[$section], $rules);
            }
        }

        return $ruleSets;
    }

    /**
     * Translatable field-bases persisted per section. Each is written as a
     * canonical JSON base map ({en,ne,ko}); the `{base}_en/_ne/_ko` columns are
     * read-only STORED generated columns (writing them directly would error).
     *
     * @return array<string, array<int, string>>
     */
    private function translatableBasesBySection(): array
    {
        return [
            'banners' => [],
            'who' => ['who_title', 'who_description'],
            'vision' => ['vision', 'mission', 'objectives'],
            'president' => ['president_body', 'president_name'],
            'mobile_app' => [
                'mobile_app_title',
                'mobile_app_body',
                'mobile_app_cta_label',
                'mobile_app_image_alt',
                'mobile_app_image_2_alt',
            ],
            'latest_news' => ['latest_news_title', 'latest_news_cta'],
        ];
    }

    /**
     * Non-translatable (scalar) form fields persisted per section.
     *
     * @return array<string, array<int, string>>
     */
    private function scalarFormFieldsBySection(): array
    {
        return [
            'banners' => [],
            'who' => [],
            'vision' => [],
            'president' => [],
            'mobile_app' => [
                'mobile_app_is_active',
                'mobile_app_cta_url',
                'mobile_app_ios_url',
                'mobile_app_android_url',
                'mobile_app_apk_url',
            ],
            'latest_news' => ['latest_news_limit', 'is_published'],
        ];
    }

    /**
     * Build the canonical JSON base map for a translatable base from the form
     * state. KO is only collected when active; otherwise the currently stored KO
     * value is preserved so toggling KO off never wipes translated content. Null
     * locales are dropped by the trait's normaliser (matching legacy NULL
     * semantics), so a null `_ne` extracts to SQL NULL, not the string 'null'.
     *
     * @return array<string, mixed>
     */
    private function translationMapFor(string $base): array
    {
        $ko = $this->koActive
            ? ($this->form[$base.'_ko'] ?? null)
            : ($this->page->translations($base)['ko'] ?? null);

        return [
            'en' => $this->form[$base.'_en'] ?? null,
            'ne' => $this->form[$base.'_ne'] ?? null,
            'ko' => $ko,
        ];
    }

    /**
     * @param  array<int, string>  $sections
     * @return array<string, mixed>
     */
    private function prepareFormPayload(array $sections): array
    {
        $basesBySection = $this->translatableBasesBySection();
        $scalarBySection = $this->scalarFormFieldsBySection();

        $data = [];

        foreach ($sections as $section) {
            foreach ($basesBySection[$section] ?? [] as $base) {
                $data[$base] = $this->translationMapFor($base);
            }

            foreach ($scalarBySection[$section] ?? [] as $field) {
                $data[$field] = $this->form[$field] ?? null;
            }
        }

        if (array_key_exists('latest_news_limit', $data)) {
            $data['latest_news_limit'] = max(1, min(6, (int) ($data['latest_news_limit'] ?? 3)));
        }

        if (array_key_exists('is_published', $data)) {
            $data['is_published'] = (bool) $data['is_published'];
        }

        if (array_key_exists('mobile_app_is_active', $data)) {
            $data['mobile_app_is_active'] = (bool) $data['mobile_app_is_active'];
        }

        foreach (['mobile_app_cta_url', 'mobile_app_ios_url', 'mobile_app_android_url', 'mobile_app_apk_url'] as $urlKey) {
            if (array_key_exists($urlKey, $data)) {
                $url = is_string($data[$urlKey]) ? trim($data[$urlKey]) : null;
                $data[$urlKey] = ($url !== null && $url !== '') ? $url : null;
            }
        }

        if (in_array('banners', $sections, true)) {
            $data['banner_image_path'] = $this->resolveBannerImagePath();
            $data['banner_mobile_image_path'] = $this->resolveBannerMobileImagePath();
        }

        if (in_array('president', $sections, true)) {
            $data['president_photo_path'] = $this->resolvePresidentPhotoPath();
        }

        if (in_array('mobile_app', $sections, true)) {
            $imagePath = $this->resolveMobileAppImagePath();

            if (($data['mobile_app_is_active'] ?? false) && ! $imagePath) {
                throw ValidationException::withMessages([
                    'mobileAppImageUpload' => __('cms.home.validation.mobile_app_image_required'),
                ]);
            }

            $data['mobile_app_image_path'] = $imagePath;
            $data['mobile_app_image_2_path'] = $this->resolveMobileAppImage2Path();
        }

        $data['updated_by'] = auth('admin')->id();

        return $data;
    }

    private function resolveBannerImagePath(): ?string
    {
        if ($this->bannerImageUpload instanceof TemporaryUploadedFile) {
            return $this->storeUpload(
                $this->bannerImageUpload,
                'static-pages/home/banner',
                $this->page->banner_image_path
            );
        }

        return $this->page->banner_image_path;
    }

    private function resolveBannerMobileImagePath(): ?string
    {
        if ($this->bannerMobileImageUpload instanceof TemporaryUploadedFile) {
            return $this->storeUpload(
                $this->bannerMobileImageUpload,
                'static-pages/home/banner',
                $this->page->banner_mobile_image_path
            );
        }

        return $this->page->banner_mobile_image_path;
    }

    private function resolvePresidentPhotoPath(): ?string
    {
        if ($this->presidentPhotoUpload instanceof TemporaryUploadedFile) {
            return $this->storeUpload(
                $this->presidentPhotoUpload,
                'static-pages/home/president',
                $this->page->president_photo_path
            );
        }

        return $this->page->president_photo_path;
    }

    private function resolveMobileAppImagePath(): ?string
    {
        if ($this->mobileAppImageUpload instanceof TemporaryUploadedFile) {
            return $this->storeUpload(
                $this->mobileAppImageUpload,
                'static-pages/home/mobile-app',
                $this->page->mobile_app_image_path
            );
        }

        return $this->page->mobile_app_image_path;
    }

    private function resolveMobileAppImage2Path(): ?string
    {
        if ($this->mobileAppImage2Upload instanceof TemporaryUploadedFile) {
            return $this->storeUpload(
                $this->mobileAppImage2Upload,
                'static-pages/home/mobile-app',
                $this->page->mobile_app_image_2_path
            );
        }

        return $this->page->mobile_app_image_2_path;
    }

    private function hydrateFormState(): void
    {
        $this->form = [
            'banner_image_path' => $this->page->banner_image_path,
            'banner_image_alt_en' => $this->page->banner_image_alt_en,
            'banner_image_alt_ne' => $this->page->banner_image_alt_ne,
            'banner_mobile_image_path' => $this->page->banner_mobile_image_path,
            'who_title_en' => $this->page->who_title_en ?? 'Who We Are',
            'who_title_ne' => $this->page->who_title_ne ?? '',
            'who_title_ko' => $this->page->who_title_ko,
            'who_subtitle_en' => $this->page->who_subtitle_en ?? '',
            'who_subtitle_ne' => $this->page->who_subtitle_ne ?? '',
            'who_description_en' => $this->page->who_description_en ?? '',
            'who_description_ne' => $this->page->who_description_ne ?? '',
            'who_description_ko' => $this->page->who_description_ko,
            'who_image_path' => $this->page->who_image_path,
            'who_image_alt_en' => $this->page->who_image_alt_en,
            'who_image_alt_ne' => $this->page->who_image_alt_ne,
            'vision_en' => $this->page->vision_en ?? '',
            'vision_ne' => $this->page->vision_ne ?? '',
            'vision_ko' => $this->page->vision_ko,
            'mission_en' => $this->page->mission_en ?? '',
            'mission_ne' => $this->page->mission_ne ?? '',
            'mission_ko' => $this->page->mission_ko,
            'objectives_en' => $this->page->objectives_en ?? '',
            'objectives_ne' => $this->page->objectives_ne ?? '',
            'objectives_ko' => $this->page->objectives_ko,
            'president_body_en' => $this->page->president_body_en ?? '',
            'president_body_ne' => $this->page->president_body_ne ?? '',
            'president_body_ko' => $this->page->president_body_ko,
            'president_photo_path' => $this->page->president_photo_path,
            'president_name_en' => $this->page->president_name_en ?? '',
            'president_name_ne' => $this->page->president_name_ne ?? '',
            'president_name_ko' => $this->page->president_name_ko,
            'associates_title_en' => $this->page->associates_title_en ?? 'Our Associates',
            'associates_title_ne' => $this->page->associates_title_ne ?? '',
            'associates_subtitle_en' => $this->page->associates_subtitle_en ?? '',
            'associates_subtitle_ne' => $this->page->associates_subtitle_ne ?? '',
            'latest_news_title_en' => $this->page->latest_news_title_en ?? 'Latest News',
            'latest_news_title_ne' => $this->page->latest_news_title_ne ?? '',
            'latest_news_title_ko' => $this->page->latest_news_title_ko,
            'latest_news_cta_en' => $this->page->latest_news_cta_en ?? 'View more',
            'latest_news_cta_ne' => $this->page->latest_news_cta_ne ?? '',
            'latest_news_cta_ko' => $this->page->latest_news_cta_ko,
            'latest_news_limit' => $this->page->latest_news_limit ?? 3,
            'is_published' => (bool) $this->page->is_published,
            'mobile_app_is_active' => (bool) $this->page->mobile_app_is_active,
            'mobile_app_title_en' => $this->page->mobile_app_title_en ?? 'Download our mobile app',
            'mobile_app_title_ne' => $this->page->mobile_app_title_ne ?? '',
            'mobile_app_title_ko' => $this->page->mobile_app_title_ko,
            'mobile_app_body_en' => $this->page->mobile_app_body_en ?? '',
            'mobile_app_body_ne' => $this->page->mobile_app_body_ne ?? '',
            'mobile_app_body_ko' => $this->page->mobile_app_body_ko,
            'mobile_app_cta_label_en' => $this->page->mobile_app_cta_label_en ?? 'Download',
            'mobile_app_cta_label_ne' => $this->page->mobile_app_cta_label_ne ?? '',
            'mobile_app_cta_label_ko' => $this->page->mobile_app_cta_label_ko,
            'mobile_app_cta_url' => $this->page->mobile_app_cta_url,
            'mobile_app_ios_url' => $this->page->mobile_app_ios_url,
            'mobile_app_android_url' => $this->page->mobile_app_android_url,
            'mobile_app_apk_url' => $this->page->mobile_app_apk_url,
            'mobile_app_image_path' => $this->page->mobile_app_image_path,
            'mobile_app_image_alt_en' => $this->page->mobile_app_image_alt_en,
            'mobile_app_image_alt_ne' => $this->page->mobile_app_image_alt_ne,
            'mobile_app_image_alt_ko' => $this->page->mobile_app_image_alt_ko,
            'mobile_app_image_2_path' => $this->page->mobile_app_image_2_path,
            'mobile_app_image_2_alt_en' => $this->page->mobile_app_image_2_alt_en,
            'mobile_app_image_2_alt_ne' => $this->page->mobile_app_image_2_alt_ne,
            'mobile_app_image_2_alt_ko' => $this->page->mobile_app_image_2_alt_ko,
        ];

        $this->stats = $this->page->stats()
            ->orderBy('order_index')
            ->get()
            ->map(fn (HomePageStat $stat) => [
                'id' => $stat->id,
                'stat_value' => $stat->stat_value,
                'description_en' => $stat->description_en,
                'description_ne' => $stat->description_ne,
                'description_ko' => $stat->description_ko,
                'order_index' => $stat->order_index,
                'is_active' => (bool) $stat->is_active,
            ])
            ->values()
            ->toArray();

        if (empty($this->stats)) {
            $this->addStat();
        }
    }

    /**
     * @return array<string, string>
     */
    private function attributes(): array
    {
        return [
            'form.who_title_en' => __('cms.home.fields.who_title_en'),
            'form.who_description_en' => __('cms.home.fields.who_description_en'),
            'form.vision_en' => __('cms.home.fields.vision_en'),
            'form.mission_en' => __('cms.home.fields.mission_en'),
            'form.objectives_en' => __('cms.home.fields.objectives_en'),
            'form.president_title_en' => __('cms.home.fields.president_title_en'),
            'form.president_body_en' => __('cms.home.fields.president_body_en'),
            'form.president_name_en' => __('cms.home.fields.president_name_en'),
            'form.president_position_en' => __('cms.home.fields.president_position_en'),
            'form.latest_news_title_en' => __('cms.home.fields.latest_news_title_en'),
            'form.latest_news_cta_en' => __('cms.home.fields.latest_news_cta_en'),
            'form.latest_news_limit' => __('cms.home.fields.latest_news_limit'),
            'form.mobile_app_title_en' => __('cms.home.fields.mobile_app_title_en'),
            'form.mobile_app_body_en' => __('cms.home.fields.mobile_app_body_en'),
            'form.mobile_app_cta_label_en' => __('cms.home.fields.mobile_app_cta_label_en'),
            'form.mobile_app_cta_url' => __('cms.home.fields.mobile_app_cta_url'),
            'form.mobile_app_ios_url' => __('cms.home.fields.mobile_app_ios_url'),
            'form.mobile_app_android_url' => __('cms.home.fields.mobile_app_android_url'),
            'form.mobile_app_apk_url' => __('cms.home.fields.mobile_app_apk_url'),
            'form.mobile_app_is_active' => __('cms.home.fields.mobile_app_is_active'),
            'form.is_published' => __('cms.home.fields.is_published'),
            'bannerImageUpload' => __('cms.home.fields.banner_image'),
            'bannerMobileImageUpload' => __('cms.home.fields.banner_image'),
            'stats.*.stat_value' => __('cms.home.fields.stat_value'),
            'presidentPhotoUpload' => __('cms.home.fields.president_photo'),
            'mobileAppImageUpload' => __('cms.home.fields.mobile_app_image'),
            'mobileAppImage2Upload' => __('cms.home.fields.mobile_app_image_2'),
        ];
    }

    public function render(): View
    {
        return view('livewire.admin.cms.home-page-editor');
    }

    private function syncStats(Collection $items): void
    {
        $existing = $this->page->stats()->get()->keyBy('id');
        $keepIds = [];

        foreach ($items->values() as $index => $item) {
            $payload = [
                'stat_value' => $item['stat_value'],
                'description_en' => $item['description_en'] ?? null,
                'description_ne' => $item['description_ne'] ?? null,
                'order_index' => (($index + 1) * 10),
                'is_active' => (bool) ($item['is_active'] ?? true),
                'updated_by' => auth('admin')->id(),
            ];

            // KO merges into the canonical `description` JSON via the model trait.
            // Only write it when the language is active so an inactive KO input
            // never clobbers a stored value (updating en/ne alone preserves ko).
            if ($this->koActive) {
                $payload['description_ko'] = $item['description_ko'] ?? null;
            }

            if (! empty($item['id']) && $existing->has($item['id'])) {
                $existing[$item['id']]->update($payload);
                $keepIds[] = $item['id'];

                continue;
            }

            $payload['created_by'] = auth('admin')->id();
            $record = $this->page->stats()->create($payload);
            $keepIds[] = $record->id;
        }

        $this->page->stats()->whereNotIn('id', $keepIds)->each(function (HomePageStat $stat): void {
            $stat->delete();
        });
    }
}
