<?php

namespace App\Livewire\Admin\Cms;

use App\Events\EventPublished;
use App\Livewire\Concerns\GeneratesUniqueSlugs;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Event;
use App\Models\EventAttachment;
use App\Models\EventCategory;
use App\Models\File;
use App\Models\SubOrg;
use App\Models\SubOrgSharingPolicy;
use App\Support\Media\FileUploader;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use App\Support\Time\KathmanduDateTime;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class EventForm extends Component
{
    use GeneratesUniqueSlugs;
    use InteractsWithToasts;
    use WithFileUploads;

    public ?Event $event = null;

    public string $titleEn = '';

    public ?string $titleNe = null;

    public ?string $summaryEn = null;

    public ?string $summaryNe = null;

    public ?string $bodyEn = null;

    public ?string $bodyNe = null;

    public ?string $venueEn = null;

    public ?string $venueNe = null;

    public ?string $venueUrl = null;

    // Layer B/C (dynamic i18n): the third language slot. The KO inputs only
    // render + validate when 'ko' is an ACTIVE language in the registry
    // (Settings::supportedLocales()), so behaviour is unchanged for en/ne-only
    // tenants today. The values persist into the canonical `title`/`summary`/
    // `body`/`venue` JSON columns and surface via the `*_ko` generated columns.
    public ?string $titleKo = null;

    public ?string $summaryKo = null;

    public ?string $bodyKo = null;

    public ?string $venueKo = null;

    public bool $koActive = false;

    public ?string $startsAt = null;

    public ?string $endsAt = null;

    public ?string $registrationOpensAt = null;

    public ?string $registrationClosesAt = null;

    public ?int $capacity = null;

    public bool $isMembersOnly = false;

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
     * Sub-Orgs SP1 Phase B (Task 14): per-item share-scope control, only
     * populated/rendered when the suborgs module is enabled -- see
     * $suborgsEnabled. Mirrors NewsForm's Task 11 wiring exactly (see that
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
     * Sub-Orgs SP1 Phase B (Task 14): master-only guard, mirroring
     * NewsForm's Phase A fix-wave gate -- there are no suborg-scoped content
     * admins in Phase A/B (that's SP2), so blocking this form for a
     * suborg-scoped admin is zero-impact today (every current admin has
     * sub_org_id === null / isMasterAdmin() true) and keeps the create/edit
     * surface consistent with NewsForm/NoticeForm.
     */
    public function mount(Event|int|null $event = null): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.events.manage'), 403);
        abort_unless($this->currentAdminIsMaster(), 403);

        $resolvedEvent = null;

        if ($event instanceof Event) {
            $resolvedEvent = $event->loadMissing([
                'heroMedia',
                'attachments.file',
                'categories' => fn ($q) => $q->active()->ordered(),
            ]);
        } elseif ($event) {
            $resolvedEvent = Event::query()
                ->with([
                    'heroMedia',
                    'attachments.file',
                    'categories' => fn ($q) => $q->active()->ordered(),
                ])
                ->findOrFail($event);
        }

        if ($resolvedEvent && $resolvedEvent->exists) {
            $this->event = $resolvedEvent;
            $this->titleEn = $resolvedEvent->title_en ?? '';
            $this->titleNe = $resolvedEvent->title_ne;
            $this->summaryEn = $resolvedEvent->summary_en;
            $this->summaryNe = $resolvedEvent->summary_ne;
            $this->bodyEn = $resolvedEvent->body_en;
            $this->bodyNe = $resolvedEvent->body_ne;
            $this->venueEn = $resolvedEvent->venue_en;
            $this->venueNe = $resolvedEvent->venue_ne;
            $this->venueUrl = $resolvedEvent->venue_url;
            $this->titleKo = $resolvedEvent->title_ko;
            $this->summaryKo = $resolvedEvent->summary_ko;
            $this->bodyKo = $resolvedEvent->body_ko;
            $this->venueKo = $resolvedEvent->venue_ko;
            // Render stored UTC back as Kathmandu wall time for datetime-local inputs.
            $this->startsAt = $resolvedEvent->starts_at?->copy()->setTimezone(KathmanduDateTime::TIMEZONE)->format('Y-m-d\TH:i');
            $this->endsAt = $resolvedEvent->ends_at?->copy()->setTimezone(KathmanduDateTime::TIMEZONE)->format('Y-m-d\TH:i');
            $this->registrationOpensAt = $resolvedEvent->registration_opens_at?->copy()->setTimezone(KathmanduDateTime::TIMEZONE)->format('Y-m-d\TH:i');
            $this->registrationClosesAt = $resolvedEvent->registration_closes_at?->copy()->setTimezone(KathmanduDateTime::TIMEZONE)->format('Y-m-d\TH:i');
            $this->capacity = $resolvedEvent->capacity;
            $this->isMembersOnly = (bool) $resolvedEvent->is_members_only;
            $this->publishStatus = $resolvedEvent->publish_status;
            $this->isFeatured = (bool) $resolvedEvent->is_featured;
            $this->heroFileId = $resolvedEvent->hero_media_id;
            $this->heroPreview = $resolvedEvent->heroMedia?->url();
            $this->categoryIds = $resolvedEvent->categories->pluck('id')->all();
            $this->attachments = $resolvedEvent->attachments->map(function (EventAttachment $attachment): array {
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
            $this->event = null;
            $this->publishStatus = 'draft';
            $this->isFeatured = false;
            $this->attachments = [];

            // Pre-fill start date from query param (calendar click-to-create)
            $prefillDate = request()->query('date');
            if ($prefillDate && preg_match('/^\d{4}-\d{2}-\d{2}$/', $prefillDate)) {
                $this->startsAt = $prefillDate.'T09:00';
            }
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);

        $this->suborgsEnabled = Settings::isModuleEnabled('suborgs');

        if ($this->suborgsEnabled) {
            $this->isMasterAdmin = $this->currentAdminIsMaster();
            $this->shareScope = $resolvedEvent?->share_scope ?? $this->defaultShareScope();
            $this->shareTargets = $resolvedEvent?->share_targets ?? [];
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

        if ($status === 'published' && ! PermissionHelper::adminCan(auth('admin')->user(), 'cms.events.publish')) {
            throw ValidationException::withMessages([
                'publishStatus' => __('permissions.messages.generic', ['permission' => 'cms.events.publish']),
            ]);
        }

        $validated = $this->validate($this->rules($status), [], $this->attributeLabels());

        $event = $this->event ?? new Event;

        // Only notify on the first publish transition (draft/archived → published),
        // never on re-saves of an already-published event. Computed BEFORE the
        // fill/save below so publish_status still reflects the pre-save state.
        $wasPublished = $event->exists && $event->publish_status === 'published';

        // Layer B (dynamic i18n): write the canonical `{base}` JSON maps. The
        // `{base}_en`/`{base}_ne`/`{base}_ko` columns are now STORED generated
        // columns (read-only) — writing them directly would error at the DB.
        // KO is only collected when active; otherwise the existing KO value (if
        // any) is preserved so toggling KO off never wipes translated content.
        $titleKo = $this->koActive ? ($validated['titleKo'] ?? null) : ($event->translations('title')['ko'] ?? null);
        $summaryKo = $this->koActive ? ($validated['summaryKo'] ?? null) : ($event->translations('summary')['ko'] ?? null);
        $bodyKo = $this->koActive ? ($validated['bodyKo'] ?? null) : ($event->translations('body')['ko'] ?? null);
        $venueKo = $this->koActive ? ($validated['venueKo'] ?? null) : ($event->translations('venue')['ko'] ?? null);

        $payload = [
            'title' => ['en' => $validated['titleEn'], 'ne' => $validated['titleNe'], 'ko' => $titleKo],
            'summary' => ['en' => $validated['summaryEn'], 'ne' => $validated['summaryNe'], 'ko' => $summaryKo],
            'body' => ['en' => $validated['bodyEn'], 'ne' => $validated['bodyNe'], 'ko' => $bodyKo],
            'venue' => ['en' => $validated['venueEn'], 'ne' => $validated['venueNe'], 'ko' => $venueKo],
            'venue_url' => $validated['venueUrl'],
            // datetime-local inputs are tz-naive Kathmandu wall times; convert
            // to UTC before persisting (app.timezone=UTC, naive parse shifts 5h45m).
            'starts_at' => KathmanduDateTime::fromInput($validated['startsAt'] ?? null),
            'ends_at' => KathmanduDateTime::fromInput($validated['endsAt'] ?? null),
            'registration_opens_at' => KathmanduDateTime::fromInput($validated['registrationOpensAt'] ?? null),
            'registration_closes_at' => KathmanduDateTime::fromInput($validated['registrationClosesAt'] ?? null),
            'capacity' => $validated['capacity'],
            'is_members_only' => (bool) $validated['isMembersOnly'],
            'publish_status' => $status,
            'is_featured' => (bool) $validated['isFeatured'],
        ];

        if ($status === 'published') {
            $payload['published_at'] = $event->published_at ?? now();
        } elseif ($status === 'archived') {
            $payload['published_at'] = null;
        }

        if (! $event->exists) {
            $payload['slug'] = $this->generateUniqueSlug($validated['titleEn'], Event::class);
        }

        $authId = auth('admin')->id();

        if ($event->exists) {
            $payload['author_id'] = $event->author_id ?: $authId;
        } else {
            $payload['author_id'] = $authId;
        }

        if ($this->suborgsEnabled) {
            $payload['share_scope'] = $validated['shareScope'];
            $payload['share_targets'] = in_array($validated['shareScope'], [Event::SHARE_SCOPE_MASTER_SELECTED, Event::SHARE_SCOPE_SUBORG_SHARED], true)
                ? array_values(array_map('intval', $validated['shareTargets'] ?? []))
                : null;
        }

        $event->fill($payload)->save();

        if (! empty($validated['categoryIds'])) {
            $event->categories()->sync($validated['categoryIds']);
        } else {
            $event->categories()->detach();
        }

        $this->handleHero($event);
        $this->handleAttachments($event, $validated['attachments']);

        if ($status === 'published' && ! $wasPublished) {
            EventPublished::dispatch($event->fresh());
        }

        $this->toastSuccess(__('events.admin.notifications.saved'));

        return $this->redirectRoute('admin.events.index', ['tab' => 'events'], true);
    }

    /**
     * @param  array<string, mixed>  $attachmentPayloads
     */
    protected function handleAttachments(Event $event, array $attachmentPayloads): void
    {
        $keptAttachmentIds = [];

        foreach ($attachmentPayloads as $index => $payload) {
            $attachment = null;
            $existingId = $payload['id'] ?? null;

            if ($existingId) {
                $attachment = $event->attachments()->with('file')->find($existingId);
            }

            $fileId = $attachment?->file_id;

            if (($payload['upload'] ?? null) instanceof TemporaryUploadedFile) {
                /** @var TemporaryUploadedFile $upload */
                $upload = $payload['upload'];
                $file = app(FileUploader::class)->store($upload, collection: 'event-attachments');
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
                $attachment = $event->attachments()->create($data);
            }

            $keptAttachmentIds[] = $attachment->id;
        }

        $idsToRemove = array_merge(
            $this->attachmentsMarkedForRemoval,
            $event->attachments()->whereNotIn('id', $keptAttachmentIds)->pluck('id')->all()
        );

        if (! empty($idsToRemove)) {
            $attachments = $event->attachments()->with('file')->whereIn('id', $idsToRemove)->get();
            foreach ($attachments as $attachment) {
                if ($attachment->file) {
                    $this->deleteFile($attachment->file);
                }

                $attachment->delete();
            }
        }

        $this->attachmentsMarkedForRemoval = [];
    }

    protected function handleHero(Event $event): void
    {
        $existingFile = $event->heroMedia;

        if ($this->heroUpload instanceof TemporaryUploadedFile) {
            $file = app(FileUploader::class)->store($this->heroUpload, collection: 'event-hero');
            $event->forceFill(['hero_media_id' => $file->id])->save();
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
            $event->forceFill(['hero_media_id' => null])->save();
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
        $rules = [
            'titleEn' => ['required', 'string', 'max:200'],
            'titleNe' => ['nullable', 'string', 'max:200'],
            'summaryEn' => ['nullable', 'string'],
            'summaryNe' => ['nullable', 'string'],
            'bodyEn' => ['nullable', 'string'],
            'bodyNe' => ['nullable', 'string'],
            'venueEn' => ['nullable', 'string', 'max:300'],
            'venueNe' => ['nullable', 'string', 'max:300'],
            'venueUrl' => ['nullable', 'url', 'max:500'],
            'startsAt' => ['required', 'date'],
            'endsAt' => ['nullable', 'date', 'after:startsAt'],
            'registrationOpensAt' => ['nullable', 'date'],
            'registrationClosesAt' => ['nullable', 'date', 'after:registrationOpensAt'],
            'capacity' => ['nullable', 'integer', 'min:1'],
            'isMembersOnly' => ['boolean'],
            'isFeatured' => ['boolean'],
            'categoryIds' => ['array'],
            'categoryIds.*' => ['integer', Rule::exists('event_categories', 'id')],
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
            $rules['venueKo'] = ['nullable', 'string', 'max:300'];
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
            'titleEn' => __('events.admin.fields.title_en'),
            'titleNe' => __('events.admin.fields.title_ne'),
            'summaryEn' => __('events.admin.fields.summary_en'),
            'summaryNe' => __('events.admin.fields.summary_ne'),
            'bodyEn' => __('events.admin.fields.body_en'),
            'bodyNe' => __('events.admin.fields.body_ne'),
            'venueEn' => __('events.admin.fields.venue_en'),
            'venueNe' => __('events.admin.fields.venue_ne'),
            'venueUrl' => __('events.admin.fields.venue_url'),
            'titleKo' => __('events.admin.fields.title_ko'),
            'summaryKo' => __('events.admin.fields.summary_ko'),
            'bodyKo' => __('events.admin.fields.body_ko'),
            'venueKo' => __('events.admin.fields.venue_ko'),
            'startsAt' => __('events.admin.fields.starts_at'),
            'endsAt' => __('events.admin.fields.ends_at'),
            'registrationOpensAt' => __('events.admin.fields.registration_opens_at'),
            'registrationClosesAt' => __('events.admin.fields.registration_closes_at'),
            'capacity' => __('events.admin.fields.capacity'),
            'categoryIds' => __('events.admin.fields.categories'),
            'attachments.*.caption_en' => __('events.admin.fields.attachment_caption_en'),
            'attachments.*.caption_ne' => __('events.admin.fields.attachment_caption_ne'),
            'attachments.*.upload' => __('events.admin.fields.attachment_file'),
            'shareScope' => __('suborgs.share_scope.label'),
            'shareTargets' => __('suborgs.share_scope.targets_label'),
        ];
    }

    /**
     * Sub-Orgs SP1 Phase B (Task 14): the acting admin's default share_scope
     * when authoring a new item -- a master admin (no sub_org_id) defaults
     * to broadcasting everywhere; a suborg-scoped admin defaults to private
     * (not shared with siblings or master unless explicitly changed).
     * Mirrors NewsForm::defaultShareScope() exactly.
     */
    protected function defaultShareScope(): string
    {
        return $this->currentAdminIsMaster() ? Event::SHARE_SCOPE_MASTER_ALL : Event::SHARE_SCOPE_SUBORG_PRIVATE;
    }

    /**
     * SECURITY: the server-authoritative master-admin check -- mirrors
     * NewsForm::currentAdminIsMaster() exactly. shareScopeOptions()/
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
     * admin type + the 'events' module's SubOrgSharingPolicy directions.
     * Mirrors NewsForm::shareScopeOptions() exactly, swapping the 'news'
     * policy-module lookups for 'events'.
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
                Event::SHARE_SCOPE_MASTER_ALL => __('suborgs.share_scope.options.master_all'),
                Event::SHARE_SCOPE_MASTER_SELECTED => __('suborgs.share_scope.options.master_selected'),
                Event::SHARE_SCOPE_MASTER_ONLY => __('suborgs.share_scope.options.master_only'),
            ];
        }

        $options = [
            Event::SHARE_SCOPE_SUBORG_PRIVATE => __('suborgs.share_scope.options.suborg_private'),
        ];

        if (SubOrgSharingPolicy::mode('events', 'suborg_to_suborg') === 'allow') {
            $options[Event::SHARE_SCOPE_SUBORG_SHARED] = __('suborgs.share_scope.options.suborg_shared');
        }

        if (in_array(SubOrgSharingPolicy::mode('events', 'suborg_to_master'), ['allow', 'on_approval'], true)) {
            $options[Event::SHARE_SCOPE_SUBMITTED_UP] = __('suborgs.share_scope.options.submitted_up');
        }

        return $options;
    }

    public function render(): View
    {
        return view('livewire.admin.cms.event-form', [
            'isEdit' => $this->event !== null,
            'categoryOptions' => EventCategory::query()->ordered()->get(),
            'manageCategoriesUrl' => route('admin.events.index', ['tab' => 'categories']),
            'shareScopeOptions' => $this->shareScopeOptions(),
            'shareTargetOptions' => $this->suborgsEnabled
                ? SubOrg::query()->withoutGlobalScopes()->orderBy('name_en')->pluck('name_en', 'id')->all()
                : [],
        ])->layout('layouts.dashboard', [
            'title' => $this->event
                ? __('events.admin.edit_title', ['title' => $this->event->title_en])
                : __('events.admin.create_title'),
        ]);
    }

    protected function deleteFile(File $file): void
    {
        Storage::disk($file->disk)->delete($file->path);
        $file->delete();
    }
}
