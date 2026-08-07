<?php

namespace App\Livewire\Admin\Media;

use App\Livewire\Concerns\AutoAssignsOrderIndex;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\MediaAlbum;
use App\Models\MediaItem;
use App\Models\SubOrg;
use App\Models\SubOrgSharingPolicy;
use App\Support\Media\FileUploader;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class AlbumForm extends Component
{
    use AutoAssignsOrderIndex;
    use InteractsWithToasts;
    use WithFileUploads;

    public ?MediaAlbum $mediaAlbum = null;

    public string $titleEn = '';

    public ?string $titleNe = null;

    public ?string $descriptionEn = null;

    public ?string $descriptionNe = null;

    // Layer B/C (dynamic i18n): the KO slot for the album's own title/description
    // (MediaItem captions are out of scope). Rendered/validated only when 'ko' is
    // an ACTIVE registry language (Settings::supportedLocales()); values persist
    // into the canonical `title`/`description` JSON columns and surface via the
    // `*_ko` generated columns.
    public ?string $titleKo = null;

    public ?string $descriptionKo = null;

    public bool $koActive = false;

    public string $publishStatus = 'draft';

    public bool $isFeatured = false;

    public int $orderIndex = 100;

    public ?int $coverFileId = null;

    public ?TemporaryUploadedFile $coverUpload = null;

    public ?string $coverPreview = null;

    /**
     * @var array<int,array{id:int,title_en:?string,title_ne:?string,caption_en:?string,caption_ne:?string,order_index:int,is_active:bool,image_url:?string}>
     */
    public array $items = [];

    /**
     * @var array{id:?int,title_en:?string,title_ne:?string,caption_en:?string,caption_ne:?string,order_index:int,is_active:bool}
     */
    public array $itemForm = [
        'id' => null,
        'title_en' => null,
        'title_ne' => null,
        'caption_en' => null,
        'caption_ne' => null,
        'order_index' => 100,
        'is_active' => true,
    ];

    public ?TemporaryUploadedFile $itemUpload = null;

    /**
     * Batch add (Task 16): when adding NEW items the admin may select many
     * images at once. Each selected file becomes its own MediaItem, all sharing
     * the single title/caption entered in $itemForm. Edit mode keeps the
     * single-file $itemUpload (crop-and-replace one item's image).
     *
     * @var array<int,TemporaryUploadedFile>
     */
    public array $itemUploads = [];

    public bool $showItemModal = false;

    public bool $isEditingItem = false;

    /**
     * Sub-Orgs SP1 Phase B (Task 17): per-item share-scope control, only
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
     * Sub-Orgs SP1 Phase B (Task 17): master-only guard, mirroring
     * EventForm's Phase B gate -- there are no suborg-scoped content admins
     * in Phase A/B (that's SP2), so blocking this form for a suborg-scoped
     * admin is zero-impact today (every current admin has sub_org_id ===
     * null / isMasterAdmin() true) and keeps the create/edit surface
     * consistent with NewsForm/EventForm/PressReleaseForm/ActivityForm.
     */
    public function mount(?MediaAlbum $mediaAlbum = null): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'media.manage')) {
            throw new AuthorizationException(trans('permissions.messages.media.manage'));
        }

        abort_unless($this->currentAdminIsMaster(), 403);

        // Livewire resolves `?MediaAlbum` via the IoC container, yielding a
        // fresh empty model (not null) on the create route. Use `exists` to
        // distinguish edit mode.
        if ($mediaAlbum?->exists) {
            $this->mediaAlbum = $mediaAlbum->load(['coverFile', 'items.file']);
            $this->hydrateFromAlbum($this->mediaAlbum);
        } else {
            $this->mediaAlbum = null;
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);

        $this->suborgsEnabled = Settings::isModuleEnabled('suborgs');

        if ($this->suborgsEnabled) {
            $this->isMasterAdmin = $this->currentAdminIsMaster();
            $this->shareScope = $this->mediaAlbum?->share_scope ?? $this->defaultShareScope();
            $this->shareTargets = $this->mediaAlbum?->share_targets ?? [];
        }
    }

    public function save(): mixed
    {
        $album = $this->persistAlbum(showToast: true, enforcePublishRequirements: true);

        if (! $album) {
            return null;
        }

        return $this->redirectRoute('admin.media.albums.index', [], true);
    }

    private function persistAlbum(bool $showToast = true, bool $enforcePublishRequirements = true): ?MediaAlbum
    {
        // Sub-Orgs SP1 Phase B (Task 17): mount() gates entry, but this is
        // also reachable via save()/ensureAlbumPersisted() (the latter
        // called from every item-mutating action) as separate Livewire
        // action requests that don't re-run mount() -- re-check here so a
        // suborg-scoped admin can't call an action directly (e.g. via a
        // forged Livewire request) and skip the gate.
        abort_unless($this->currentAdminIsMaster(), 403);

        $validated = $this->validate($this->albumRules());

        if ($validated['publishStatus'] === 'published' && ! PermissionHelper::adminCan(auth('admin')->user(), 'media.publish')) {
            if ($enforcePublishRequirements) {
                $this->addError('publishStatus', __('media.admin.albums.permissions.publish'));

                return null;
            }

            $validated['publishStatus'] = 'draft';
            $this->publishStatus = 'draft';
        }

        if ($enforcePublishRequirements && ! $this->canPublishWithCurrentItems($validated['publishStatus'])) {
            $this->addError('publishStatus', __('media.admin.albums.validation.publish_requires_items'));

            return null;
        }

        if (! $enforcePublishRequirements && $validated['publishStatus'] === 'published' && ! $this->canPublishWithCurrentItems('published')) {
            $validated['publishStatus'] = 'draft';
            $this->publishStatus = 'draft';
        }

        // Layer B (dynamic i18n): write the canonical `{base}` JSON maps. The
        // `{base}_en`/`{base}_ne`/`{base}_ko` columns are STORED generated
        // (read-only). KO is only collected when active; otherwise the existing
        // KO value is preserved so toggling KO off never wipes translated content.
        $titleKo = $this->koActive ? ($validated['titleKo'] ?? null) : ($this->mediaAlbum?->translations('title')['ko'] ?? null);
        $descriptionKo = $this->koActive ? ($validated['descriptionKo'] ?? null) : ($this->mediaAlbum?->translations('description')['ko'] ?? null);

        $payload = [
            'title' => ['en' => $validated['titleEn'], 'ne' => $validated['titleNe'], 'ko' => $titleKo],
            'description' => ['en' => $validated['descriptionEn'], 'ne' => $validated['descriptionNe'], 'ko' => $descriptionKo],
            'publish_status' => $validated['publishStatus'],
            'is_featured' => (bool) $validated['isFeatured'],
            'order_index' => $this->mediaAlbum?->order_index ?? $this->nextOrderIndex(MediaAlbum::class),
        ];

        if ($validated['publishStatus'] === 'published') {
            $payload['published_at'] = $this->mediaAlbum?->published_at ?? now();
        } elseif ($validated['publishStatus'] === 'archived') {
            $payload['published_at'] = null;
        }

        $authId = auth('admin')->id();

        if ($this->mediaAlbum) {
            $payload['updated_by'] = $authId;
        } else {
            $payload['created_by'] = $authId;
            $payload['updated_by'] = $authId;
        }

        if ($this->suborgsEnabled) {
            $payload['share_scope'] = $validated['shareScope'];
            $payload['share_targets'] = in_array($validated['shareScope'], [MediaAlbum::SHARE_SCOPE_MASTER_SELECTED, MediaAlbum::SHARE_SCOPE_SUBORG_SHARED], true)
                ? array_values(array_map('intval', $validated['shareTargets'] ?? []))
                : null;
        }

        $album = MediaAlbum::query()->updateOrCreate(
            ['id' => $this->mediaAlbum?->id],
            $payload
        );

        if ($this->coverUpload) {
            $file = app(FileUploader::class)->store($this->coverUpload, collection: 'media-gallery');

            if ($album->coverFile && $album->coverFile->id !== $file->id) {
                Storage::disk($album->coverFile->disk)->delete($album->coverFile->path);
                $album->coverFile->delete();
            }

            $album->forceFill(['cover_file_id' => $file->id])->save();
            $this->coverUpload = null;
        }

        $this->mediaAlbum = $album->fresh(['coverFile', 'items.file']);
        $this->hydrateFromAlbum($this->mediaAlbum);

        if ($showToast) {
            $this->toastSuccess(__('media.admin.albums.notifications.saved'));
        }

        return $this->mediaAlbum;
    }

    public function startAddItem(): void
    {
        if (! $this->ensureAlbumPersisted()) {
            return;
        }

        $this->resetItemForm();
        $this->showItemModal = true;
        $this->isEditingItem = false;
    }

    public function startEditItem(int $itemId): void
    {
        if (! $this->ensureAlbumPersisted()) {
            return;
        }

        $item = $this->mediaAlbum?->items()->with('file')->findOrFail($itemId);

        $this->itemForm = [
            'id' => $item->id,
            'title_en' => $item->title_en,
            'title_ne' => $item->title_ne,
            'caption_en' => $item->caption_en,
            'caption_ne' => $item->caption_ne,
            'order_index' => $item->order_index,
            'is_active' => (bool) $item->is_active,
        ];

        $this->itemUpload = null;
        $this->itemUploads = [];
        $this->isEditingItem = true;
        $this->showItemModal = true;
    }

    /**
     * Batch add (Task 16): drop one still-pending file from the selected batch
     * before it is persisted, so the admin can deselect a mistaken pick.
     */
    public function removeItemUpload(int $index): void
    {
        unset($this->itemUploads[$index]);
        $this->itemUploads = array_values($this->itemUploads);
    }

    public function saveItem(): void
    {
        if (! $this->ensureAlbumPersisted()) {
            return;
        }

        // Editing an existing item still replaces a single (optionally cropped)
        // image; adding new items accepts a whole batch (Task 16).
        if ($this->isEditingItem || $this->itemForm['id']) {
            $this->saveEditedItem();

            return;
        }

        $this->saveNewItems();
    }

    private function saveEditedItem(): void
    {
        $validated = $this->validate($this->itemRules(), [], [
            'itemForm.title_en' => __('media.admin.items.fields.title_en'),
            'itemForm.title_ne' => __('media.admin.items.fields.title_ne'),
            'itemForm.caption_en' => __('media.admin.items.fields.caption_en'),
            'itemForm.caption_ne' => __('media.admin.items.fields.caption_ne'),

            'itemUpload' => __('media.admin.items.fields.image'),
        ]);

        /** @var MediaAlbum $album */
        $album = $this->mediaAlbum->fresh(['items.file']);

        $item = $album->items()->with('file')->findOrFail($this->itemForm['id']);

        $item->title_en = $validated['itemForm']['title_en'];
        $item->title_ne = $validated['itemForm']['title_ne'];
        $item->caption_en = $validated['itemForm']['caption_en'];
        $item->caption_ne = $validated['itemForm']['caption_ne'];
        $item->is_active = (bool) $validated['itemForm']['is_active'];
        $item->updated_by = auth('admin')->id();

        if ($this->itemUpload) {
            $file = app(FileUploader::class)->store($this->itemUpload, collection: 'media-gallery');

            if ($item->file && $item->file->id !== $file->id) {
                Storage::disk($item->file->disk)->delete($item->file->path);
                $item->file->delete();
            }

            $item->file_id = $file->id;
        }

        if (! $item->file_id) {
            $this->addError('itemUpload', __('media.admin.items.validation.image_required'));

            return;
        }

        $item->save();

        $this->itemUpload = null;
        $this->itemForm['id'] = null;
        $this->showItemModal = false;

        $this->mediaAlbum = $album->fresh(['coverFile', 'items.file']);
        $this->hydrateFromAlbum($this->mediaAlbum);

        $this->toastSuccess(__('media.admin.items.notifications.saved'));
    }

    /**
     * Task 16: persist every image in the selected batch as its own MediaItem.
     * The one title/caption/is_active entered in $itemForm is shared across the
     * whole batch (that is the requested "one title works for many images"),
     * while order_index increments so the images keep their picked order. Each
     * file goes through the same FileUploader / media-gallery collection / public
     * disk the single-image path used, so events (MediaCache bust) and tenant
     * scoping are identical.
     */
    private function saveNewItems(): void
    {
        $validated = $this->validate($this->itemRules(), [], [
            'itemForm.title_en' => __('media.admin.items.fields.title_en'),
            'itemForm.title_ne' => __('media.admin.items.fields.title_ne'),
            'itemForm.caption_en' => __('media.admin.items.fields.caption_en'),
            'itemForm.caption_ne' => __('media.admin.items.fields.caption_ne'),

            'itemUploads' => __('media.admin.items.fields.image'),
            'itemUploads.*' => __('media.admin.items.fields.image'),
        ]);

        /** @var MediaAlbum $album */
        $album = $this->mediaAlbum->fresh(['items.file']);

        $authId = auth('admin')->id();
        $uploader = app(FileUploader::class);
        $orderIndex = $this->nextOrderIndex(MediaItem::class, 10, 'media_album_id', $album->id);
        $created = 0;

        foreach ($this->itemUploads as $upload) {
            if (! $upload instanceof TemporaryUploadedFile) {
                continue;
            }

            $file = $uploader->store($upload, collection: 'media-gallery');

            $item = new MediaItem(['media_album_id' => $album->id]);
            $item->title_en = $validated['itemForm']['title_en'];
            $item->title_ne = $validated['itemForm']['title_ne'];
            $item->caption_en = $validated['itemForm']['caption_en'];
            $item->caption_ne = $validated['itemForm']['caption_ne'];
            $item->order_index = $orderIndex;
            $item->is_active = (bool) $validated['itemForm']['is_active'];
            $item->file_id = $file->id;
            $item->created_by = $authId;
            $item->updated_by = $authId;
            $item->save();

            $orderIndex += 10;
            $created++;
        }

        if ($created === 0) {
            $this->addError('itemUploads', __('media.admin.items.validation.image_required'));

            return;
        }

        $this->itemUploads = [];
        $this->itemForm['id'] = null;
        $this->showItemModal = false;

        $this->mediaAlbum = $album->fresh(['coverFile', 'items.file']);
        $this->hydrateFromAlbum($this->mediaAlbum);

        $this->toastSuccess(trans_choice('media.admin.items.notifications.saved_many', $created, ['count' => $created]));
    }

    public function deleteItem(int $itemId): void
    {
        if (! $this->ensureAlbumPersisted()) {
            return;
        }

        $item = $this->mediaAlbum?->items()->with('file')->findOrFail($itemId);

        if ($this->mediaAlbum?->publish_status === 'published' && $item->is_active && $this->countActiveItems(excludeId: $item->id) === 0) {
            $this->toastWarning(__('media.admin.items.validation.minimum_active'));

            return;
        }

        if ($item->file) {
            Storage::disk($item->file->disk)->delete($item->file->path);
            $item->file->delete();
        }

        $item->delete();

        $this->mediaAlbum = $this->mediaAlbum->fresh(['coverFile', 'items.file']);
        $this->hydrateFromAlbum($this->mediaAlbum);

        $this->toastSuccess(__('media.admin.items.notifications.deleted'));
    }

    public function toggleItem(int $itemId): void
    {
        if (! $this->ensureAlbumPersisted()) {
            return;
        }

        $item = $this->mediaAlbum?->items()->findOrFail($itemId);

        if ($item->is_active && $this->mediaAlbum?->publish_status === 'published' && $this->countActiveItems(excludeId: $item->id) === 0) {
            $this->toastWarning(__('media.admin.items.validation.minimum_active'));

            return;
        }

        $item->forceFill([
            'is_active' => ! $item->is_active,
            'updated_by' => auth('admin')->id(),
        ])->save();

        $this->mediaAlbum = $this->mediaAlbum->fresh(['coverFile', 'items.file']);
        $this->hydrateFromAlbum($this->mediaAlbum);

        $this->toastSuccess(__('media.admin.items.notifications.toggled'));
    }

    public function updateItemOrder(int $itemId, int $orderIndex): void
    {
        if (! $this->ensureAlbumPersisted()) {
            return;
        }

        $orderIndex = max(1, min($orderIndex, 9999));

        $item = $this->mediaAlbum?->items()->findOrFail($itemId);
        $item->forceFill([
            'order_index' => $orderIndex,
            'updated_by' => auth('admin')->id(),
        ])->save();

        $this->mediaAlbum = $this->mediaAlbum->fresh(['coverFile', 'items.file']);
        $this->hydrateFromAlbum($this->mediaAlbum);
    }

    public function render(): View
    {
        return view('livewire.admin.media.album-form', [
            'isEdit' => filled($this->mediaAlbum?->id),
            'shareScopeOptions' => $this->shareScopeOptions(),
            'shareTargetOptions' => $this->suborgsEnabled
                ? SubOrg::query()->withoutGlobalScopes()->orderBy('name_en')->pluck('name_en', 'id')->all()
                : [],
        ]);
    }

    private function albumRules(): array
    {
        $rules = [
            'titleEn' => ['required', 'string', 'max:160'],
            'titleNe' => ['nullable', 'string', 'max:160'],
            'descriptionEn' => ['nullable', 'string'],
            'descriptionNe' => ['nullable', 'string'],
            'publishStatus' => ['required', Rule::in(['draft', 'published', 'archived'])],
            'isFeatured' => ['boolean'],

            'coverUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ];

        // KO is always optional (only en is required); rules exist only when the
        // language is active so an inactive KO input can never fail validation.
        if ($this->koActive) {
            $rules['titleKo'] = ['nullable', 'string', 'max:160'];
            $rules['descriptionKo'] = ['nullable', 'string'];
        }

        if ($this->suborgsEnabled) {
            $rules['shareScope'] = ['required', 'string', Rule::in(array_keys($this->shareScopeOptions()))];
            $rules['shareTargets'] = ['array'];
            $rules['shareTargets.*'] = ['integer', Rule::exists('sub_orgs', 'id')];
        }

        return $rules;
    }

    /**
     * Sub-Orgs SP1 Phase B (Task 17): the acting admin's default share_scope
     * when authoring a new item -- a master admin (no sub_org_id) defaults
     * to broadcasting everywhere; a suborg-scoped admin defaults to private
     * (not shared with siblings or master unless explicitly changed).
     * Mirrors EventForm::defaultShareScope() exactly.
     */
    protected function defaultShareScope(): string
    {
        return $this->currentAdminIsMaster() ? MediaAlbum::SHARE_SCOPE_MASTER_ALL : MediaAlbum::SHARE_SCOPE_SUBORG_PRIVATE;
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
     * admin type + the 'media_gallery' module's SubOrgSharingPolicy
     * directions. Mirrors EventForm::shareScopeOptions() exactly, swapping
     * the 'events' policy-module lookups for 'media_gallery'.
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
                MediaAlbum::SHARE_SCOPE_MASTER_ALL => __('suborgs.share_scope.options.master_all'),
                MediaAlbum::SHARE_SCOPE_MASTER_SELECTED => __('suborgs.share_scope.options.master_selected'),
                MediaAlbum::SHARE_SCOPE_MASTER_ONLY => __('suborgs.share_scope.options.master_only'),
            ];
        }

        $options = [
            MediaAlbum::SHARE_SCOPE_SUBORG_PRIVATE => __('suborgs.share_scope.options.suborg_private'),
        ];

        if (SubOrgSharingPolicy::mode('media_gallery', 'suborg_to_suborg') === 'allow') {
            $options[MediaAlbum::SHARE_SCOPE_SUBORG_SHARED] = __('suborgs.share_scope.options.suborg_shared');
        }

        if (in_array(SubOrgSharingPolicy::mode('media_gallery', 'suborg_to_master'), ['allow', 'on_approval'], true)) {
            $options[MediaAlbum::SHARE_SCOPE_SUBMITTED_UP] = __('suborgs.share_scope.options.submitted_up');
        }

        return $options;
    }

    private function itemRules(): array
    {
        $rules = [
            'itemForm.title_en' => ['nullable', 'string', 'max:160'],
            'itemForm.title_ne' => ['nullable', 'string', 'max:160'],
            'itemForm.caption_en' => ['nullable', 'string'],
            'itemForm.caption_ne' => ['nullable', 'string'],
            'itemForm.is_active' => ['boolean'],
        ];

        if ($this->isEditingItem || $this->itemForm['id']) {
            // Edit: single crop-and-replace, image optional (keep existing).
            $rules['itemUpload'] = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'];

            return $rules;
        }

        // Add: one or many images, each validated with the SAME limits the
        // single-file path used (image mime + 4 MB cap).
        $rules['itemUploads'] = ['required', 'array', 'min:1'];
        $rules['itemUploads.*'] = ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'];

        return $rules;
    }

    private function hydrateFromAlbum(MediaAlbum $album): void
    {
        $this->titleEn = $album->title_en ?? '';
        $this->titleNe = $album->title_ne;
        $this->descriptionEn = $album->description_en;
        $this->descriptionNe = $album->description_ne;
        $this->titleKo = $album->title_ko;
        $this->descriptionKo = $album->description_ko;
        $this->publishStatus = $album->publish_status ?? 'draft';
        $this->isFeatured = (bool) $album->is_featured;
        $this->orderIndex = $album->order_index ?? 100;
        $this->coverFileId = $album->cover_file_id;
        $this->coverPreview = $album->coverFile ? Storage::disk($album->coverFile->disk)->url($album->coverFile->path) : null;

        $this->items = $album->items->map(function (MediaItem $item): array {
            return [
                'id' => $item->id,
                'title_en' => $item->title_en,
                'title_ne' => $item->title_ne,
                'caption_en' => $item->caption_en,
                'caption_ne' => $item->caption_ne,
                'order_index' => $item->order_index,
                'is_active' => (bool) $item->is_active,
                'image_url' => $item->file ? Storage::disk($item->file->disk)->url($item->file->path) : null,
            ];
        })->values()->all();
    }

    private function resetItemForm(): void
    {
        $this->itemForm = [
            'id' => null,
            'title_en' => null,
            'title_ne' => null,
            'caption_en' => null,
            'caption_ne' => null,
            'order_index' => 100,
            'is_active' => true,
        ];
        $this->itemUpload = null;
        $this->itemUploads = [];
    }

    private function ensureAlbumPersisted(): bool
    {
        if ($this->mediaAlbum?->exists) {
            return true;
        }

        $album = $this->persistAlbum(showToast: false, enforcePublishRequirements: false);

        if (! $album) {
            $this->toastWarning(__('media.admin.items.validation.save_album_first'));

            return false;
        }

        return true;
    }

    private function canPublishWithCurrentItems(string $publishStatus): bool
    {
        if ($publishStatus !== 'published') {
            return true;
        }

        $activeInForm = collect($this->items)
            ->filter(function (array $item): bool {
                if (! ($item['is_active'] ?? true)) {
                    return false;
                }

                if (! empty($item['image_path'])) {
                    return true;
                }

                if (! empty($item['id'])) {
                    return true;
                }

                return ($item['upload'] ?? null) instanceof TemporaryUploadedFile;
            })
            ->count();

        if ($activeInForm > 0) {
            return true;
        }

        if (! $this->mediaAlbum?->exists) {
            return false;
        }

        return $this->mediaAlbum->items()->where('is_active', true)->exists();
    }

    private function countActiveItems(?int $excludeId = null): int
    {
        if (! $this->mediaAlbum?->exists) {
            return 0;
        }

        $query = $this->mediaAlbum->items()->where('is_active', true);

        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        return (int) $query->count();
    }
}
