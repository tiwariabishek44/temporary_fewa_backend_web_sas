<?php

namespace App\Livewire\Admin\Cms;

use App\Events\PressReleasePublished;
use App\Livewire\Concerns\GeneratesUniqueSlugs;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\File;
use App\Models\PressRelease;
use App\Models\PressReleaseAttachment;
use App\Models\PressReleaseCategory;
use App\Models\SubOrg;
use App\Models\SubOrgSharingPolicy;
use App\Support\Media\FileUploader;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class PressReleaseForm extends Component
{
    use GeneratesUniqueSlugs;
    use InteractsWithToasts;
    use WithFileUploads;

    public ?PressRelease $pressRelease = null;

    public string $titleEn = '';

    public ?string $titleNe = null;

    public ?string $summaryEn = null;

    public ?string $summaryNe = null;

    public ?string $bodyEn = null;

    public ?string $bodyNe = null;

    // Layer B/C (dynamic i18n): the third language slot. The KO inputs only
    // render + validate when 'ko' is an ACTIVE language in the registry
    // (Settings::supportedLocales()), so behaviour is unchanged for en/ne-only
    // tenants today. The values persist into the canonical `title`/`summary`/
    // `body`/`source_organization` JSON columns and surface via the `*_ko`
    // generated columns.
    public ?string $titleKo = null;

    public ?string $summaryKo = null;

    public ?string $bodyKo = null;

    public ?string $sourceOrganizationKo = null;

    public bool $koActive = false;

    public string $publishStatus = 'draft';

    public bool $isFeatured = false;

    public ?int $heroFileId = null;

    public ?string $heroPreview = null;

    public ?TemporaryUploadedFile $heroUpload = null;

    public bool $removeHero = false;

    public ?string $sourceOrganizationEn = null;

    public ?string $sourceOrganizationNe = null;

    public ?string $contactName = null;

    public ?string $contactEmail = null;

    public ?string $contactPhone = null;

    public ?int $officialDocumentFileId = null;

    public ?string $officialDocumentPreview = null;

    public ?TemporaryUploadedFile $officialDocumentUpload = null;

    public bool $removeOfficialDocument = false;

    /**
     * @var array<int,int>
     */
    public array $categoryIds = [];

    /**
     * @var array<int,array{ id:?int, file_id:?int, caption_en:?string, caption_ne:?string, order_index:int, upload:?TemporaryUploadedFile, preview_url:?string }>
     */
    public array $attachments = [];

    /**
     * @var array<int>
     */
    public array $attachmentsMarkedForRemoval = [];

    /**
     * Sub-Orgs SP1 Phase B (Task 15): per-item share-scope control, only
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
     * Sub-Orgs SP1 Phase B (Task 15): master-only guard, mirroring
     * EventForm's Phase B gate -- there are no suborg-scoped content admins
     * in Phase A/B (that's SP2), so blocking this form for a suborg-scoped
     * admin is zero-impact today (every current admin has sub_org_id ===
     * null / isMasterAdmin() true) and keeps the create/edit surface
     * consistent with NewsForm/NoticeForm/EventForm.
     */
    public function mount(PressRelease|int|null $pressRelease = null): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.press_releases.manage'), 403);
        abort_unless($this->currentAdminIsMaster(), 403);

        $resolved = null;

        if ($pressRelease instanceof PressRelease) {
            $resolved = $pressRelease->loadMissing([
                'heroMedia',
                'officialDocument',
                'attachments.file',
                'categories' => fn ($q) => $q->active()->ordered(),
            ]);
        } elseif ($pressRelease) {
            $resolved = PressRelease::query()
                ->with([
                    'heroMedia',
                    'officialDocument',
                    'attachments.file',
                    'categories' => fn ($q) => $q->active()->ordered(),
                ])
                ->findOrFail($pressRelease);
        }

        if ($resolved && $resolved->exists) {
            $this->pressRelease = $resolved;
            $this->titleEn = $resolved->title_en ?? '';
            $this->titleNe = $resolved->title_ne;
            $this->summaryEn = $resolved->summary_en;
            $this->summaryNe = $resolved->summary_ne;
            $this->bodyEn = $resolved->body_en;
            $this->bodyNe = $resolved->body_ne;
            $this->publishStatus = $resolved->publish_status;
            $this->isFeatured = (bool) $resolved->is_featured;
            $this->heroFileId = $resolved->hero_media_id;
            $this->heroPreview = $resolved->heroMedia?->url();
            $this->sourceOrganizationEn = $resolved->source_organization_en;
            $this->sourceOrganizationNe = $resolved->source_organization_ne;
            $this->titleKo = $resolved->title_ko;
            $this->summaryKo = $resolved->summary_ko;
            $this->bodyKo = $resolved->body_ko;
            $this->sourceOrganizationKo = $resolved->source_organization_ko;
            $this->contactName = $resolved->contact_name;
            $this->contactEmail = $resolved->contact_email;
            $this->contactPhone = $resolved->contact_phone;
            $this->officialDocumentFileId = $resolved->official_document_id;
            $this->officialDocumentPreview = $resolved->officialDocument?->url();
            $this->categoryIds = $resolved->categories->pluck('id')->all();
            $this->attachments = $resolved->attachments->map(function (PressReleaseAttachment $attachment): array {
                return [
                    'id' => $attachment->id,
                    'file_id' => $attachment->file_id,
                    'caption_en' => $attachment->caption_en,
                    'caption_ne' => $attachment->caption_ne,
                    'order_index' => $attachment->order_index ?? 100,
                    'upload' => null,
                    'preview_url' => $attachment->file?->url(),
                ];
            })->values()->all();
        } else {
            $this->pressRelease = null;
            $this->publishStatus = 'draft';
            $this->isFeatured = false;
            $this->attachments = [];
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);

        $this->suborgsEnabled = Settings::isModuleEnabled('suborgs');

        if ($this->suborgsEnabled) {
            $this->isMasterAdmin = $this->currentAdminIsMaster();
            $this->shareScope = $resolved?->share_scope ?? $this->defaultShareScope();
            $this->shareTargets = $resolved?->share_targets ?? [];
        }
    }

    public function addAttachment(): void
    {
        $this->attachments[] = [
            'id' => null,
            'file_id' => null,
            'caption_en' => null,
            'caption_ne' => null,
            'order_index' => 100 + (count($this->attachments) * 10),
            'upload' => null,
            'preview_url' => null,
        ];
    }

    public function removeAttachment(int $index): void
    {
        if (! isset($this->attachments[$index])) {
            return;
        }

        $attachment = $this->attachments[$index];
        if (! empty($attachment['id'])) {
            $this->attachmentsMarkedForRemoval[] = $attachment['id'];
        }

        unset($this->attachments[$index]);
        $this->attachments = array_values($this->attachments);
    }

    public function removeHeroImage(): void
    {
        $this->heroFileId = null;
        $this->heroPreview = null;
        $this->heroUpload = null;
        $this->removeHero = true;
    }

    public function removeOfficialDoc(): void
    {
        $this->officialDocumentFileId = null;
        $this->officialDocumentPreview = null;
        $this->officialDocumentUpload = null;
        $this->removeOfficialDocument = true;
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

    protected function persist(string $status): mixed
    {
        // mount() gates entry, but saveDraft()/savePublished()/saveArchived()
        // are separate Livewire action requests that don't re-run mount() --
        // re-check here so a suborg-scoped admin can't call the action
        // directly (e.g. via a forged Livewire request) and skip the gate.
        abort_unless($this->currentAdminIsMaster(), 403);

        if ($status === 'published' && ! PermissionHelper::adminCan(auth('admin')->user(), 'cms.press_releases.publish')) {
            throw ValidationException::withMessages([
                'publishStatus' => __('permissions.messages.generic', ['permission' => 'cms.press_releases.publish']),
            ]);
        }

        $validated = $this->validate($this->rules($status), [], $this->attributeLabels());

        $pressRelease = $this->pressRelease ?? new PressRelease;

        // Only notify on the first publish transition (draft/archived → published),
        // never on re-saves of an already-published press release.
        $wasPublished = $pressRelease->exists && $pressRelease->publish_status === 'published';

        // Layer B (dynamic i18n): write the canonical `{base}` JSON maps. The
        // `{base}_en`/`{base}_ne`/`{base}_ko` columns are now STORED generated
        // columns (read-only) — writing them directly would error at the DB.
        // KO is only collected when active; otherwise the existing KO value (if
        // any) is preserved so toggling KO off never wipes translated content.
        $titleKo = $this->koActive ? ($validated['titleKo'] ?? null) : ($pressRelease->translations('title')['ko'] ?? null);
        $summaryKo = $this->koActive ? ($validated['summaryKo'] ?? null) : ($pressRelease->translations('summary')['ko'] ?? null);
        $bodyKo = $this->koActive ? ($validated['bodyKo'] ?? null) : ($pressRelease->translations('body')['ko'] ?? null);
        $sourceOrganizationKo = $this->koActive ? ($validated['sourceOrganizationKo'] ?? null) : ($pressRelease->translations('source_organization')['ko'] ?? null);

        $payload = [
            'title' => ['en' => $validated['titleEn'], 'ne' => $validated['titleNe'], 'ko' => $titleKo],
            'summary' => ['en' => $validated['summaryEn'], 'ne' => $validated['summaryNe'], 'ko' => $summaryKo],
            'body' => ['en' => $validated['bodyEn'], 'ne' => $validated['bodyNe'], 'ko' => $bodyKo],
            'source_organization' => ['en' => $validated['sourceOrganizationEn'], 'ne' => $validated['sourceOrganizationNe'], 'ko' => $sourceOrganizationKo],
            'contact_name' => $validated['contactName'],
            'contact_email' => $validated['contactEmail'],
            'contact_phone' => $validated['contactPhone'],
            'publish_status' => $status,
            'is_featured' => (bool) $validated['isFeatured'],
        ];

        if ($status === 'published') {
            $payload['published_at'] = $pressRelease->published_at ?? now();
        } elseif ($status === 'archived') {
            $payload['published_at'] = null;
        }

        if (! $pressRelease->exists) {
            $payload['slug'] = $this->generateUniqueSlug($validated['titleEn'], PressRelease::class);
        }

        $authId = auth('admin')->id();

        if ($pressRelease->exists) {
            $payload['author_id'] = $pressRelease->author_id ?: $authId;
        } else {
            $payload['author_id'] = $authId;
        }

        if ($this->suborgsEnabled) {
            $payload['share_scope'] = $validated['shareScope'];
            $payload['share_targets'] = in_array($validated['shareScope'], [PressRelease::SHARE_SCOPE_MASTER_SELECTED, PressRelease::SHARE_SCOPE_SUBORG_SHARED], true)
                ? array_values(array_map('intval', $validated['shareTargets'] ?? []))
                : null;
        }

        $pressRelease->fill($payload)->save();

        if (! empty($validated['categoryIds'])) {
            $pressRelease->categories()->sync($validated['categoryIds']);
        } else {
            $pressRelease->categories()->detach();
        }

        $this->handleHero($pressRelease);
        $this->handleOfficialDocument($pressRelease);
        $this->handleAttachments($pressRelease, $validated['attachments']);

        if ($status === 'published' && ! $wasPublished) {
            PressReleasePublished::dispatch($pressRelease->fresh());
        }

        $this->toastSuccess(__('press_releases.admin.notifications.saved'));

        return $this->redirectRoute('admin.press-releases.index', ['tab' => 'press-releases'], true);
    }

    /**
     * @param  array<string, mixed>  $attachmentPayloads
     */
    protected function handleAttachments(PressRelease $pressRelease, array $attachmentPayloads): void
    {
        $keptAttachmentIds = [];

        foreach ($attachmentPayloads as $index => $payload) {
            $attachment = null;
            $existingId = $payload['id'] ?? null;

            if ($existingId) {
                $attachment = $pressRelease->attachments()->with('file')->find($existingId);
            }

            $fileId = $attachment?->file_id;

            if (($payload['upload'] ?? null) instanceof TemporaryUploadedFile) {
                $upload = $payload['upload'];
                $file = app(FileUploader::class)->store($upload, collection: 'press-release-attachments');
                $fileId = $file->id;

                if ($attachment && $attachment->file && $attachment->file->id !== $file->id) {
                    $this->deleteFile($attachment->file);
                }
            }

            if (! $fileId) {
                continue;
            }

            $data = [
                'file_id' => $fileId,
                'caption_en' => $payload['caption_en'],
                'caption_ne' => $payload['caption_ne'],
                'order_index' => $payload['order_index'] ?? (100 + $index * 10),
            ];

            if ($attachment) {
                $attachment->fill($data)->save();
            } else {
                $attachment = $pressRelease->attachments()->create($data);
            }

            $keptAttachmentIds[] = $attachment->id;
        }

        $idsToRemove = array_merge(
            $this->attachmentsMarkedForRemoval,
            $pressRelease->attachments()->whereNotIn('id', $keptAttachmentIds)->pluck('id')->all()
        );

        if (! empty($idsToRemove)) {
            $attachments = $pressRelease->attachments()->with('file')->whereIn('id', $idsToRemove)->get();
            foreach ($attachments as $attachment) {
                if ($attachment->file) {
                    $this->deleteFile($attachment->file);
                }

                $attachment->delete();
            }
        }

        $this->attachmentsMarkedForRemoval = [];
    }

    protected function handleHero(PressRelease $pressRelease): void
    {
        $existingFile = $pressRelease->heroMedia;

        if ($this->heroUpload instanceof TemporaryUploadedFile) {
            $file = app(FileUploader::class)->store($this->heroUpload, collection: 'press-release-hero');
            $pressRelease->forceFill(['hero_media_id' => $file->id])->save();
            $this->heroUpload = null;
            $this->heroFileId = $file->id;
            $this->heroPreview = $file->url();

            if ($existingFile && $existingFile->id !== $file->id) {
                $this->deleteFile($existingFile);
            }

            $existingFile = $file;
        }

        if ($this->removeHero && $existingFile) {
            $this->deleteFile($existingFile);
            $pressRelease->forceFill(['hero_media_id' => null])->save();
            $this->heroFileId = null;
            $this->heroPreview = null;
            $this->removeHero = false;
        }
    }

    protected function handleOfficialDocument(PressRelease $pressRelease): void
    {
        $existingFile = $pressRelease->officialDocument;

        if ($this->officialDocumentUpload instanceof TemporaryUploadedFile) {
            $file = app(FileUploader::class)->store($this->officialDocumentUpload, collection: 'press-release-documents');
            $pressRelease->forceFill(['official_document_id' => $file->id])->save();
            $this->officialDocumentUpload = null;
            $this->officialDocumentFileId = $file->id;
            $this->officialDocumentPreview = $file->url();

            if ($existingFile && $existingFile->id !== $file->id) {
                $this->deleteFile($existingFile);
            }

            $existingFile = $file;
        }

        if ($this->removeOfficialDocument && $existingFile) {
            $this->deleteFile($existingFile);
            $pressRelease->forceFill(['official_document_id' => null])->save();
            $this->officialDocumentFileId = null;
            $this->officialDocumentPreview = null;
            $this->removeOfficialDocument = false;
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(string $status): array
    {
        $pressReleaseId = $this->pressRelease?->id;

        $rules = [
            'titleEn' => ['required', 'string', 'max:200'],
            'titleNe' => ['nullable', 'string', 'max:200'],
            'summaryEn' => ['nullable', 'string'],
            'summaryNe' => ['nullable', 'string'],
            'bodyEn' => ['nullable', 'string'],
            'bodyNe' => ['nullable', 'string'],
            'isFeatured' => ['boolean'],
            'sourceOrganizationEn' => ['nullable', 'string', 'max:200'],
            'sourceOrganizationNe' => ['nullable', 'string', 'max:200'],
            'contactName' => ['nullable', 'string', 'max:150'],
            'contactEmail' => ['nullable', 'email', 'max:200'],
            'contactPhone' => ['nullable', 'string', 'max:50'],
            'categoryIds' => ['array'],
            'categoryIds.*' => ['integer', Rule::exists('press_release_categories', 'id')],
            'heroUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'officialDocumentUpload' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            'attachments' => ['array'],
            'attachments.*.id' => ['nullable', 'integer'],
            'attachments.*.file_id' => ['nullable', 'integer'],
            'attachments.*.caption_en' => ['nullable', 'string', 'max:255'],
            'attachments.*.caption_ne' => ['nullable', 'string', 'max:255'],
            'attachments.*.upload' => ['nullable', 'file', 'max:4096'],
        ];

        if ($status === 'published') {
            $rules['summaryEn'][0] = 'required';
            $rules['bodyEn'][0] = 'required';
        }

        // KO is always optional (only en is required); rules exist only when the
        // language is active so an inactive KO input can never fail validation.
        if ($this->koActive) {
            $rules['titleKo'] = ['nullable', 'string', 'max:200'];
            $rules['summaryKo'] = ['nullable', 'string'];
            $rules['bodyKo'] = ['nullable', 'string'];
            $rules['sourceOrganizationKo'] = ['nullable', 'string', 'max:200'];
        }

        if ($this->suborgsEnabled) {
            $rules['shareScope'] = ['required', 'string', Rule::in(array_keys($this->shareScopeOptions()))];
            $rules['shareTargets'] = ['array'];
            $rules['shareTargets.*'] = ['integer', Rule::exists('sub_orgs', 'id')];
        }

        return $rules;
    }

    /**
     * @return array<string,string>
     */
    protected function attributeLabels(): array
    {
        return [
            'titleEn' => __('press_releases.admin.fields.title_en'),
            'titleNe' => __('press_releases.admin.fields.title_ne'),

            'summaryEn' => __('press_releases.admin.fields.summary_en'),
            'summaryNe' => __('press_releases.admin.fields.summary_ne'),
            'bodyEn' => __('press_releases.admin.fields.body_en'),
            'bodyNe' => __('press_releases.admin.fields.body_ne'),
            'sourceOrganizationEn' => __('press_releases.admin.fields.source_organization_en'),
            'sourceOrganizationNe' => __('press_releases.admin.fields.source_organization_ne'),
            'titleKo' => __('press_releases.admin.fields.title_ko'),
            'summaryKo' => __('press_releases.admin.fields.summary_ko'),
            'bodyKo' => __('press_releases.admin.fields.body_ko'),
            'sourceOrganizationKo' => __('press_releases.admin.fields.source_organization_ko'),
            'contactName' => __('press_releases.admin.fields.contact_name'),
            'contactEmail' => __('press_releases.admin.fields.contact_email'),
            'contactPhone' => __('press_releases.admin.fields.contact_phone'),
            'categoryIds' => __('press_releases.admin.fields.categories'),
            'attachments.*.caption_en' => __('press_releases.admin.fields.attachment_caption_en'),
            'attachments.*.caption_ne' => __('press_releases.admin.fields.attachment_caption_ne'),
            'attachments.*.upload' => __('press_releases.admin.fields.attachment_file'),
            'shareScope' => __('suborgs.share_scope.label'),
            'shareTargets' => __('suborgs.share_scope.targets_label'),
        ];
    }

    /**
     * Sub-Orgs SP1 Phase B (Task 15): the acting admin's default share_scope
     * when authoring a new item -- a master admin (no sub_org_id) defaults
     * to broadcasting everywhere; a suborg-scoped admin defaults to private
     * (not shared with siblings or master unless explicitly changed).
     * Mirrors EventForm::defaultShareScope() exactly.
     */
    protected function defaultShareScope(): string
    {
        return $this->currentAdminIsMaster() ? PressRelease::SHARE_SCOPE_MASTER_ALL : PressRelease::SHARE_SCOPE_SUBORG_PRIVATE;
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
     * admin type + the 'press_releases' module's SubOrgSharingPolicy
     * directions. Mirrors EventForm::shareScopeOptions() exactly, swapping
     * the 'events' policy-module lookups for 'press_releases'.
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
                PressRelease::SHARE_SCOPE_MASTER_ALL => __('suborgs.share_scope.options.master_all'),
                PressRelease::SHARE_SCOPE_MASTER_SELECTED => __('suborgs.share_scope.options.master_selected'),
                PressRelease::SHARE_SCOPE_MASTER_ONLY => __('suborgs.share_scope.options.master_only'),
            ];
        }

        $options = [
            PressRelease::SHARE_SCOPE_SUBORG_PRIVATE => __('suborgs.share_scope.options.suborg_private'),
        ];

        if (SubOrgSharingPolicy::mode('press_releases', 'suborg_to_suborg') === 'allow') {
            $options[PressRelease::SHARE_SCOPE_SUBORG_SHARED] = __('suborgs.share_scope.options.suborg_shared');
        }

        if (in_array(SubOrgSharingPolicy::mode('press_releases', 'suborg_to_master'), ['allow', 'on_approval'], true)) {
            $options[PressRelease::SHARE_SCOPE_SUBMITTED_UP] = __('suborgs.share_scope.options.submitted_up');
        }

        return $options;
    }

    public function render(): View
    {
        return view('livewire.admin.cms.press-release-form', [
            'isEdit' => $this->pressRelease !== null,
            'categoryOptions' => PressReleaseCategory::query()->ordered()->get(),
            'manageCategoriesUrl' => route('admin.press-releases.index', ['tab' => 'categories']),
            'shareScopeOptions' => $this->shareScopeOptions(),
            'shareTargetOptions' => $this->suborgsEnabled
                ? SubOrg::query()->withoutGlobalScopes()->orderBy('name_en')->pluck('name_en', 'id')->all()
                : [],
        ])->layout('layouts.dashboard', [
            'title' => $this->pressRelease
                ? __('press_releases.admin.edit_title', ['title' => $this->pressRelease->title_en])
                : __('press_releases.admin.create_title'),
        ]);
    }

    protected function deleteFile(File $file): void
    {
        Storage::disk($file->disk)->delete($file->path);
        $file->delete();
    }
}
