<?php

namespace App\Livewire\Admin\Cms;

use App\Events\NoticePublished;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\File;
use App\Models\MembershipType;
use App\Models\Notice;
use App\Models\NoticeAttachment;
use App\Models\SubOrg;
use App\Models\SubOrgSharingPolicy;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\Media\FileUploader;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use App\Support\Time\KathmanduDateTime;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class NoticeForm extends Component
{
    use InteractsWithToasts;
    use WithFileUploads;

    public ?Notice $notice = null;

    public string $titleEn = '';

    public ?string $titleNe = null;

    public ?string $bodyEn = null;

    public ?string $bodyNe = null;

    // Layer B/C (dynamic i18n): the third language slot for the notice content.
    // The KO inputs only render + validate when 'ko' is an ACTIVE language in
    // the registry (Settings::supportedLocales()), so behaviour is unchanged for
    // en/ne-only tenants today. The values persist into the canonical
    // `title`/`body` JSON columns and surface via the `*_ko` generated columns.
    // (Distinct from $audienceLocales, which targets recipients by locale.)
    public ?string $titleKo = null;

    public ?string $bodyKo = null;

    public bool $koActive = false;

    public ?string $validFrom = null;

    public ?string $validTo = null;

    public string $publishStatus = 'draft';

    public string $deliveryTiming = 'now';

    public ?string $scheduledFor = null;

    public string $priority = 'normal';

    public bool $channelInApp = true;

    public bool $channelPush = true;

    public bool $channelSms = false;

    public bool $channelEmail = false;

    public bool $broadcastAll = true;

    public bool $includeAdmins = false;

    public string $deliveryEnvironment = 'production';

    /**
     * @var array<int,string>
     */
    public array $audienceMembershipStatuses = [];

    /**
     * @var array<int,int>
     */
    public array $audienceMembershipTypeIds = [];

    /**
     * @var array<int,int>
     */
    public array $audienceUserIds = [];

    /**
     * @var array<int,array{id:int,name:string,email:?string,member_code:?string}>
     */
    public array $selectedUsers = [];

    public string $userSearch = '';

    /**
     * @var array<int,array{id:int,name:string,email:?string,member_code:?string}>
     */
    public array $userSearchResults = [];

    /**
     * @var array<int,array{id:int,name:string}>
     */
    public array $membershipTypeOptions = [];

    /**
     * @var array<int,string>
     */
    public array $availableMembershipStatuses = ['active', 'pending', 'expired', 'suspended'];

    /**
     * @var array<int,string>
     */
    public array $availableAccountSources = ['self_service', 'admin_manual', 'admin_import'];

    /**
     * @var array<int,string>
     */
    public array $availableLocales = ['en', 'ne'];

    /**
     * @var array<int,string>
     */
    public array $availableExpiryWindows = ['7', '14', '30', '60'];

    /**
     * @var array<int,string>
     */
    public array $audienceAccountSources = [];

    public string $audienceActiveState = 'any';

    public string $audienceLifetime = 'any';

    /**
     * @var array<int,string>
     */
    public array $audienceLocales = [];

    public ?string $audienceExpiringWindow = null;

    public bool $audienceMissingDocuments = false;

    /**
     * @var array<int,array{id:?int,file_id:?int,caption_en:?string,caption_ne:?string,order_index:int,upload:?TemporaryUploadedFile,preview_url:?string}>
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
     * NoticeTable::guardMasterOnly() -- there are no suborg-scoped content
     * admins in Phase A (that's SP2), so blocking this form for a
     * suborg-scoped admin is zero-impact today (every current admin has
     * sub_org_id === null / isMasterAdmin() true) and keeps the create/edit
     * surface consistent with the master-only-gated NoticeTable list screen.
     */
    public function mount(Notice|int|null $notice = null): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.notices.manage'), 403);
        abort_unless($this->currentAdminIsMaster(), 403);

        $resolvedNotice = null;

        if ($notice instanceof Notice) {
            $resolvedNotice = $notice->loadMissing(['attachments.file']);
        } elseif ($notice) {
            $resolvedNotice = Notice::query()
                ->with('attachments.file')
                ->findOrFail($notice);
        }

        $this->membershipTypeOptions = MembershipType::query()
            ->orderBy('name_en')
            ->orderBy('id')
            ->get()
            ->map(static fn (MembershipType $type): array => [
                'id' => $type->id,
                'name' => $type->name_en ?: ($type->name_ne ?: __('notices.admin.fields.unnamed_membership_type', ['id' => $type->id])),
            ])->all();

        if ($resolvedNotice && $resolvedNotice->exists) {
            $this->notice = $resolvedNotice;
            $this->titleEn = $resolvedNotice->title_en ?? '';
            $this->titleNe = $resolvedNotice->title_ne;
            $this->bodyEn = $resolvedNotice->body_en;
            $this->bodyNe = $resolvedNotice->body_ne;
            $this->titleKo = $resolvedNotice->title_ko;
            $this->bodyKo = $resolvedNotice->body_ko;
            $this->publishStatus = $resolvedNotice->publish_status;
            // Render stored UTC back as Kathmandu wall time for datetime-local inputs.
            // Pure null-safe chain: optional() returns an Optional object so `?->`
            // never short-circuits, leaving setTimezone() to run on null when the
            // window is unset. The native `?->` short-circuits to null cleanly.
            $this->validFrom = $resolvedNotice->valid_from?->copy()->setTimezone(KathmanduDateTime::TIMEZONE)->format('Y-m-d\TH:i');
            $this->validTo = $resolvedNotice->valid_to?->copy()->setTimezone(KathmanduDateTime::TIMEZONE)->format('Y-m-d\TH:i');
            $this->priority = $resolvedNotice->priority ?? 'normal';
            if ($resolvedNotice->scheduled_for && $resolvedNotice->scheduled_for->isFuture()) {
                $this->deliveryTiming = 'schedule';
                $this->scheduledFor = $resolvedNotice->scheduled_for->copy()->setTimezone(KathmanduDateTime::TIMEZONE)->format('Y-m-d\TH:i');
            } else {
                $this->deliveryTiming = 'now';
                $this->scheduledFor = null;
            }
            $this->hydrateChannelMask((int) $resolvedNotice->channel_mask);
            $snapshot = $resolvedNotice->audience_snapshot ?? [];
            $this->audienceMembershipStatuses = array_values($snapshot['membership_status'] ?? []);
            $this->audienceMembershipTypeIds = array_map('intval', $snapshot['membership_type_ids'] ?? []);
            $this->broadcastAll = $snapshot['broadcast'] ?? empty(array_filter($snapshot));
            $this->audienceUserIds = array_map('intval', $snapshot['user_ids'] ?? []);
            $this->includeAdmins = (bool) ($snapshot['include_admins'] ?? false);
            $this->deliveryEnvironment = $resolvedNotice->delivery_environment
                ?? ($snapshot['environment'] ?? $this->defaultEnvironment());
            $this->channelEmail = (bool) $resolvedNotice->send_email || (($resolvedNotice->channel_mask & NotificationDispatcher::CHANNEL_EMAIL) === NotificationDispatcher::CHANNEL_EMAIL);
            $this->audienceAccountSources = array_values($snapshot['account_source'] ?? []);
            $this->audienceLocales = array_values($snapshot['preferred_locales'] ?? []);
            $this->audienceActiveState = array_key_exists('member_is_active', $snapshot)
                ? ((bool) $snapshot['member_is_active'] ? 'active' : 'inactive')
                : 'any';
            $this->audienceLifetime = array_key_exists('member_is_lifetime', $snapshot)
                ? ((bool) $snapshot['member_is_lifetime'] ? 'lifetime' : 'non_lifetime')
                : 'any';
            $this->audienceExpiringWindow = isset($snapshot['expiring_within_days'])
                ? (string) $snapshot['expiring_within_days']
                : null;
            $this->audienceMissingDocuments = (bool) ($snapshot['missing_documents'] ?? false);
            $this->attachments = $resolvedNotice->attachments->map(function (NoticeAttachment $attachment): array {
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
            $this->refreshSelectedUsers();
        } else {
            $this->notice = null;
            $this->publishStatus = 'draft';
            $this->channelInApp = true;
            $this->channelPush = true;
            $this->channelSms = false;
            $this->channelEmail = false;
            $this->broadcastAll = true;
            $this->audienceMembershipStatuses = [];
            $this->audienceMembershipTypeIds = [];
            $this->audienceUserIds = [];
            $this->audienceAccountSources = [];
            $this->audienceLocales = [];
            $this->audienceActiveState = 'any';
            $this->audienceLifetime = 'any';
            $this->audienceExpiringWindow = null;
            $this->audienceMissingDocuments = false;
            $this->selectedUsers = [];
            $this->attachments = [];
            $this->priority = 'normal';
            $this->deliveryTiming = 'now';
            $this->scheduledFor = null;
            $this->includeAdmins = false;
            $this->deliveryEnvironment = $this->defaultEnvironment();
        }
        $this->userSearchResults = [];

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);

        $this->suborgsEnabled = Settings::isModuleEnabled('suborgs');

        if ($this->suborgsEnabled) {
            $this->isMasterAdmin = $this->currentAdminIsMaster();
            $this->shareScope = $resolvedNotice?->share_scope ?? $this->defaultShareScope();
            $this->shareTargets = $resolvedNotice?->share_targets ?? [];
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

        if ($status === 'published' && ! PermissionHelper::adminCan(auth('admin')->user(), 'cms.notices.publish')) {
            throw ValidationException::withMessages([
                'publishStatus' => __('permissions.messages.generic', ['permission' => 'cms.notices.publish']),
            ]);
        }

        $validated = $this->validate($this->rules($status), [], $this->attributeLabels());

        $notice = $this->notice ?? new Notice;
        $wasPublished = $notice->exists && $notice->publish_status === 'published';

        $scheduledFor = null;
        $shouldDispatch = $status === 'published' && ! $wasPublished;

        if ($validated['deliveryTiming'] === 'schedule') {
            // datetime-local input is tz-naive Kathmandu wall time; parse in
            // Kathmandu then compare in UTC against now() (also UTC).
            $scheduledFor = KathmanduDateTime::fromInput($validated['scheduledFor']);

            if ($scheduledFor && $scheduledFor->lessThanOrEqualTo(now())) {
                $shouldDispatch = true;
            } else {
                $shouldDispatch = false;
            }
        }

        $this->audienceMembershipTypeIds = array_map('intval', $this->audienceMembershipTypeIds);
        $this->audienceUserIds = array_values(array_unique(array_map('intval', $this->audienceUserIds)));

        $channelMask = $this->computeChannelMask(
            (bool) $validated['channelInApp'],
            (bool) $validated['channelPush'],
            (bool) $validated['channelSms'],
            (bool) $validated['channelEmail']
        );

        if ($channelMask === 0) {
            throw ValidationException::withMessages([
                'channelInApp' => __('notices.admin.validation.channel_required'),
            ]);
        }

        $audienceSnapshot = $this->buildAudienceSnapshot();

        if (($audienceSnapshot['broadcast'] ?? false) === false) {
            $hasTargeting = ! empty($audienceSnapshot['membership_status'] ?? [])
                || ! empty($audienceSnapshot['membership_type_ids'] ?? [])
                || ! empty($audienceSnapshot['user_ids'] ?? [])
                || ! empty($audienceSnapshot['account_source'] ?? [])
                || ! empty($audienceSnapshot['preferred_locales'] ?? [])
                || array_key_exists('member_is_active', $audienceSnapshot)
                || array_key_exists('member_is_lifetime', $audienceSnapshot)
                || array_key_exists('expiring_within_days', $audienceSnapshot)
                || ! empty($audienceSnapshot['missing_documents'] ?? false);

            if (! $hasTargeting) {
                throw ValidationException::withMessages([
                    'audienceMembershipStatuses' => __('notices.admin.validation.target_required'),
                ]);
            }
        }

        // Layer B (dynamic i18n): write the canonical `{base}` JSON maps. The
        // `{base}_en`/`{base}_ne`/`{base}_ko` columns are now STORED generated
        // columns (read-only) — writing them directly would error at the DB.
        // KO is only collected when active; otherwise the existing KO value (if
        // any) is preserved so toggling KO off never wipes translated content.
        $titleKo = $this->koActive ? ($validated['titleKo'] ?? null) : ($notice->translations('title')['ko'] ?? null);
        $bodyKo = $this->koActive ? ($validated['bodyKo'] ?? null) : ($notice->translations('body')['ko'] ?? null);

        $payload = [
            'title' => ['en' => $validated['titleEn'], 'ne' => $validated['titleNe'], 'ko' => $titleKo],
            'body' => ['en' => $validated['bodyEn'], 'ne' => $validated['bodyNe'], 'ko' => $bodyKo],
            'publish_status' => $status,
            'channel_mask' => $channelMask,
            'valid_from' => KathmanduDateTime::fromInput($validated['validFrom'] ?? null),
            'valid_to' => KathmanduDateTime::fromInput($validated['validTo'] ?? null),
            'priority' => $validated['priority'],
            'audience_snapshot' => $audienceSnapshot,
            'audience_id' => null,
            'send_email' => (bool) $validated['channelEmail'],
            'delivery_environment' => $this->deliveryEnvironment,
        ];

        if ($validated['deliveryTiming'] === 'schedule' && $scheduledFor instanceof Carbon) {
            $payload['scheduled_for'] = $scheduledFor;
        } else {
            $payload['scheduled_for'] = null;
        }

        if ($status === 'published') {
            $payload['published_at'] = $notice->published_at ?? now();
        } elseif ($status === 'archived') {
            $payload['published_at'] = null;
            $payload['scheduled_for'] = null;
        }

        $authId = auth('admin')->id();

        if ($notice->exists) {
            $payload['updated_by'] = $authId;
        } else {
            $payload['created_by'] = $authId;
            $payload['updated_by'] = $authId;
        }

        if ($this->suborgsEnabled) {
            $payload['share_scope'] = $validated['shareScope'];
            $payload['share_targets'] = in_array($validated['shareScope'], [Notice::SHARE_SCOPE_MASTER_SELECTED, Notice::SHARE_SCOPE_SUBORG_SHARED], true)
                ? array_values(array_map('intval', $validated['shareTargets'] ?? []))
                : null;
        }

        $notice->fill($payload)->save();

        $this->handleAttachments($notice, $validated['attachments']);

        if ($status === 'published' && $shouldDispatch) {
            NoticePublished::dispatch($notice->fresh());
        }

        $this->toastSuccess(__('notices.admin.notifications.saved'));

        return $this->redirectRoute('admin.notices.index', ['tab' => 'notices'], navigate: true);
    }

    /**
     * @param  array<string, mixed>  $attachmentPayloads
     */
    protected function handleAttachments(Notice $notice, array $attachmentPayloads): void
    {
        $keptIds = [];

        foreach ($attachmentPayloads as $index => $payload) {
            /** @var array{id:?int,file_id:?int,caption_en:?string,caption_ne:?string,order_index:int,upload:?TemporaryUploadedFile} $payload */
            $attachment = null;

            if (! empty($payload['id'])) {
                $attachment = $notice->attachments()->with('file')->find($payload['id']);
            }

            $fileId = $attachment?->file_id;

            if (($payload['upload'] ?? null) instanceof TemporaryUploadedFile) {
                $file = app(FileUploader::class)->store($payload['upload'], collection: 'notice-attachments');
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
                'order_index' => $payload['order_index'] ?? (100 + ($index * 10)),
            ];

            if ($attachment) {
                $attachment->fill($data)->save();
            } else {
                $attachment = $notice->attachments()->create($data);
            }

            $keptIds[] = $attachment->id;
        }

        $idsToRemove = array_merge(
            $this->attachmentsMarkedForRemoval,
            $notice->attachments()->whereNotIn('id', $keptIds)->pluck('id')->all()
        );

        if (! empty($idsToRemove)) {
            $attachments = $notice->attachments()->with('file')->whereIn('id', $idsToRemove)->get();
            foreach ($attachments as $attachment) {
                if ($attachment->file) {
                    $this->deleteFile($attachment->file);
                }

                $attachment->delete();
            }
        }

        $this->attachmentsMarkedForRemoval = [];
    }

    protected function rules(string $status): array
    {
        $rules = [
            'titleEn' => ['required', 'string', 'max:200'],
            'titleNe' => ['nullable', 'string', 'max:200'],
            'bodyEn' => ['nullable', 'string'],
            'bodyNe' => ['nullable', 'string'],
            'validFrom' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'validTo' => ['nullable', 'date_format:Y-m-d\TH:i', 'after_or_equal:validFrom'],
            'channelInApp' => ['boolean'],
            'channelPush' => ['boolean'],
            'channelSms' => ['boolean'],
            'channelEmail' => ['boolean'],
            'priority' => ['required', Rule::in(['normal', 'high', 'critical'])],
            'deliveryTiming' => ['required', Rule::in(['now', 'schedule'])],
            'scheduledFor' => [
                Rule::requiredIf($this->deliveryTiming === 'schedule' && $status === 'published'),
                'nullable',
                'date_format:Y-m-d\TH:i',
                'after:now',
            ],
            'broadcastAll' => ['boolean'],
            'audienceMembershipStatuses' => ['array'],
            'audienceMembershipStatuses.*' => ['string', Rule::in($this->availableMembershipStatuses)],
            'audienceMembershipTypeIds' => ['array'],
            'audienceMembershipTypeIds.*' => ['integer', 'exists:membership_types,id'],
            'audienceUserIds' => ['array'],
            'audienceUserIds.*' => ['integer', 'exists:users,id'],
            'includeAdmins' => ['boolean'],
            'audienceAccountSources' => ['array'],
            'audienceAccountSources.*' => ['string', Rule::in($this->availableAccountSources)],
            'audienceLocales' => ['array'],
            'audienceLocales.*' => ['string', Rule::in($this->availableLocales)],
            'audienceActiveState' => ['nullable', 'string', Rule::in(['any', 'active', 'inactive'])],
            'audienceLifetime' => ['nullable', 'string', Rule::in(['any', 'lifetime', 'non_lifetime'])],
            'audienceExpiringWindow' => ['nullable', 'string', Rule::in($this->availableExpiryWindows)],
            'audienceMissingDocuments' => ['boolean'],
            'deliveryEnvironment' => ['required', Rule::in(['production', 'staging', 'development'])],
            'attachments' => ['array'],
            'attachments.*.id' => ['nullable', 'integer'],
            'attachments.*.file_id' => ['nullable', 'integer'],
            'attachments.*.caption_en' => ['nullable', 'string', 'max:255'],
            'attachments.*.caption_ne' => ['nullable', 'string', 'max:255'],
            'attachments.*.upload' => ['nullable', 'file', 'max:4096'],
        ];

        if ($status === 'published') {
            $rules['bodyEn'][0] = 'required';
        }

        // KO is always optional (only en is required); rules exist only when the
        // language is active so an inactive KO input can never fail validation.
        if ($this->koActive) {
            $rules['titleKo'] = ['nullable', 'string', 'max:200'];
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
            'titleEn' => __('notices.admin.fields.title_en'),
            'titleNe' => __('notices.admin.fields.title_ne'),
            'bodyEn' => __('notices.admin.fields.body_en'),
            'bodyNe' => __('notices.admin.fields.body_ne'),
            'titleKo' => __('notices.admin.fields.title_ko'),
            'bodyKo' => __('notices.admin.fields.body_ko'),
            'validFrom' => __('notices.admin.fields.valid_from'),
            'validTo' => __('notices.admin.fields.valid_to'),
            'priority' => __('notices.admin.fields.priority'),
            'deliveryTiming' => __('notices.admin.fields.delivery_timing'),
            'scheduledFor' => __('notices.admin.fields.scheduled_for'),
            'channelInApp' => __('notices.admin.fields.channel_in_app'),
            'channelPush' => __('notices.admin.fields.channel_push'),
            'channelSms' => __('notices.admin.fields.channel_sms'),
            'channelEmail' => __('notices.admin.fields.channel_email'),
            'broadcastAll' => __('notices.admin.fields.audience_broadcast'),
            'audienceMembershipStatuses' => __('notices.admin.fields.audience_membership_status'),
            'audienceMembershipTypeIds' => __('notices.admin.fields.audience_membership_type'),
            'audienceUserIds' => __('notices.admin.fields.audience_users'),
            'includeAdmins' => __('notices.admin.fields.audience_include_admins'),
            'audienceAccountSources' => __('notices.admin.fields.audience_account_source'),
            'audienceAccountSources.*' => __('notices.admin.fields.audience_account_source'),
            'audienceLocales' => __('notices.admin.fields.audience_locales'),
            'audienceLocales.*' => __('notices.admin.fields.audience_locales'),
            'audienceActiveState' => __('notices.admin.fields.audience_active_state'),
            'audienceLifetime' => __('notices.admin.fields.audience_lifetime'),
            'audienceExpiringWindow' => __('notices.admin.fields.audience_expiring_window'),
            'audienceMissingDocuments' => __('notices.admin.fields.audience_missing_documents'),
            'deliveryEnvironment' => __('notices.admin.fields.delivery_environment'),
            'attachments.*.caption_en' => __('notices.admin.fields.attachment_caption_en'),
            'attachments.*.caption_ne' => __('notices.admin.fields.attachment_caption_ne'),
            'attachments.*.upload' => __('notices.admin.fields.attachment_file'),
            'shareScope' => __('suborgs.share_scope.label'),
            'shareTargets' => __('suborgs.share_scope.targets_label'),
        ];
    }

    /**
     * Sub-Orgs SP1 Phase A (Task 11): see NewsForm::defaultShareScope() --
     * identical rationale, applied to notices.
     */
    protected function defaultShareScope(): string
    {
        return $this->currentAdminIsMaster() ? Notice::SHARE_SCOPE_MASTER_ALL : Notice::SHARE_SCOPE_SUBORG_PRIVATE;
    }

    /**
     * SECURITY (fix wave, pre-merge): see NewsForm::currentAdminIsMaster()
     * for the full rationale -- identical fix, applied to notices.
     */
    protected function currentAdminIsMaster(): bool
    {
        return (bool) auth('admin')->user()?->isMasterAdmin();
    }

    /**
     * Sub-Orgs SP1 Phase A (Task 11): see NewsForm::shareScopeOptions() --
     * identical policy-gating rationale, applied to the 'notices' module.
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
                Notice::SHARE_SCOPE_MASTER_ALL => __('suborgs.share_scope.options.master_all'),
                Notice::SHARE_SCOPE_MASTER_SELECTED => __('suborgs.share_scope.options.master_selected'),
                Notice::SHARE_SCOPE_MASTER_ONLY => __('suborgs.share_scope.options.master_only'),
            ];
        }

        $options = [
            Notice::SHARE_SCOPE_SUBORG_PRIVATE => __('suborgs.share_scope.options.suborg_private'),
        ];

        if (SubOrgSharingPolicy::mode('notices', 'suborg_to_suborg') === 'allow') {
            $options[Notice::SHARE_SCOPE_SUBORG_SHARED] = __('suborgs.share_scope.options.suborg_shared');
        }

        if (in_array(SubOrgSharingPolicy::mode('notices', 'suborg_to_master'), ['allow', 'on_approval'], true)) {
            $options[Notice::SHARE_SCOPE_SUBMITTED_UP] = __('suborgs.share_scope.options.submitted_up');
        }

        return $options;
    }

    public function render(): View
    {
        return view('livewire.admin.cms.notice-form', [
            'isEdit' => $this->notice !== null,
            'selectedUsers' => $this->selectedUsers,
            'userSearchResults' => $this->userSearchResults,
            'shareScopeOptions' => $this->shareScopeOptions(),
            'shareTargetOptions' => $this->suborgsEnabled
                ? SubOrg::query()->withoutGlobalScopes()->orderBy('name_en')->pluck('name_en', 'id')->all()
                : [],
        ])->layout('layouts.dashboard', [
            'title' => $this->notice
                ? __('notices.admin.edit_title', ['title' => $this->notice->title_en])
                : __('notices.admin.create_title'),
        ]);
    }

    protected function buildAudienceSnapshot(): array
    {
        if ($this->broadcastAll) {
            return [
                'broadcast' => true,
                'membership_status' => [],
                'membership_type_ids' => [],
                'user_ids' => [],
                'include_admins' => false,
                'environment' => $this->deliveryEnvironment,
            ];
        }

        $statuses = array_values(array_filter($this->audienceMembershipStatuses, static fn ($status) => $status !== null && $status !== ''));
        $typeIds = array_values(array_map('intval', array_filter($this->audienceMembershipTypeIds, static fn ($id) => $id)));
        $userIds = array_values(array_unique(array_map('intval', array_filter($this->audienceUserIds, static fn ($id) => $id))));
        $accountSources = array_values(array_unique(array_filter(
            $this->audienceAccountSources,
            fn ($source) => in_array($source, $this->availableAccountSources, true)
        )));
        $locales = array_values(array_unique(array_filter(
            $this->audienceLocales,
            fn ($locale) => in_array($locale, $this->availableLocales, true)
        )));
        $expiringWindow = $this->audienceExpiringWindow && in_array($this->audienceExpiringWindow, $this->availableExpiryWindows, true)
            ? (int) $this->audienceExpiringWindow
            : null;

        $snapshot = [
            'membership_status' => $statuses,
            'membership_type_ids' => $typeIds,
            'user_ids' => $userIds,
            'include_admins' => $this->includeAdmins,
            'broadcast' => false,
            'environment' => $this->deliveryEnvironment,
        ];

        if (! empty($accountSources)) {
            $snapshot['account_source'] = $accountSources;
        }

        if (! empty($locales)) {
            $snapshot['preferred_locales'] = $locales;
        }

        if ($this->audienceActiveState !== 'any') {
            $snapshot['member_is_active'] = $this->audienceActiveState === 'active';
        }

        if ($this->audienceLifetime !== 'any') {
            $snapshot['member_is_lifetime'] = $this->audienceLifetime === 'lifetime';
        }

        if ($expiringWindow) {
            $snapshot['expiring_within_days'] = $expiringWindow;
        }

        if ($this->audienceMissingDocuments) {
            $snapshot['missing_documents'] = true;
        }

        return $snapshot;
    }

    protected function computeChannelMask(bool $inApp, bool $push, bool $sms, bool $email): int
    {
        $mask = 0;

        if ($inApp) {
            $mask |= 1;
        }
        if ($push) {
            $mask |= 2;
        }
        if ($sms) {
            $mask |= 4;
        }
        if ($email) {
            $mask |= NotificationDispatcher::CHANNEL_EMAIL;
        }

        return $mask;
    }

    protected function hydrateChannelMask(int $mask): void
    {
        $this->channelInApp = ($mask & 1) === 1;
        $this->channelPush = ($mask & 2) === 2;
        $this->channelSms = ($mask & 4) === 4;
        $this->channelEmail = ($mask & NotificationDispatcher::CHANNEL_EMAIL) === NotificationDispatcher::CHANNEL_EMAIL;
    }

    public function updatedUserSearch(): void
    {
        $this->performUserSearch();
    }

    public function addAudienceUser(int $userId): void
    {
        if (! User::query()->whereKey($userId)->exists()) {
            return;
        }

        if (! in_array($userId, $this->audienceUserIds, true)) {
            $this->audienceUserIds[] = $userId;
            $this->audienceUserIds = array_values(array_unique(array_map('intval', $this->audienceUserIds)));
        }

        $this->refreshSelectedUsers();
        $this->userSearch = '';
        $this->userSearchResults = [];
    }

    public function removeAudienceUser(int $userId): void
    {
        $this->audienceUserIds = array_values(array_filter(
            $this->audienceUserIds,
            static fn ($id) => (int) $id !== (int) $userId
        ));

        $this->refreshSelectedUsers();
    }

    private function performUserSearch(): void
    {
        $term = trim($this->userSearch);

        if ($term === '') {
            $this->userSearchResults = [];

            return;
        }

        $this->userSearchResults = User::query()
            ->select(['id', 'name', 'email'])
            ->with(['member:id,user_id,member_code'])
            ->where(function ($query) use ($term): void {
                $query->where('name', 'like', '%'.$term.'%')
                    ->orWhere('email', 'like', '%'.$term.'%')
                    ->orWhereHas('member', static function ($builder) use ($term): void {
                        $builder->where('member_code', 'like', '%'.$term.'%');
                    });
            })
            ->where('is_active', true)
            ->orderBy('name')
            ->limit(12)
            ->get()
            ->reject(fn (User $user) => in_array($user->id, $this->audienceUserIds, true))
            ->map(static function (User $user): array {
                return [
                    'id' => $user->id,
                    'name' => $user->name ?: __('notices.admin.fields.unnamed_user', ['id' => $user->id]),
                    'email' => $user->email,
                    'member_code' => $user->member?->member_code,
                ];
            })
            ->values()
            ->all();
    }

    private function refreshSelectedUsers(): void
    {
        if (empty($this->audienceUserIds)) {
            $this->selectedUsers = [];

            return;
        }

        $users = User::query()
            ->select(['id', 'name', 'email'])
            ->with(['member:id,user_id,member_code'])
            ->whereIn('id', $this->audienceUserIds)
            ->get()
            ->map(static function (User $user): array {
                return [
                    'id' => $user->id,
                    'name' => $user->name ?: __('notices.admin.fields.unnamed_user', ['id' => $user->id]),
                    'email' => $user->email,
                    'member_code' => $user->member?->member_code,
                ];
            })
            ->keyBy('id');

        $this->selectedUsers = array_values(array_map(
            static function ($id) use ($users): array {
                return $users->get($id, [
                    'id' => $id,
                    'name' => __('notices.admin.fields.unnamed_user', ['id' => $id]),
                    'email' => null,
                    'member_code' => null,
                ]);
            },
            $this->audienceUserIds
        ));
    }

    private function defaultEnvironment(): string
    {
        $env = config('app.env', 'production');

        return in_array($env, ['production', 'staging', 'development'], true) ? $env : 'production';
    }

    protected function deleteFile(File $file): void
    {
        Storage::disk($file->disk)->delete($file->path);
        $file->delete();
    }
}
