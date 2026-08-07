<?php

namespace App\Livewire\Admin\Cms;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Banner;
use App\Models\BannerSlot;
use App\Models\BannerSlotAssignment;
use App\Models\File;
use App\Models\SubOrg;
use App\Models\SubOrgSharingPolicy;
use App\Rules\ApproximateAspectRatio;
use App\Support\Media\FileUploader;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use App\Support\Time\KathmanduDateTime;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class AppSliderForm extends Component
{
    use InteractsWithToasts;
    use WithFileUploads;

    public ?Banner $banner = null;

    public array $form = [
        'title_en' => null,
        'title_ne' => null,
        'title_ko' => null,
        'alt_text_en' => null,
        'alt_text_ne' => null,
        'alt_text_ko' => null,
        'click_url' => null,
        'publish_status' => 'draft',
        'valid_from' => null,
        'valid_to' => null,
        'weight' => 100,
        'is_active' => true,
        'image_file_id' => null,
    ];

    // Layer B/C (dynamic i18n): rendered/validated only when 'ko' is an ACTIVE
    // registry language (Settings::supportedLocales()); the KO slots persist into
    // the canonical `title`/`alt_text` JSON columns and surface via the `*_ko`
    // generated columns. These banners feed the homepage/app-slider SDUI, so the
    // en/ne output stays byte-identical regardless of KO state.
    public bool $koActive = false;

    public ?TemporaryUploadedFile $imageUpload = null;

    public bool $isEdit = false;

    public int $slotId = 0;

    private ?BannerSlot $cachedSlot = null;

    /**
     * Sub-Orgs SP1 Phase B (Task 19a): per-item share-scope control, only
     * populated/rendered when the suborgs module is enabled -- see
     * $suborgsEnabled. Mirrors EventForm's Task 14 wiring exactly (see that
     * class's docblock for the security rationale behind #[Locked] on
     * suborgsEnabled/isMasterAdmin).
     */
    #[Locked]
    public bool $suborgsEnabled = false;

    #[Locked]
    public bool $isMasterAdmin = true;

    public string $shareScope = '';

    /**
     * @var array<int,int>
     */
    public array $shareTargets = [];

    /**
     * Sub-Orgs SP1 Phase B (Task 19a): master-only guard, mirroring
     * EventForm's Phase B gate -- there are no suborg-scoped content admins
     * in Phase A/B (that's SP2), so blocking this form for a suborg-scoped
     * admin is zero-impact today (every current admin has sub_org_id ===
     * null / isMasterAdmin() true) and keeps the create/edit surface
     * consistent with NewsForm/EventForm/DownloadForm.
     */
    public function mount(?int $banner = null): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.app-slider.manage'), 403);
        abort_unless($this->currentAdminIsMaster(), 403);

        $slotId = BannerSlot::query()->where('code', 'app_home_top')->value('id');

        if (! $slotId) {
            $slot = BannerSlot::query()->updateOrCreate(
                ['code' => 'app_home_top'],
                [
                    'name_en' => 'App Home Top',
                    'name_ne' => 'एप होम माथि',
                    'max_items' => 5,
                    'is_active' => true,
                ],
            );

            $slotId = $slot->id;
        }

        abort_if(! $slotId, 404, 'App slider slot missing.');

        $this->slotId = (int) $slotId;

        if ($banner !== null) {
            $banner = Banner::findOrFail($banner);

            abort_unless(
                $banner->assignments()->where('banner_slot_id', $this->slotId)->exists(),
                404
            );

            $this->banner = $banner->load(['image', 'assignments' => fn ($query) => $query->where('banner_slot_id', $this->slotId)]);
            $assignment = $this->banner->assignments->first();

            $this->form = [
                'title_en' => $banner->title_en,
                'title_ne' => $banner->title_ne,
                'title_ko' => $banner->title_ko,
                'alt_text_en' => $banner->alt_text_en,
                'alt_text_ne' => $banner->alt_text_ne,
                'alt_text_ko' => $banner->alt_text_ko,
                'click_url' => $banner->click_url,
                'publish_status' => $banner->publish_status,
                // Render stored UTC back as Kathmandu wall time for datetime-local inputs.
                'valid_from' => $banner->valid_from?->copy()->setTimezone(KathmanduDateTime::TIMEZONE)->format('Y-m-d\TH:i'),
                'valid_to' => $banner->valid_to?->copy()->setTimezone(KathmanduDateTime::TIMEZONE)->format('Y-m-d\TH:i'),
                'weight' => $assignment?->weight ?? 100,
                'is_active' => (bool) ($assignment?->is_active ?? true),
                'image_file_id' => $banner->image_file_id,
            ];

            $this->isEdit = true;
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);

        $this->suborgsEnabled = Settings::isModuleEnabled('suborgs');

        if ($this->suborgsEnabled) {
            $this->isMasterAdmin = $this->currentAdminIsMaster();
            $this->shareScope = $this->banner?->share_scope ?? $this->defaultShareScope();
            $this->shareTargets = $this->banner?->share_targets ?? [];
        }
    }

    public function saveDraft(): mixed
    {
        return $this->persist('draft');
    }

    public function savePublished(): mixed
    {
        return $this->persist('published');
    }

    public function saveArchived(): mixed
    {
        return $this->persist('archived');
    }

    public function getImagePreviewProperty(): ?string
    {
        if ($this->imageUpload instanceof TemporaryUploadedFile) {
            return $this->imageUpload->temporaryUrl();
        }

        if ($this->banner && $this->banner->image) {
            return Storage::disk($this->banner->image->disk)->url($this->banner->image->path);
        }

        return null;
    }

    public function render(): View
    {
        return view('livewire.admin.cms.app-slider-form', [
            'slot' => $this->slot(),
            'imagePreview' => $this->imagePreview,
            'shareScopeOptions' => $this->shareScopeOptions(),
            'shareTargetOptions' => $this->suborgsEnabled
                ? SubOrg::query()->withoutGlobalScopes()->orderBy('name_en')->pluck('name_en', 'id')->all()
                : [],
        ])->layout('layouts.dashboard', [
            'title' => $this->isEdit
                ? __('cms.app_slider.edit_title')
                : __('cms.app_slider.create_title'),
        ]);
    }

    private function persist(string $status): mixed
    {
        // mount() gates entry, but saveDraft()/savePublished()/saveArchived()
        // are separate Livewire action requests that don't re-run mount() --
        // re-check here so a suborg-scoped admin can't call the action
        // directly (e.g. via a forged Livewire request) and skip the gate.
        abort_unless($this->currentAdminIsMaster(), 403);

        $rules = $this->rules();
        $validated = $this->validate($rules, [], $this->attributes());

        if (! $this->banner && ! $this->imageUpload) {
            $this->addError('imageUpload', __('cms.app_slider.validation.image_required'));

            return null;
        }

        DB::transaction(function () use ($status, $validated): void {
            // Layer B (dynamic i18n): write the canonical `title`/`alt_text` JSON
            // maps. The `{base}_en`/`_ne`/`_ko` columns are STORED generated
            // (read-only). KO is only collected when active; otherwise the
            // existing KO value is preserved so toggling KO off never wipes it.
            $titleKo = $this->koActive ? Arr::get($validated, 'form.title_ko') : ($this->banner?->translations('title')['ko'] ?? null);
            $altTextKo = $this->koActive ? Arr::get($validated, 'form.alt_text_ko') : ($this->banner?->translations('alt_text')['ko'] ?? null);

            $payload = [
                'title' => [
                    'en' => Arr::get($validated, 'form.title_en'),
                    'ne' => Arr::get($validated, 'form.title_ne'),
                    'ko' => $titleKo,
                ],
                'alt_text' => [
                    'en' => Arr::get($validated, 'form.alt_text_en'),
                    'ne' => Arr::get($validated, 'form.alt_text_ne'),
                    'ko' => $altTextKo,
                ],
                'click_url' => Arr::get($validated, 'form.click_url'),
                'publish_status' => $status,
                'valid_from' => $this->asDateTime(Arr::get($validated, 'form.valid_from')),
                'valid_to' => $this->asDateTime(Arr::get($validated, 'form.valid_to')),
                'updated_by' => auth('admin')->id(),
            ];

            if (! $this->banner) {
                $payload['created_by'] = auth('admin')->id();
            }

            if ($status === 'published') {
                $payload['published_at'] = $this->banner?->published_at ?? now();
            } elseif ($status === 'archived') {
                $payload['published_at'] = null;
            }

            if ($this->suborgsEnabled) {
                $payload['share_scope'] = $validated['shareScope'];
                $payload['share_targets'] = in_array($validated['shareScope'], [Banner::SHARE_SCOPE_MASTER_SELECTED, Banner::SHARE_SCOPE_SUBORG_SHARED], true)
                    ? array_values(array_map('intval', $validated['shareTargets'] ?? []))
                    : null;
            }

            if ($this->imageUpload instanceof TemporaryUploadedFile) {
                /** @var File $file */
                $file = app(FileUploader::class)->store($this->imageUpload, collection: 'app-slider');
                $payload['image_file_id'] = $file->id;

                $this->cleanupPreviousImage($file->id);
                $this->form['image_file_id'] = $file->id;
                $this->imageUpload = null;
            }

            $banner = Banner::query()->updateOrCreate(
                ['id' => $this->banner?->id],
                $payload
            );

            $this->banner = $banner->load('image');

            BannerSlotAssignment::query()->updateOrCreate(
                [
                    'banner_id' => $banner->id,
                    'banner_slot_id' => $this->slotId,
                ],
                [
                    'weight' => (int) Arr::get($validated, 'form.weight', 100),
                    'order_index' => $this->banner
                        ? BannerSlotAssignment::query()
                            ->where('banner_id', $this->banner->id)
                            ->where('banner_slot_id', $this->slotId)
                            ->value('order_index') ?? 100
                        : (int) BannerSlotAssignment::query()
                            ->where('banner_slot_id', $this->slotId)
                            ->max('order_index') + 10,
                    'is_active' => (bool) Arr::get($validated, 'form.is_active', true),
                ],
            );
        });

        $messageKey = match ($status) {
            'published' => 'cms.app_slider.notifications.saved_published',
            'archived' => 'cms.app_slider.notifications.saved_archived',
            default => 'cms.app_slider.notifications.saved_draft',
        };

        $this->toastSuccess(__($messageKey));

        return $this->redirectRoute('admin.cms.pages.index', ['tab' => 'app-slider'], true);
    }

    private function rules(): array
    {
        $rules = [
            'form.title_en' => ['nullable', 'string', 'max:160'],
            'form.title_ne' => ['nullable', 'string', 'max:160'],
            'form.alt_text_en' => ['nullable', 'string', 'max:160'],
            'form.alt_text_ne' => ['nullable', 'string', 'max:160'],
            'form.click_url' => ['nullable', 'url', 'max:500'],
            'form.valid_from' => ['nullable', 'date'],
            'form.valid_to' => ['nullable', 'date', 'after_or_equal:form.valid_from'],
            'form.weight' => ['required', 'integer', 'min:1', 'max:1000'],

            'form.is_active' => ['required', 'boolean'],
            'imageUpload' => [
                'nullable',
                'required_without:form.image_file_id',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:4096',
                new ApproximateAspectRatio(16 / 9),
            ],
        ];

        // KO is always optional (only en is required, and even that is nullable
        // for banners); rules exist only when the language is active.
        if ($this->koActive) {
            $rules['form.title_ko'] = ['nullable', 'string', 'max:160'];
            $rules['form.alt_text_ko'] = ['nullable', 'string', 'max:160'];
        }

        if ($this->suborgsEnabled) {
            $rules['shareScope'] = ['required', 'string', Rule::in(array_keys($this->shareScopeOptions()))];
            $rules['shareTargets'] = ['array'];
            $rules['shareTargets.*'] = ['integer', Rule::exists('sub_orgs', 'id')];
        }

        return $rules;
    }

    private function attributes(): array
    {
        return [
            'form.title_en' => __('cms.app_slider.fields.title_en'),
            'form.title_ne' => __('cms.app_slider.fields.title_ne'),
            'form.title_ko' => __('cms.app_slider.fields.title_ko'),
            'form.alt_text_en' => __('cms.app_slider.fields.alt_text_en'),
            'form.alt_text_ne' => __('cms.app_slider.fields.alt_text_ne'),
            'form.alt_text_ko' => __('cms.app_slider.fields.alt_text_ko'),
            'form.click_url' => __('cms.app_slider.fields.click_url'),
            'form.valid_from' => __('cms.app_slider.fields.valid_from'),
            'form.valid_to' => __('cms.app_slider.fields.valid_to'),
            'form.weight' => __('cms.app_slider.fields.weight'),

            'form.is_active' => __('cms.app_slider.fields.is_active'),
            'imageUpload' => __('cms.app_slider.fields.image'),
            'shareScope' => __('suborgs.share_scope.label'),
            'shareTargets' => __('suborgs.share_scope.targets_label'),
        ];
    }

    /**
     * Sub-Orgs SP1 Phase B (Task 19a): the acting admin's default share_scope
     * when authoring a new item -- a master admin (no sub_org_id) defaults
     * to broadcasting everywhere; a suborg-scoped admin defaults to private
     * (not shared with siblings or master unless explicitly changed).
     * Mirrors EventForm::defaultShareScope() exactly.
     */
    protected function defaultShareScope(): string
    {
        return $this->currentAdminIsMaster() ? Banner::SHARE_SCOPE_MASTER_ALL : Banner::SHARE_SCOPE_SUBORG_PRIVATE;
    }

    /**
     * SECURITY: the server-authoritative master-admin check -- mirrors
     * EventForm::currentAdminIsMaster() exactly. shareScopeOptions()/
     * defaultShareScope() MUST call this instead of reading
     * $this->isMasterAdmin (only refreshed in mount()); re-derives master
     * status from auth('admin')->user() on every call so a forged Livewire
     * "syncInput" update can't self-declare master status.
     */
    protected function currentAdminIsMaster(): bool
    {
        return (bool) auth('admin')->user()?->isMasterAdmin();
    }

    /**
     * The share_scope options the CURRENT admin may choose from, gated by
     * admin type + the 'app_slider' module's SubOrgSharingPolicy directions.
     * Mirrors EventForm::shareScopeOptions() exactly, swapping the 'events'
     * policy-module lookups for 'app_slider'.
     *
     * @return array<string,string>
     */
    protected function shareScopeOptions(): array
    {
        if (! $this->suborgsEnabled) {
            return [];
        }

        if ($this->currentAdminIsMaster()) {
            return [
                Banner::SHARE_SCOPE_MASTER_ALL => __('suborgs.share_scope.options.master_all'),
                Banner::SHARE_SCOPE_MASTER_SELECTED => __('suborgs.share_scope.options.master_selected'),
                Banner::SHARE_SCOPE_MASTER_ONLY => __('suborgs.share_scope.options.master_only'),
            ];
        }

        $options = [
            Banner::SHARE_SCOPE_SUBORG_PRIVATE => __('suborgs.share_scope.options.suborg_private'),
        ];

        if (SubOrgSharingPolicy::mode('app_slider', 'suborg_to_suborg') === 'allow') {
            $options[Banner::SHARE_SCOPE_SUBORG_SHARED] = __('suborgs.share_scope.options.suborg_shared');
        }

        if (in_array(SubOrgSharingPolicy::mode('app_slider', 'suborg_to_master'), ['allow', 'on_approval'], true)) {
            $options[Banner::SHARE_SCOPE_SUBMITTED_UP] = __('suborgs.share_scope.options.submitted_up');
        }

        return $options;
    }

    private function asDateTime(?string $value): ?Carbon
    {
        // <input type="datetime-local"> sends a tz-naive Kathmandu wall
        // time. KathmanduDateTime::fromInput parses in Kathmandu and
        // converts to UTC so storage matches the admin's intent.
        return KathmanduDateTime::fromInput($value);
    }

    private function slot(): BannerSlot
    {
        if (! $this->cachedSlot) {
            $this->cachedSlot = BannerSlot::query()->findOrFail($this->slotId);
        }

        return $this->cachedSlot;
    }

    private function cleanupPreviousImage(int $newFileId): void
    {
        $previousFileId = $this->banner?->image_file_id;

        if (! $previousFileId || $previousFileId === $newFileId) {
            return;
        }

        $isReferenced = Banner::query()
            ->where('image_file_id', $previousFileId)
            ->where('id', '!=', $this->banner?->id)
            ->exists();

        if ($isReferenced) {
            return;
        }

        $file = File::query()->find($previousFileId);

        if (! $file) {
            return;
        }

        if (Storage::disk($file->disk)->exists($file->path)) {
            Storage::disk($file->disk)->delete($file->path);
        }

        $file->delete();
    }
}
