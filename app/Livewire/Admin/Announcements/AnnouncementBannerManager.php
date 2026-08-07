<?php

namespace App\Livewire\Admin\Announcements;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AnnouncementBanner;
use App\Models\File;
use App\Models\SubOrg;
use App\Models\SubOrgSharingPolicy;
use App\Support\Media\FileUploader;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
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

class AnnouncementBannerManager extends Component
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

    public string $title = '';

    public string $linkUrl = '';

    public ?string $startsAt = null;

    public ?string $endsAt = null;

    public bool $isActive = true;

    public int $displayOrder = 0;

    public ?TemporaryUploadedFile $imageUpload = null;

    public ?TemporaryUploadedFile $pdfUpload = null;

    public ?int $existingImageFileId = null;

    public ?int $existingPdfFileId = null;

    /**
     * Sub-Orgs SP1 Phase B (Task 19b): per-item share-scope control, only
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
     * Sub-Orgs SP1 Phase B (Task 19b): master-only guard, mirroring
     * EventForm's Phase B gate (extended here to the whole table/manager
     * component, matching NewsTable/NoticeTable's guardMasterOnly() --
     * there are no suborg-scoped content admins in Phase A/B (that's SP2),
     * so blocking this component for a suborg-scoped admin is zero-impact
     * today (every current admin has sub_org_id === null / isMasterAdmin()
     * true).
     */
    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'announcement_banner.view'), 403);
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

        $banner = AnnouncementBanner::query()->findOrFail($id);

        $this->editingId = $banner->id;
        $this->title = $banner->title;
        $this->linkUrl = $banner->link_url ?? '';
        $this->startsAt = $banner->starts_at?->copy()->setTimezone(self::DISPLAY_TIMEZONE)->format('Y-m-d\TH:i');
        $this->endsAt = $banner->ends_at?->copy()->setTimezone(self::DISPLAY_TIMEZONE)->format('Y-m-d\TH:i');
        $this->isActive = $banner->is_active;
        $this->displayOrder = $banner->display_order;
        $this->existingImageFileId = $banner->image_file_id;
        $this->existingPdfFileId = $banner->pdf_file_id;
        $this->imageUpload = null;
        $this->pdfUpload = null;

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

        $validated = $this->validate($this->rules(), [], $this->validationAttributes());

        if (! $this->editingId && ! $this->imageUpload && ! $this->pdfUpload) {
            $this->addError('imageUpload', 'At least one of image or PDF is required.');

            return;
        }

        $banner = DB::transaction(function () use ($validated): AnnouncementBanner {
            $payload = [
                'title' => $validated['title'],
                'link_url' => $validated['linkUrl'] ?: null,
                'starts_at' => $this->asDateTime($validated['startsAt'] ?? null),
                'ends_at' => $this->asDateTime($validated['endsAt'] ?? null),
                'is_active' => (bool) $validated['isActive'],
                'display_order' => (int) $validated['displayOrder'],
                'updated_by' => auth('admin')->id(),
            ];

            if (! $this->editingId) {
                $payload['created_by'] = auth('admin')->id();
            }

            if ($this->suborgsEnabled) {
                $payload['share_scope'] = $validated['shareScope'];
                $payload['share_targets'] = in_array($validated['shareScope'], [AnnouncementBanner::SHARE_SCOPE_MASTER_SELECTED, AnnouncementBanner::SHARE_SCOPE_SUBORG_SHARED], true)
                    ? array_values(array_map('intval', $validated['shareTargets'] ?? []))
                    : null;
            }

            // Handle image upload
            if ($this->imageUpload instanceof TemporaryUploadedFile) {
                /** @var File $imageFile */
                $imageFile = app(FileUploader::class)->store($this->imageUpload, collection: 'announcement-banners');
                $previousImageId = $this->existingImageFileId;
                $payload['image_file_id'] = $imageFile->id;
                $this->existingImageFileId = $imageFile->id;
            }

            // Handle PDF upload
            if ($this->pdfUpload instanceof TemporaryUploadedFile) {
                /** @var File $pdfFile */
                $pdfFile = app(FileUploader::class)->store($this->pdfUpload, collection: 'announcement-banners');
                $previousPdfId = $this->existingPdfFileId;
                $payload['pdf_file_id'] = $pdfFile->id;
                $this->existingPdfFileId = $pdfFile->id;
            }

            $banner = $this->editingId
                ? tap(AnnouncementBanner::query()->findOrFail($this->editingId))->update($payload)
                : AnnouncementBanner::query()->create($payload);

            // Clean up old image file if replaced
            if (isset($previousImageId) && $previousImageId && $previousImageId !== $this->existingImageFileId) {
                $this->cleanupFile($previousImageId, 'image_file_id', $banner->id);
            }

            // Clean up old PDF file if replaced
            if (isset($previousPdfId) && $previousPdfId && $previousPdfId !== $this->existingPdfFileId) {
                $this->cleanupFile($previousPdfId, 'pdf_file_id', $banner->id);
            }

            return $banner->fresh();
        });

        $this->editingId = $banner->id;
        $this->imageUpload = null;
        $this->pdfUpload = null;
        $this->showForm = false;
        $this->resetForm();
        $this->toastSuccess($banner->wasRecentlyCreated ? 'Announcement created.' : 'Announcement updated.');
    }

    public function delete(int $id): void
    {
        $this->authorizeManage();

        DB::transaction(function () use ($id): void {
            $banner = AnnouncementBanner::query()->with(['image', 'pdf'])->findOrFail($id);
            $imageId = $banner->image_file_id;
            $pdfId = $banner->pdf_file_id;
            $banner->delete();
            $this->cleanupFile($imageId, 'image_file_id', null);
            $this->cleanupFile($pdfId, 'pdf_file_id', null);
        });

        $this->toastSuccess('Announcement deleted.');
    }

    public function toggleActive(int $id): void
    {
        $this->authorizeManage();

        $banner = AnnouncementBanner::query()->findOrFail($id);
        $banner->update([
            'is_active' => ! $banner->is_active,
            'updated_by' => auth('admin')->id(),
        ]);

        $this->toastSuccess($banner->is_active ? 'Announcement activated.' : 'Announcement deactivated.');
    }

    public function render(): View
    {
        $banners = AnnouncementBanner::query()
            ->with(['image', 'pdf'])
            ->when($this->search !== '', function ($q): void {
                $q->where('title', 'like', '%'.$this->search.'%');
            })
            ->when($this->statusFilter === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->statusFilter === 'inactive', fn ($q) => $q->where('is_active', false))
            ->orderBy('display_order')
            ->orderByDesc('updated_at')
            ->paginate(20);

        return view('livewire.admin.announcements.manager', [
            'banners' => $banners,
            'imagePreviewUrl' => $this->resolvePreviewUrl($this->imageUpload, $this->existingImageFileId),
            'pdfPreviewUrl' => $this->resolvePreviewUrl($this->pdfUpload, $this->existingPdfFileId),
            'canManage' => PermissionHelper::adminCan(auth('admin')->user(), 'announcement_banner.manage'),
            'shareScopeOptions' => $this->shareScopeOptions(),
            'shareTargetOptions' => $this->suborgsEnabled
                ? SubOrg::query()->withoutGlobalScopes()->orderBy('name_en')->pluck('name_en', 'id')->all()
                : [],
        ])->layout('layouts.dashboard', ['title' => 'Announcement Banners']);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        $rules = [
            'title' => ['required', 'string', 'max:200'],
            'linkUrl' => ['nullable', 'url', 'max:1024'],
            'startsAt' => ['nullable', 'date'],
            'endsAt' => ['nullable', 'date', 'after_or_equal:startsAt'],
            'isActive' => ['boolean'],
            'displayOrder' => ['required', 'integer', 'min:0'],
            'imageUpload' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
            'pdfUpload' => [
                'nullable',
                'file',
                'mimes:pdf',
                'max:20480',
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
            'linkUrl' => 'link URL',
            'startsAt' => 'start date',
            'endsAt' => 'end date',
            'displayOrder' => 'display order',
            'imageUpload' => 'image',
            'pdfUpload' => 'PDF',
            'shareScope' => __('suborgs.share_scope.label'),
            'shareTargets' => __('suborgs.share_scope.targets_label'),
        ];
    }

    /**
     * Sub-Orgs SP1 Phase B (Task 19b): the acting admin's default
     * share_scope when authoring a new item. Mirrors
     * EventForm::defaultShareScope() exactly.
     */
    protected function defaultShareScope(): string
    {
        return $this->currentAdminIsMaster() ? AnnouncementBanner::SHARE_SCOPE_MASTER_ALL : AnnouncementBanner::SHARE_SCOPE_SUBORG_PRIVATE;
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
     * admin type + the 'announcement_banner' module's SubOrgSharingPolicy
     * directions. Mirrors EventForm::shareScopeOptions() exactly, swapping
     * the 'events' policy-module lookups for 'announcement_banner'.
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
                AnnouncementBanner::SHARE_SCOPE_MASTER_ALL => __('suborgs.share_scope.options.master_all'),
                AnnouncementBanner::SHARE_SCOPE_MASTER_SELECTED => __('suborgs.share_scope.options.master_selected'),
                AnnouncementBanner::SHARE_SCOPE_MASTER_ONLY => __('suborgs.share_scope.options.master_only'),
            ];
        }

        $options = [
            AnnouncementBanner::SHARE_SCOPE_SUBORG_PRIVATE => __('suborgs.share_scope.options.suborg_private'),
        ];

        if (SubOrgSharingPolicy::mode('announcement_banner', 'suborg_to_suborg') === 'allow') {
            $options[AnnouncementBanner::SHARE_SCOPE_SUBORG_SHARED] = __('suborgs.share_scope.options.suborg_shared');
        }

        if (in_array(SubOrgSharingPolicy::mode('announcement_banner', 'suborg_to_master'), ['allow', 'on_approval'], true)) {
            $options[AnnouncementBanner::SHARE_SCOPE_SUBMITTED_UP] = __('suborgs.share_scope.options.submitted_up');
        }

        return $options;
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->title = '';
        $this->linkUrl = '';
        $this->startsAt = null;
        $this->endsAt = null;
        $this->isActive = true;
        $this->displayOrder = 0;
        $this->imageUpload = null;
        $this->pdfUpload = null;

        if ($this->suborgsEnabled) {
            $this->shareScope = $this->defaultShareScope();
            $this->shareTargets = [];
        }

        $this->existingImageFileId = null;
        $this->existingPdfFileId = null;
        $this->resetErrorBag();
    }

    private function asDateTime(?string $value): ?Carbon
    {
        if (! $value) {
            return null;
        }

        // <input type="datetime-local"> sends a tz-naive string like
        // "2026-05-11T17:18". The app runs in UTC, so a plain
        // Carbon::parse would treat that as UTC — but the admin picked
        // the time in Kathmandu local. Parse in Kathmandu, then store
        // as UTC so scopeLive() compares on the same axis.
        return Carbon::parse($value, self::DISPLAY_TIMEZONE)->setSeconds(0)->utc();
    }

    private function authorizeManage(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'announcement_banner.manage'), 403);
    }

    private function resolvePreviewUrl(
        ?TemporaryUploadedFile $upload,
        ?int $existingFileId
    ): ?string {
        if ($upload instanceof TemporaryUploadedFile) {
            return $upload->temporaryUrl();
        }

        if ($existingFileId) {
            $file = File::query()->find($existingFileId);

            if ($file) {
                return Storage::disk($file->disk)->url($file->path);
            }
        }

        return null;
    }

    private function cleanupFile(?int $fileId, string $column, ?int $exceptBannerId): void
    {
        if (! $fileId) {
            return;
        }

        $stillUsed = AnnouncementBanner::query()->where($column, $fileId);

        if ($exceptBannerId) {
            $stillUsed->where('id', '!=', $exceptBannerId);
        }

        if ($stillUsed->exists()) {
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
