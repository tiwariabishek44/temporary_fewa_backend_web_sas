<?php

namespace App\Livewire\Admin\Cms;

use App\Events\NewsPublished;
use App\Livewire\Concerns\GeneratesUniqueSlugs;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\File;
use App\Models\News;
use App\Models\NewsAttachment;
use App\Models\NewsCategory;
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

class NewsForm extends Component
{
    use GeneratesUniqueSlugs;
    use InteractsWithToasts;
    use WithFileUploads;

    public ?News $news = null;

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
    // `body` JSON columns and surface via the `*_ko` generated columns.
    public ?string $titleKo = null;

    public ?string $summaryKo = null;

    public ?string $bodyKo = null;

    public bool $koActive = false;

    public string $publishStatus = 'draft';

    public bool $isFeatured = false;

    public ?int $heroFileId = null;

    public ?string $heroPreview = null;

    public ?TemporaryUploadedFile $heroUpload = null;

    public bool $removeHero = false;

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
     * Sub-Orgs SP1 Phase A (Task 11): per-item share-scope control, only
     * populated/rendered when the suborgs module is enabled -- see
     * $suborgsEnabled. Plain top-level properties (not nested in an array)
     * so <x-admin.suborg-share-scope> binds to them directly via
     * wire:model="shareScope" / wire:model="shareTargets".
     *
     * SECURITY (fix wave, pre-merge): both are #[Locked] so Livewire rejects
     * any client-forged "syncInput" update targeting them -- without this, a
     * suborg-scoped admin could POST isMasterAdmin=true in the same request
     * as shareScope=master_all and pass shareScopeOptions()'s Rule::in()
     * check (see currentAdminIsMaster() below for the actual validation
     * fix -- Locked is defense-in-depth, not the primary control).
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
     * Sub-Orgs SP1 Phase A (fix wave): master-only guard, mirroring
     * NewsTable::guardMasterOnly() -- there are no suborg-scoped content
     * admins in Phase A (that's SP2), so blocking this form for a
     * suborg-scoped admin is zero-impact today (every current admin has
     * sub_org_id === null / isMasterAdmin() true) and keeps the create/edit
     * surface consistent with the master-only-gated NewsTable list screen.
     */
    public function mount(News|int|null $news = null): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.news.manage'), 403);
        abort_unless($this->currentAdminIsMaster(), 403);

        $resolvedNews = null;

        if ($news instanceof News) {
            $resolvedNews = $news->loadMissing([
                'heroMedia',
                'attachments.file',
                'categories' => fn ($q) => $q->active()->ordered(),
            ]);
        } elseif ($news) {
            $resolvedNews = News::query()
                ->with([
                    'heroMedia',
                    'attachments.file',
                    'categories' => fn ($q) => $q->active()->ordered(),
                ])
                ->findOrFail($news);
        }

        if ($resolvedNews && $resolvedNews->exists) {
            $this->news = $resolvedNews;
            $this->titleEn = $resolvedNews->title_en ?? '';
            $this->titleNe = $resolvedNews->title_ne;
            $this->summaryEn = $resolvedNews->summary_en;
            $this->summaryNe = $resolvedNews->summary_ne;
            $this->bodyEn = $resolvedNews->body_en;
            $this->bodyNe = $resolvedNews->body_ne;
            $this->titleKo = $resolvedNews->title_ko;
            $this->summaryKo = $resolvedNews->summary_ko;
            $this->bodyKo = $resolvedNews->body_ko;
            $this->publishStatus = $resolvedNews->publish_status;
            $this->isFeatured = (bool) $resolvedNews->is_featured;
            $this->heroFileId = $resolvedNews->hero_media_id;
            $this->heroPreview = $resolvedNews->heroMedia?->url();
            $this->categoryIds = $resolvedNews->categories->pluck('id')->all();
            $this->attachments = $resolvedNews->attachments->map(function (NewsAttachment $attachment): array {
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
            $this->news = null;
            $this->publishStatus = 'draft';
            $this->isFeatured = false;
            $this->attachments = [];
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);

        $this->suborgsEnabled = Settings::isModuleEnabled('suborgs');

        if ($this->suborgsEnabled) {
            $this->isMasterAdmin = $this->currentAdminIsMaster();
            $this->shareScope = $resolvedNews?->share_scope ?? $this->defaultShareScope();
            $this->shareTargets = $resolvedNews?->share_targets ?? [];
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

        if ($status === 'published' && ! PermissionHelper::adminCan(auth('admin')->user(), 'cms.news.publish')) {
            throw ValidationException::withMessages([
                'publishStatus' => __('permissions.messages.generic', ['permission' => 'cms.news.publish']),
            ]);
        }

        $validated = $this->validate($this->rules($status), [], $this->attributeLabels());

        $news = $this->news ?? new News;

        // Only notify on the first publish transition (draft/archived → published),
        // never on re-saves of an already-published article.
        $wasPublished = $news->exists && $news->publish_status === 'published';

        // Layer B (dynamic i18n): write the canonical `{base}` JSON maps. The
        // `{base}_en`/`{base}_ne`/`{base}_ko` columns are now STORED generated
        // columns (read-only) — writing them directly would error at the DB.
        // KO is only collected when active; otherwise the existing KO value (if
        // any) is preserved so toggling KO off never wipes translated content.
        $titleKo = $this->koActive ? ($validated['titleKo'] ?? null) : ($news->translations('title')['ko'] ?? null);
        $summaryKo = $this->koActive ? ($validated['summaryKo'] ?? null) : ($news->translations('summary')['ko'] ?? null);
        $bodyKo = $this->koActive ? ($validated['bodyKo'] ?? null) : ($news->translations('body')['ko'] ?? null);

        $payload = [
            'title' => ['en' => $validated['titleEn'], 'ne' => $validated['titleNe'], 'ko' => $titleKo],
            'summary' => ['en' => $validated['summaryEn'], 'ne' => $validated['summaryNe'], 'ko' => $summaryKo],
            'body' => ['en' => $validated['bodyEn'], 'ne' => $validated['bodyNe'], 'ko' => $bodyKo],
            'publish_status' => $status,
            'is_featured' => (bool) $validated['isFeatured'],
        ];

        if ($status === 'published') {
            $payload['published_at'] = $news->published_at ?? now();
        } elseif ($status === 'archived') {
            $payload['published_at'] = null;
        }

        if (! $news->exists) {
            $payload['slug'] = $this->generateUniqueSlug($validated['titleEn'], News::class);
        }

        $authId = auth('admin')->id();

        if ($news->exists) {
            $payload['author_id'] = $news->author_id ?: $authId;
        } else {
            $payload['author_id'] = $authId;
        }

        if ($this->suborgsEnabled) {
            $payload['share_scope'] = $validated['shareScope'];
            $payload['share_targets'] = in_array($validated['shareScope'], [News::SHARE_SCOPE_MASTER_SELECTED, News::SHARE_SCOPE_SUBORG_SHARED], true)
                ? array_values(array_map('intval', $validated['shareTargets'] ?? []))
                : null;
        }

        $news->fill($payload)->save();

        if (! empty($validated['categoryIds'])) {
            $news->categories()->sync($validated['categoryIds']);
        } else {
            $news->categories()->detach();
        }

        $this->handleHero($news);
        $this->handleAttachments($news, $validated['attachments']);

        if ($status === 'published' && ! $wasPublished) {
            NewsPublished::dispatch($news->fresh());
        }

        $this->toastSuccess(__('news.admin.notifications.saved'));

        return $this->redirectRoute('admin.news.index', ['tab' => 'news'], true);
    }

    /**
     * @param  array<string, mixed>  $attachmentPayloads
     */
    protected function handleAttachments(News $news, array $attachmentPayloads): void
    {
        $keptAttachmentIds = [];

        foreach ($attachmentPayloads as $index => $payload) {
            /** @var array{id:?int,file_id:?int,caption_en:?string,caption_ne:?string,order_index:int,upload:?TemporaryUploadedFile} $payload */
            $attachment = null;
            $existingId = $payload['id'] ?? null;

            if ($existingId) {
                $attachment = $news->attachments()->with('file')->find($existingId);
            }

            $fileId = $attachment?->file_id;

            if (($payload['upload'] ?? null) instanceof TemporaryUploadedFile) {
                /** @var TemporaryUploadedFile $upload */
                $upload = $payload['upload'];
                $file = app(FileUploader::class)->store($upload, collection: 'news-attachments');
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
                $attachment = $news->attachments()->create($data);
            }

            $keptAttachmentIds[] = $attachment->id;
        }

        $idsToRemove = array_merge(
            $this->attachmentsMarkedForRemoval,
            $news->attachments()->whereNotIn('id', $keptAttachmentIds)->pluck('id')->all()
        );

        if (! empty($idsToRemove)) {
            $attachments = $news->attachments()->with('file')->whereIn('id', $idsToRemove)->get();
            foreach ($attachments as $attachment) {
                if ($attachment->file) {
                    $this->deleteFile($attachment->file);
                }

                $attachment->delete();
            }
        }

        $this->attachmentsMarkedForRemoval = [];
    }

    protected function handleHero(News $news): void
    {
        $existingFile = $news->heroMedia;

        if ($this->heroUpload instanceof TemporaryUploadedFile) {
            $file = app(FileUploader::class)->store($this->heroUpload, collection: 'news-hero');
            $news->forceFill(['hero_media_id' => $file->id])->save();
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
            $news->forceFill(['hero_media_id' => null])->save();
            $this->heroFileId = null;
            $this->heroPreview = null;
            $this->removeHero = false;
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(string $status): array
    {
        $newsId = $this->news?->id;

        $rules = [
            'titleEn' => ['required', 'string', 'max:200'],
            'titleNe' => ['nullable', 'string', 'max:200'],
            'summaryEn' => ['nullable', 'string'],
            'summaryNe' => ['nullable', 'string'],
            'bodyEn' => ['nullable', 'string'],
            'bodyNe' => ['nullable', 'string'],
            'isFeatured' => ['boolean'],
            'categoryIds' => ['array'],
            'categoryIds.*' => ['integer', Rule::exists('news_categories', 'id')],
            'heroUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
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
            'titleEn' => __('news.admin.fields.title_en'),
            'titleNe' => __('news.admin.fields.title_ne'),
            'summaryEn' => __('news.admin.fields.summary_en'),
            'summaryNe' => __('news.admin.fields.summary_ne'),
            'bodyEn' => __('news.admin.fields.body_en'),
            'bodyNe' => __('news.admin.fields.body_ne'),
            'titleKo' => __('news.admin.fields.title_ko'),
            'summaryKo' => __('news.admin.fields.summary_ko'),
            'bodyKo' => __('news.admin.fields.body_ko'),
            'categoryIds' => __('news.admin.fields.categories'),
            'attachments.*.caption_en' => __('news.admin.fields.attachment_caption_en'),
            'attachments.*.caption_ne' => __('news.admin.fields.attachment_caption_ne'),
            'attachments.*.upload' => __('news.admin.fields.attachment_file'),
            'shareScope' => __('suborgs.share_scope.label'),
            'shareTargets' => __('suborgs.share_scope.targets_label'),
        ];
    }

    /**
     * Sub-Orgs SP1 Phase A (Task 11): the acting admin's default share_scope
     * when authoring a new item -- a master admin (no sub_org_id) defaults
     * to broadcasting everywhere; a suborg-scoped admin defaults to private
     * (not shared with siblings or master unless explicitly changed).
     */
    protected function defaultShareScope(): string
    {
        return $this->currentAdminIsMaster() ? News::SHARE_SCOPE_MASTER_ALL : News::SHARE_SCOPE_SUBORG_PRIVATE;
    }

    /**
     * SECURITY (fix wave, pre-merge): the server-authoritative master-admin
     * check. shareScopeOptions()/defaultShareScope() MUST call this instead
     * of reading $this->isMasterAdmin -- that public property is only
     * refreshed in mount(), so trusting it inside rules()/persist() (both of
     * which run on every subsequent Livewire action request, not just the
     * initial mount) would let a suborg-scoped admin who forges a Livewire
     * "syncInput" update for isMasterAdmin (bypassing the Blade template
     * entirely -- it isn't wire:model-bound) self-declare master status and
     * pass the master-only share_scope options through Rule::in(), even
     * though $isMasterAdmin/$suborgsEnabled are also #[Locked].
     */
    protected function currentAdminIsMaster(): bool
    {
        return (bool) auth('admin')->user()?->isMasterAdmin();
    }

    /**
     * The share_scope options the CURRENT admin may choose from, gated by
     * admin type + the 'news' module's SubOrgSharingPolicy directions:
     *  - Master admins always see all three master-side scopes -- narrowing
     *    who can see a broadcast item is the master's own call, independent
     *    of the master_to_suborg policy (which instead gates whether ANY
     *    suborg ever sees master content at all -- see
     *    ContentSharingGate::visibleOwnerScope()).
     *  - Suborg admins always see suborg_private (purely local, crosses no
     *    boundary); suborg_shared only when suborg_to_suborg is 'allow'
     *    (matching the exact check ContentSharingGate::visibleOwnerScope()
     *    uses to decide whether siblings are ever included); submitted_up
     *    only when suborg_to_master is 'allow' or 'on_approval' (both mean
     *    "content is allowed to reach master eventually" -- 'deny' means
     *    never).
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
                News::SHARE_SCOPE_MASTER_ALL => __('suborgs.share_scope.options.master_all'),
                News::SHARE_SCOPE_MASTER_SELECTED => __('suborgs.share_scope.options.master_selected'),
                News::SHARE_SCOPE_MASTER_ONLY => __('suborgs.share_scope.options.master_only'),
            ];
        }

        $options = [
            News::SHARE_SCOPE_SUBORG_PRIVATE => __('suborgs.share_scope.options.suborg_private'),
        ];

        if (SubOrgSharingPolicy::mode('news', 'suborg_to_suborg') === 'allow') {
            $options[News::SHARE_SCOPE_SUBORG_SHARED] = __('suborgs.share_scope.options.suborg_shared');
        }

        if (in_array(SubOrgSharingPolicy::mode('news', 'suborg_to_master'), ['allow', 'on_approval'], true)) {
            $options[News::SHARE_SCOPE_SUBMITTED_UP] = __('suborgs.share_scope.options.submitted_up');
        }

        return $options;
    }

    public function render(): View
    {
        return view('livewire.admin.cms.news-form', [
            'isEdit' => $this->news !== null,
            'categoryOptions' => NewsCategory::query()->ordered()->get(),
            'manageCategoriesUrl' => route('admin.news.index', ['tab' => 'categories']),
            'shareScopeOptions' => $this->shareScopeOptions(),
            'shareTargetOptions' => $this->suborgsEnabled
                ? SubOrg::query()->withoutGlobalScopes()->orderBy('name_en')->pluck('name_en', 'id')->all()
                : [],
        ])->layout('layouts.dashboard', [
            'title' => $this->news
                ? __('news.admin.edit_title', ['title' => $this->news->title_en])
                : __('news.admin.create_title'),
        ]);
    }

    protected function deleteFile(File $file): void
    {
        Storage::disk($file->disk)->delete($file->path);
        $file->delete();
    }
}
