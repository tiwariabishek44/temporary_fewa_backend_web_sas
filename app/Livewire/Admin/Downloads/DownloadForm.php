<?php

namespace App\Livewire\Admin\Downloads;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Download;
use App\Models\SubOrg;
use App\Models\SubOrgSharingPolicy;
use App\Support\Media\FileUploader;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class DownloadForm extends Component
{
    use InteractsWithToasts;
    use WithFileUploads;

    public ?Download $download = null;

    public string $titleEn = '';

    public ?string $titleNe = null;

    public ?string $descriptionEn = null;

    public ?string $descriptionNe = null;

    // Layer B/C (dynamic i18n): the KO slot. Rendered/validated only when 'ko'
    // is an ACTIVE registry language (Settings::supportedLocales()); values
    // persist into the canonical `title`/`description` JSON columns and surface
    // via the `*_ko` generated columns.
    public ?string $titleKo = null;

    public ?string $descriptionKo = null;

    public bool $koActive = false;

    public string $publishStatus = 'draft';

    public int $sortOrder = 100;

    public $fileUpload = null;

    public ?string $existingFileName = null;

    public ?string $existingFileUrl = null;

    /**
     * Sub-Orgs SP1 Phase B (Task 18): per-item share-scope control, only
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
     * Sub-Orgs SP1 Phase B (Task 18): master-only guard, mirroring
     * EventForm's Phase B gate -- there are no suborg-scoped content admins
     * in Phase A/B (that's SP2), so blocking this form for a suborg-scoped
     * admin is zero-impact today (every current admin has sub_org_id ===
     * null / isMasterAdmin() true) and keeps the create/edit surface
     * consistent with EventForm/PressReleaseForm.
     */
    public function mount(Download|int|null $download = null): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'downloads.manage'), 403);
        abort_unless($this->currentAdminIsMaster(), 403);

        $resolvedDownload = null;

        if ($download instanceof Download) {
            $resolvedDownload = $download->loadMissing('file');
        } elseif ($download) {
            $resolvedDownload = Download::query()->with('file')->findOrFail($download);
        }

        if ($resolvedDownload && $resolvedDownload->exists) {
            $this->download = $resolvedDownload;
            $this->titleEn = $resolvedDownload->title_en ?? '';
            $this->titleNe = $resolvedDownload->title_ne;
            $this->descriptionEn = $resolvedDownload->description_en;
            $this->descriptionNe = $resolvedDownload->description_ne;
            $this->titleKo = $resolvedDownload->title_ko;
            $this->descriptionKo = $resolvedDownload->description_ko;
            $this->publishStatus = $resolvedDownload->publish_status;
            $this->sortOrder = $resolvedDownload->sort_order ?? 100;
            $this->existingFileName = $resolvedDownload->file?->original_name;
            $this->existingFileUrl = $resolvedDownload->file?->url();
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);

        $this->suborgsEnabled = Settings::isModuleEnabled('suborgs');

        if ($this->suborgsEnabled) {
            $this->isMasterAdmin = $this->currentAdminIsMaster();
            $this->shareScope = $resolvedDownload?->share_scope ?? $this->defaultShareScope();
            $this->shareTargets = $resolvedDownload?->share_targets ?? [];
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

    protected function persist(string $status): mixed
    {
        // mount() gates entry, but saveDraft()/savePublished()/saveArchived()
        // are separate Livewire action requests that don't re-run mount() --
        // re-check here so a suborg-scoped admin can't call the action
        // directly (e.g. via a forged Livewire request) and skip the gate.
        abort_unless($this->currentAdminIsMaster(), 403);

        $validated = $this->validate($this->rules($status), [], $this->attributeLabels());

        $download = $this->download ?? new Download;
        $authId = auth('admin')->id();

        $fileId = $download->file_id;

        if ($this->fileUpload instanceof TemporaryUploadedFile) {
            $file = app(FileUploader::class)->store($this->fileUpload, collection: 'downloads');
            $fileId = $file->id;

            if ($download->file && $download->file->id !== $file->id) {
                Storage::disk($download->file->disk)->delete($download->file->path);
                $download->file->delete();
            }
        }

        // Layer B (dynamic i18n): write the canonical `{base}` JSON maps. The
        // `{base}_en`/`{base}_ne`/`{base}_ko` columns are STORED generated
        // (read-only) — writing them directly would error at the DB. KO is only
        // collected when active; otherwise the existing KO value is preserved so
        // toggling KO off never wipes translated content.
        $titleKo = $this->koActive ? ($validated['titleKo'] ?? null) : ($download->translations('title')['ko'] ?? null);
        $descriptionKo = $this->koActive ? ($validated['descriptionKo'] ?? null) : ($download->translations('description')['ko'] ?? null);

        $payload = [
            'title' => ['en' => $validated['titleEn'], 'ne' => $validated['titleNe'], 'ko' => $titleKo],
            'description' => ['en' => $validated['descriptionEn'], 'ne' => $validated['descriptionNe'], 'ko' => $descriptionKo],
            'file_id' => $fileId,
            'publish_status' => $status,
            'sort_order' => $download->exists ? $download->sort_order : ((int) Download::query()->max('sort_order') + 10),
        ];

        if ($status === 'published') {
            $payload['published_at'] = $download->published_at ?? now();
        } elseif ($status === 'archived') {
            $payload['published_at'] = null;
        }

        if ($download->exists) {
            $payload['updated_by'] = $authId;
        } else {
            $payload['created_by'] = $authId;
            $payload['updated_by'] = $authId;
        }

        if ($this->suborgsEnabled) {
            $payload['share_scope'] = $validated['shareScope'];
            $payload['share_targets'] = in_array($validated['shareScope'], [Download::SHARE_SCOPE_MASTER_SELECTED, Download::SHARE_SCOPE_SUBORG_SHARED], true)
                ? array_values(array_map('intval', $validated['shareTargets'] ?? []))
                : null;
        }

        $download->fill($payload)->save();

        $this->toastSuccess(__('downloads.admin.notifications.saved'));

        return $this->redirectRoute('admin.downloads.index', navigate: true);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(string $status): array
    {
        $rules = [
            'titleEn' => ['required', 'string', 'max:200'],
            'titleNe' => ['nullable', 'string', 'max:200'],
            'descriptionEn' => ['nullable', 'string', 'max:2000'],
            'descriptionNe' => ['nullable', 'string', 'max:2000'],
            'fileUpload' => $this->download?->file_id
                ? ['nullable', 'file', 'max:2048']
                : ['required', 'file', 'max:2048'],
        ];

        // KO is always optional (only en is required); rules exist only when the
        // language is active so an inactive KO input can never fail validation.
        if ($this->koActive) {
            $rules['titleKo'] = ['nullable', 'string', 'max:200'];
            $rules['descriptionKo'] = ['nullable', 'string', 'max:2000'];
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
            'titleEn' => __('downloads.admin.fields.title_en'),
            'titleNe' => __('downloads.admin.fields.title_ne'),
            'descriptionEn' => __('downloads.admin.fields.description_en'),
            'descriptionNe' => __('downloads.admin.fields.description_ne'),
            'titleKo' => __('downloads.admin.fields.title_ko'),
            'descriptionKo' => __('downloads.admin.fields.description_ko'),
            'fileUpload' => __('downloads.admin.fields.file'),
            'shareScope' => __('suborgs.share_scope.label'),
            'shareTargets' => __('suborgs.share_scope.targets_label'),
        ];
    }

    /**
     * Sub-Orgs SP1 Phase B (Task 18): the acting admin's default share_scope
     * when authoring a new item -- a master admin (no sub_org_id) defaults
     * to broadcasting everywhere; a suborg-scoped admin defaults to private
     * (not shared with siblings or master unless explicitly changed).
     * Mirrors EventForm::defaultShareScope() exactly.
     */
    protected function defaultShareScope(): string
    {
        return $this->currentAdminIsMaster() ? Download::SHARE_SCOPE_MASTER_ALL : Download::SHARE_SCOPE_SUBORG_PRIVATE;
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
     * admin type + the 'downloads' module's SubOrgSharingPolicy directions.
     * Mirrors EventForm::shareScopeOptions() exactly, swapping the 'events'
     * policy-module lookups for 'downloads'.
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
                Download::SHARE_SCOPE_MASTER_ALL => __('suborgs.share_scope.options.master_all'),
                Download::SHARE_SCOPE_MASTER_SELECTED => __('suborgs.share_scope.options.master_selected'),
                Download::SHARE_SCOPE_MASTER_ONLY => __('suborgs.share_scope.options.master_only'),
            ];
        }

        $options = [
            Download::SHARE_SCOPE_SUBORG_PRIVATE => __('suborgs.share_scope.options.suborg_private'),
        ];

        if (SubOrgSharingPolicy::mode('downloads', 'suborg_to_suborg') === 'allow') {
            $options[Download::SHARE_SCOPE_SUBORG_SHARED] = __('suborgs.share_scope.options.suborg_shared');
        }

        if (in_array(SubOrgSharingPolicy::mode('downloads', 'suborg_to_master'), ['allow', 'on_approval'], true)) {
            $options[Download::SHARE_SCOPE_SUBMITTED_UP] = __('suborgs.share_scope.options.submitted_up');
        }

        return $options;
    }

    public function render(): View
    {
        return view('livewire.admin.downloads.download-form', [
            'isEdit' => $this->download !== null,
            'shareScopeOptions' => $this->shareScopeOptions(),
            'shareTargetOptions' => $this->suborgsEnabled
                ? SubOrg::query()->withoutGlobalScopes()->orderBy('name_en')->pluck('name_en', 'id')->all()
                : [],
        ])->layout('layouts.dashboard', [
            'title' => $this->download
                ? __('downloads.admin.edit_title', ['title' => $this->download->title_en])
                : __('downloads.admin.create_title'),
        ]);
    }
}
