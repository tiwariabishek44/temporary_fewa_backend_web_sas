<?php

namespace App\Livewire\Admin\AdBanner;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AdBanner;
use App\Models\File;
use App\Models\SubOrg;
use App\Models\SubOrgSharingPolicy;
use App\Rules\ApproximateAspectRatio;
use App\Services\AdBanners\AdBannerUrlNormalizer;
use App\Support\Media\FileUploader;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use App\Support\Time\KathmanduDateTime;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class AdBannerManagerPage extends Component
{
    use InteractsWithToasts;
    use WithFileUploads;
    use WithPagination;

    /** Admins pick datetimes in Kathmandu local; storage is UTC. */
    private const DISPLAY_TIMEZONE = 'Asia/Kathmandu';

    protected $paginationTheme = 'tailwind';

    public string $search = '';

    public string $statusFilter = 'all';

    public bool $showForm = false;

    public ?int $editingId = null;

    public ?string $title = null;

    public string $redirectUrl = '';

    public ?string $showFrom = null;

    public ?string $showUntil = null;

    public bool $isActive = true;

    /** @var list<string> */
    public array $targetPages = [];

    public bool $showAsOverlay = false;

    public bool $showOnWeb = true;

    public bool $showOnMobile = true;

    public ?TemporaryUploadedFile $imageUpload = null;

    public ?int $existingImageFileId = null;

    /**
     * Sub-Orgs SP1 Phase B (Task 19c): per-item share-scope control, only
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
     * Sub-Orgs SP1 Phase B (Task 19c): master-only guard, mirroring
     * EventForm's Phase B gate (extended here to the whole table/manager
     * component, matching NewsTable/NoticeTable's guardMasterOnly() --
     * there are no suborg-scoped content admins in Phase A/B (that's SP2),
     * so blocking this component for a suborg-scoped admin is zero-impact
     * today (every current admin has sub_org_id === null / isMasterAdmin()
     * true).
     */
    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'ad_banner.view'), 403);
        abort_unless($this->currentAdminIsMaster(), 403);

        $this->suborgsEnabled = Settings::isModuleEnabled('suborgs');

        if ($this->suborgsEnabled) {
            $this->isMasterAdmin = $this->currentAdminIsMaster();
            $this->shareScope = $this->defaultShareScope();
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->authorizeManage();
        $this->resetForm();
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $this->authorizeManage();

        $banner = AdBanner::query()->findOrFail($id);

        $this->editingId = $banner->id;
        $this->title = $banner->title;
        $this->redirectUrl = $banner->redirect_url;
        $this->showFrom = $banner->show_from?->copy()->setTimezone(self::DISPLAY_TIMEZONE)->format('Y-m-d\TH:i');
        $this->showUntil = $banner->show_until?->copy()->setTimezone(self::DISPLAY_TIMEZONE)->format('Y-m-d\TH:i');
        $this->isActive = $banner->is_active;
        $this->targetPages = $banner->target_pages ?? [];
        $this->showAsOverlay = $banner->show_as_overlay;
        $this->showOnWeb = $banner->show_on_web;
        $this->showOnMobile = $banner->show_on_mobile;
        $this->existingImageFileId = $banner->image_file_id;
        $this->imageUpload = null;

        if ($this->suborgsEnabled) {
            $this->shareScope = $banner->share_scope ?? $this->defaultShareScope();
            $this->shareTargets = $banner->share_targets ?? [];
        }

        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
        $this->showForm = false;
    }

    public function save(): void
    {
        $this->authorizeManage();

        // mount() gates entry, but save() is a separate Livewire action
        // request that doesn't re-run mount() -- re-check here so a
        // suborg-scoped admin can't call the action directly (e.g. via a
        // forged Livewire request) and skip the gate.
        abort_unless($this->currentAdminIsMaster(), 403);

        $validated = $this->validate(
            $this->rules(),
            [],
            $this->validationAttributes()
        );

        if (! $this->editingId && ! $this->imageUpload) {
            $this->addError('imageUpload', 'Banner image is required.');

            return;
        }

        if (empty($this->targetPages) && ! $this->showAsOverlay) {
            $this->addError('targetPages', 'Pick at least one target page or enable overlay on first visit.');

            return;
        }

        $normalized = app(AdBannerUrlNormalizer::class)->normalize($this->redirectUrl);

        if ($normalized['ok'] === false) {
            $this->addError('redirectUrl', $normalized['error']);

            return;
        }

        $this->redirectUrl = $normalized['url'];

        $banner = DB::transaction(function () use ($validated): AdBanner {
            $payload = [
                'title' => $validated['title'] ?: null,
                'redirect_url' => $this->redirectUrl,
                'show_from' => $this->asDateTime($validated['showFrom'] ?? null),
                'show_until' => $this->asDateTime($validated['showUntil'] ?? null),
                'is_active' => (bool) $validated['isActive'],
                'target_pages' => array_values($this->targetPages),
                'show_as_overlay' => (bool) $this->showAsOverlay,
                'show_on_web' => (bool) $this->showOnWeb,
                'show_on_mobile' => (bool) $this->showOnMobile,
                'updated_by' => auth('admin')->id(),
            ];

            if (! $this->editingId) {
                $payload['created_by'] = auth('admin')->id();
            }

            if ($this->suborgsEnabled) {
                $payload['share_scope'] = $validated['shareScope'];
                $payload['share_targets'] = in_array($validated['shareScope'], [AdBanner::SHARE_SCOPE_MASTER_SELECTED, AdBanner::SHARE_SCOPE_SUBORG_SHARED], true)
                    ? array_values(array_map('intval', $validated['shareTargets'] ?? []))
                    : null;
            }

            if ($this->imageUpload instanceof TemporaryUploadedFile) {
                /** @var File $file */
                $file = app(FileUploader::class)->store($this->imageUpload, collection: 'ad-banner');
                $previousFileId = $this->existingImageFileId;
                $payload['image_file_id'] = $file->id;
                $this->existingImageFileId = $file->id;

                $banner = $this->editingId
                    ? tap(AdBanner::query()->findOrFail($this->editingId))->update($payload)
                    : AdBanner::query()->create($payload);

                if ($this->editingId && $previousFileId && $previousFileId !== $file->id) {
                    $this->cleanupUnusedFile($previousFileId, $banner->id);
                }
            } else {
                $banner = $this->editingId
                    ? tap(AdBanner::query()->findOrFail($this->editingId))->update($payload)
                    : AdBanner::query()->create($payload);
            }

            return $banner->fresh();
        });

        $this->editingId = $banner->id;
        $this->imageUpload = null;
        $this->showForm = false;
        $this->resetForm();
        $this->toastSuccess($banner->wasRecentlyCreated ? 'Ad banner created.' : 'Ad banner updated.');
    }

    public function delete(int $id): void
    {
        $this->authorizeManage();

        DB::transaction(function () use ($id): void {
            $banner = AdBanner::query()->with('image')->findOrFail($id);
            $previousFileId = $banner->image_file_id;
            $banner->delete();
            $this->cleanupUnusedFile($previousFileId, null);
        });

        $this->toastSuccess('Ad banner deleted.');
    }

    public function toggleActive(int $id): void
    {
        $this->authorizeManage();

        $banner = AdBanner::query()->findOrFail($id);
        $banner->update([
            'is_active' => ! $banner->is_active,
            'updated_by' => auth('admin')->id(),
        ]);

        $this->toastSuccess($banner->is_active ? 'Ad banner activated.' : 'Ad banner deactivated.');
    }

    public function render(): View
    {
        $banners = AdBanner::query()
            ->with('image')
            ->when($this->search !== '', function ($q) {
                $q->where(function ($w): void {
                    $w->where('title', 'like', '%'.$this->search.'%')
                        ->orWhere('redirect_url', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->statusFilter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->statusFilter === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderByDesc('updated_at')
            ->paginate(15);

        return view('livewire.admin.ad-banner.manager-page', [
            'banners' => $banners,
            'pages' => AdBanner::PAGES,
            'pageLabels' => [
                AdBanner::PAGE_HOME => 'Home',
                AdBanner::PAGE_MEMBERS => 'Members',
                AdBanner::PAGE_NEWS => 'News',
                AdBanner::PAGE_NOTICE => 'Notice',
                AdBanner::PAGE_EVENTS => 'Events',
            ],
            'imagePreviewUrl' => $this->resolveImagePreviewUrl(),
            'canManage' => PermissionHelper::adminCan(auth('admin')->user(), 'ad_banner.manage'),
            'shareScopeOptions' => $this->shareScopeOptions(),
            'shareTargetOptions' => $this->suborgsEnabled
                ? SubOrg::query()->withoutGlobalScopes()->orderBy('name_en')->pluck('name_en', 'id')->all()
                : [],
        ])->layout('layouts.dashboard', ['title' => 'Ad Banners']);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        $rules = [
            'title' => ['nullable', 'string', 'max:160'],
            'redirectUrl' => ['required', 'string', 'max:1024'],
            'showFrom' => ['nullable', 'date'],
            'showUntil' => ['nullable', 'date', 'after:showFrom'],
            'isActive' => ['boolean'],
            'targetPages' => ['array'],
            'targetPages.*' => [Rule::in(AdBanner::PAGES)],
            'showAsOverlay' => ['boolean'],
            'showOnWeb' => ['boolean'],
            'showOnMobile' => ['boolean'],
            'imageUpload' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
                new ApproximateAspectRatio(3 / 2),
            ],
        ];

        if ($this->suborgsEnabled) {
            $rules['shareScope'] = ['required', 'string', Rule::in(array_keys($this->shareScopeOptions()))];
            $rules['shareTargets'] = ['array'];
            $rules['shareTargets.*'] = ['integer', Rule::exists('sub_orgs', 'id')];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    private function validationAttributes(): array
    {
        return [
            'title' => 'title',
            'redirectUrl' => 'redirect URL',
            'showFrom' => 'show-from date',
            'showUntil' => 'show-until date',
            'targetPages' => 'target pages',
            'showAsOverlay' => 'overlay flag',
            'imageUpload' => 'banner image',
            'shareScope' => __('suborgs.share_scope.label'),
            'shareTargets' => __('suborgs.share_scope.targets_label'),
        ];
    }

    /**
     * Sub-Orgs SP1 Phase B (Task 19c): the acting admin's default
     * share_scope when authoring a new item. Mirrors
     * EventForm::defaultShareScope() exactly.
     */
    protected function defaultShareScope(): string
    {
        return $this->currentAdminIsMaster() ? AdBanner::SHARE_SCOPE_MASTER_ALL : AdBanner::SHARE_SCOPE_SUBORG_PRIVATE;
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
     * admin type + the 'ad_banner' module's SubOrgSharingPolicy directions.
     * Mirrors EventForm::shareScopeOptions() exactly, swapping the 'events'
     * policy-module lookups for 'ad_banner'.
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
                AdBanner::SHARE_SCOPE_MASTER_ALL => __('suborgs.share_scope.options.master_all'),
                AdBanner::SHARE_SCOPE_MASTER_SELECTED => __('suborgs.share_scope.options.master_selected'),
                AdBanner::SHARE_SCOPE_MASTER_ONLY => __('suborgs.share_scope.options.master_only'),
            ];
        }

        $options = [
            AdBanner::SHARE_SCOPE_SUBORG_PRIVATE => __('suborgs.share_scope.options.suborg_private'),
        ];

        if (SubOrgSharingPolicy::mode('ad_banner', 'suborg_to_suborg') === 'allow') {
            $options[AdBanner::SHARE_SCOPE_SUBORG_SHARED] = __('suborgs.share_scope.options.suborg_shared');
        }

        if (in_array(SubOrgSharingPolicy::mode('ad_banner', 'suborg_to_master'), ['allow', 'on_approval'], true)) {
            $options[AdBanner::SHARE_SCOPE_SUBMITTED_UP] = __('suborgs.share_scope.options.submitted_up');
        }

        return $options;
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->title = null;
        $this->redirectUrl = '';
        $this->showFrom = null;
        $this->showUntil = null;
        $this->isActive = true;
        $this->targetPages = [];
        $this->showAsOverlay = false;
        $this->showOnWeb = true;
        $this->showOnMobile = true;
        $this->imageUpload = null;
        $this->existingImageFileId = null;

        if ($this->suborgsEnabled) {
            $this->shareScope = $this->defaultShareScope();
            $this->shareTargets = [];
        }

        $this->resetErrorBag();
    }

    private function asDateTime(?string $value): ?Carbon
    {
        // <input type="datetime-local"> sends a tz-naive Kathmandu wall
        // time. KathmanduDateTime::fromInput parses it in Kathmandu and
        // converts to UTC so isLiveAt() / scopeActiveAt compare on the
        // same axis as everything else in the DB.
        return KathmanduDateTime::fromInput($value);
    }

    private function authorizeManage(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'ad_banner.manage'), 403);
    }

    private function resolveImagePreviewUrl(): ?string
    {
        if ($this->imageUpload instanceof TemporaryUploadedFile) {
            return $this->imageUpload->temporaryUrl();
        }

        if ($this->existingImageFileId) {
            $file = File::query()->find($this->existingImageFileId);

            if ($file) {
                return Storage::disk($file->disk)->url($file->path);
            }
        }

        return null;
    }

    private function cleanupUnusedFile(?int $fileId, ?int $exceptBannerId): void
    {
        if (! $fileId) {
            return;
        }

        $stillUsedQuery = AdBanner::query()->where('image_file_id', $fileId);

        if ($exceptBannerId) {
            $stillUsedQuery->where('id', '!=', $exceptBannerId);
        }

        if ($stillUsedQuery->exists()) {
            return;
        }

        $file = File::query()->find($fileId);

        if (! $file) {
            return;
        }

        if (Storage::disk($file->disk)->exists($file->path)) {
            Storage::disk($file->disk)->delete($file->path);
        }

        $file->delete();
    }
}
