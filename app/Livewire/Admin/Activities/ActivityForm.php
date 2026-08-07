<?php

namespace App\Livewire\Admin\Activities;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Activity;
use App\Models\ActivityCategory;
use App\Models\Member;
use App\Models\SubOrg;
use App\Models\SubOrgSharingPolicy;
use App\Rules\ApproximateAspectRatio;
use App\Services\Activities\ActivityService;
use App\Support\Activities\StoresActivityImages;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class ActivityForm extends Component
{
    use InteractsWithToasts;
    use StoresActivityImages;
    use WithFileUploads;

    // ── Locked scalar ──────────────────────────────────────────────────────
    #[Locked]
    public ?int $activityId = null;

    // ── Scalar form fields ─────────────────────────────────────────────────
    public ?int $activity_category_id = null;

    public string $title_en = '';

    public ?string $title_ne = null;

    public ?string $description_en = null;

    public ?string $description_ne = null;

    // Layer B/C (dynamic i18n): KO slots for title/description. Rendered/
    // validated only when 'ko' is an ACTIVE registry language
    // (Settings::supportedLocales()); values persist into the canonical
    // `title`/`description` JSON columns and surface via the `*_ko` generated
    // columns.
    public ?string $title_ko = null;

    public ?string $description_ko = null;

    public bool $koActive = false;

    public ?string $event_date = null;

    public bool $is_published = false;

    // ── Banner ─────────────────────────────────────────────────────────────
    /** Current persisted banner File id (nullable). */
    public ?int $banner_file_id = null;

    /** Newly uploaded banner (Livewire temporary upload). */
    public $bannerUpload = null;

    // ── Gallery ────────────────────────────────────────────────────────────
    /**
     * Each row: ['file_id' => int, 'caption_en' => ?string, 'caption_ne' => ?string, 'sort_order' => int].
     * Populated on edit + extended by new uploads.
     *
     * @var array<int, array{file_id:int,caption_en:?string,caption_ne:?string,sort_order:int}>
     */
    public array $galleryRows = [];

    /** Pending gallery uploads (Livewire temporary uploads). */
    public array $galleryUploads = [];

    // ── Member tags ────────────────────────────────────────────────────────
    /**
     * Each row: ['member_id' => ?int, 'name' => string, 'sort_order' => int].
     *
     * @var array<int, array{member_id:?int,name:string,sort_order:int}>
     */
    public array $tags = [];

    /** Live search term for the member picker. */
    public string $memberSearch = '';

    /**
     * Sub-Orgs SP1 Phase B (Task 16): per-item share-scope control, only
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
     * Sub-Orgs SP1 Phase B (Task 16): master-only guard, mirroring
     * EventForm's Phase B gate -- there are no suborg-scoped content admins
     * in Phase A/B (that's SP2), so blocking this form for a suborg-scoped
     * admin is zero-impact today (every current admin has sub_org_id ===
     * null / isMasterAdmin() true) and keeps the create/edit surface
     * consistent with NewsForm/EventForm/PressReleaseForm.
     */
    public function mount(?int $activityId = null): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'activities.manage')) {
            abort(403);
        }
        abort_unless($this->currentAdminIsMaster(), 403);

        $resolvedActivity = null;

        if ($activityId !== null) {
            $model = Activity::with(['photos', 'members.member.user'])->find($activityId);
            if ($model === null) {
                abort(404);
            }
            $resolvedActivity = $model;

            $this->activityId = $model->id;
            $this->activity_category_id = $model->activity_category_id;
            $this->title_en = $model->title_en ?? '';
            $this->title_ne = $model->title_ne;
            $this->description_en = $model->description_en;
            $this->description_ne = $model->description_ne;
            $this->title_ko = $model->title_ko;
            $this->description_ko = $model->description_ko;
            $this->event_date = $model->event_date?->format('Y-m-d');
            $this->is_published = (bool) $model->is_published;
            $this->banner_file_id = $model->banner_file_id;

            // Hydrate gallery rows from activity_photos
            foreach ($model->photos as $i => $photo) {
                $this->galleryRows[] = [
                    'file_id' => $photo->file_id,
                    'caption_en' => $photo->caption_en,
                    'caption_ne' => $photo->caption_ne,
                    'sort_order' => $photo->sort_order ?? $i,
                ];
            }

            // Hydrate member tags
            foreach ($model->members as $i => $mt) {
                $this->tags[] = [
                    'member_id' => $mt->member_id,
                    'name' => $mt->member_id ? ($mt->displayName()) : ($mt->name ?? ''),
                    'sort_order' => $mt->sort_order ?? $i,
                ];
            }
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);

        $this->suborgsEnabled = Settings::isModuleEnabled('suborgs');

        if ($this->suborgsEnabled) {
            $this->isMasterAdmin = $this->currentAdminIsMaster();
            $this->shareScope = $resolvedActivity?->share_scope ?? $this->defaultShareScope();
            $this->shareTargets = $resolvedActivity?->share_targets ?? [];
        }
    }

    public function updatedGalleryUploads(): void
    {
        // Validate size (max 8 MB each)
        $this->validate([
            'galleryUploads.*' => ['image', 'max:8192'],
        ]);
    }

    public function updatedBannerUpload(): void
    {
        // Validate size (max 8 MB) + ~16:9 aspect ratio (brief requirement).
        $this->validate([
            'bannerUpload' => ['image', 'max:8192', new ApproximateAspectRatio(16 / 9)],
        ]);
    }

    public function addTag(): void
    {
        $this->tags[] = [
            'member_id' => null,
            'name' => '',
            'sort_order' => count($this->tags),
        ];
    }

    public function removeTag(int $index): void
    {
        array_splice($this->tags, $index, 1);
        // Re-sequence sort_order
        foreach ($this->tags as $i => &$tag) {
            $tag['sort_order'] = $i;
        }
    }

    public function removeGalleryRow(int $index): void
    {
        array_splice($this->galleryRows, $index, 1);
        foreach ($this->galleryRows as $i => &$row) {
            $row['sort_order'] = $i;
        }
    }

    /**
     * @return list<array{id:int,name:string}>
     */
    public function getSearchedMembersProperty(): array
    {
        if (strlen(trim($this->memberSearch)) < 2) {
            return [];
        }

        return Member::whereHas('user', fn ($q) => $q->where('name', 'like', '%'.trim($this->memberSearch).'%'))
            ->with('user')
            ->limit(10)
            ->get()
            ->map(fn ($m) => ['id' => $m->id, 'name' => $m->user->name])
            ->toArray();
    }

    /**
     * Add a linked-member tag from the search dropdown. Resolves the member
     * server-side (id only) so names with &/</> are never corrupted through a
     * JS string argument, and appends a NEW tag slot (the previous off-by-one
     * passed count($tags) as the index, which never existed → click did
     * nothing). Display name resolves later via the linked member.
     */
    public function selectMember(int $memberId): void
    {
        $member = Member::with('user')->find($memberId);
        if (! $member) {
            return;
        }

        // Guard: skip if this member is already tagged (prevents duplicate entries)
        if (collect($this->tags)->contains('member_id', $memberId)) {
            $this->memberSearch = '';

            return;
        }

        $this->tags[] = [
            'member_id' => $member->id,
            'name' => '',
            'sort_order' => count($this->tags),
        ];

        $this->memberSearch = '';
    }

    /**
     * Move a gallery row up (-1) or down (+1), swapping with its neighbour and
     * renumbering sort_order. No-op at the list boundaries.
     */
    public function moveGalleryRow(int $index, int $direction): void
    {
        $this->swapAndRenumber($this->galleryRows, $index, $direction);
    }

    /**
     * Move a member tag up (-1) or down (+1), swapping with its neighbour and
     * renumbering sort_order. No-op at the list boundaries.
     */
    public function moveTag(int $index, int $direction): void
    {
        $this->swapAndRenumber($this->tags, $index, $direction);
    }

    /**
     * Swap entry $index with its neighbour in $direction, then renumber
     * sort_order across the whole list so it stays 0..n-1.
     *
     * @param  array<int, array<string, mixed>>  $list
     */
    private function swapAndRenumber(array &$list, int $index, int $direction): void
    {
        $target = $index + $direction;
        if ($index < 0 || $index >= count($list) || $target < 0 || $target >= count($list)) {
            return;
        }

        [$list[$index], $list[$target]] = [$list[$target], $list[$index]];

        foreach ($list as $i => &$row) {
            $row['sort_order'] = $i;
        }
    }

    public function save(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'activities.manage')) {
            abort(403);
        }

        // Sub-Orgs SP1 Phase B (Task 16): mount() gates entry, but save() is a
        // separate Livewire action request that doesn't re-run mount() --
        // re-check here so a suborg-scoped admin can't call the action
        // directly (e.g. via a forged Livewire request) and skip the gate.
        abort_unless($this->currentAdminIsMaster(), 403);

        // Validate scalar fields
        $rules = app(ActivityService::class)->rules();

        // KO is always optional (only title_en is required); rules exist only
        // when the language is active so an inactive KO input can never fail.
        if ($this->koActive) {
            $rules['title_ko'] = ['nullable', 'string', 'max:200'];
            $rules['description_ko'] = ['nullable', 'string'];
        }

        if ($this->suborgsEnabled) {
            $rules['shareScope'] = ['required', 'string', Rule::in(array_keys($this->shareScopeOptions()))];
            $rules['shareTargets'] = ['array'];
            $rules['shareTargets.*'] = ['integer', Rule::exists('sub_orgs', 'id')];
        }

        $this->validate($rules);

        // Persist banner upload if present
        $bannerId = $this->bannerUpload
            ? $this->persistActivityBanner()
            : $this->banner_file_id;

        // Persist any new gallery uploads and merge with existing rows
        $newFileIds = $this->storeGalleryUploads();
        $nextSort = count($this->galleryRows);
        foreach ($newFileIds as $fileId) {
            $this->galleryRows[] = [
                'file_id' => $fileId,
                'caption_en' => null,
                'caption_ne' => null,
                'sort_order' => $nextSort++,
            ];
        }

        $existing = $this->activityId !== null ? Activity::find($this->activityId) : null;

        $payload = [
            'activity_category_id' => $this->activity_category_id ?: null,
            'title_en' => $this->title_en,
            'title_ne' => $this->title_ne ?: null,
            'description_en' => $this->description_en ?: null,
            'description_ne' => $this->description_ne ?: null,
            'event_date' => $this->event_date ?: null,
            'banner_file_id' => $bannerId,
            'is_published' => $this->is_published,
            'photos' => $this->galleryRows,
            'members' => array_filter($this->tags, fn ($t) => $t['member_id'] || trim($t['name'] ?? '') !== ''),
        ];

        // Only forward KO when the language is active; the service preserves the
        // existing KO value when the key is absent (never wipes on toggle-off).
        if ($this->koActive) {
            $payload['title_ko'] = $this->title_ko ?: null;
            $payload['description_ko'] = $this->description_ko ?: null;
        }

        if ($this->suborgsEnabled) {
            $payload['share_scope'] = $this->shareScope;
            $payload['share_targets'] = in_array($this->shareScope, [Activity::SHARE_SCOPE_MASTER_SELECTED, Activity::SHARE_SCOPE_SUBORG_SHARED], true)
                ? array_values(array_map('intval', $this->shareTargets ?? []))
                : null;
        }

        app(ActivityService::class)->save($payload, $existing);

        $this->toastSuccess(__('activities.activity_saved'));

        $this->redirect(route('admin.activities.index'), navigate: true);
    }

    public function delete(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'activities.manage')) {
            abort(403);
        }

        if ($this->activityId === null) {
            return;
        }

        $model = Activity::find($this->activityId);
        if ($model === null) {
            return;
        }

        $model->delete();

        $this->toastSuccess(__('activities.activity_deleted'));

        $this->redirect(route('admin.activities.index'), navigate: true);
    }

    /**
     * Sub-Orgs SP1 Phase B (Task 16): the acting admin's default share_scope
     * when authoring a new item -- a master admin (no sub_org_id) defaults
     * to broadcasting everywhere; a suborg-scoped admin defaults to private
     * (not shared with siblings or master unless explicitly changed).
     * Mirrors EventForm::defaultShareScope() exactly.
     */
    protected function defaultShareScope(): string
    {
        return $this->currentAdminIsMaster() ? Activity::SHARE_SCOPE_MASTER_ALL : Activity::SHARE_SCOPE_SUBORG_PRIVATE;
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
     * admin type + the 'activities' module's SubOrgSharingPolicy directions.
     * Mirrors EventForm::shareScopeOptions() exactly, swapping the 'events'
     * policy-module lookups for 'activities'.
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
                Activity::SHARE_SCOPE_MASTER_ALL => __('suborgs.share_scope.options.master_all'),
                Activity::SHARE_SCOPE_MASTER_SELECTED => __('suborgs.share_scope.options.master_selected'),
                Activity::SHARE_SCOPE_MASTER_ONLY => __('suborgs.share_scope.options.master_only'),
            ];
        }

        $options = [
            Activity::SHARE_SCOPE_SUBORG_PRIVATE => __('suborgs.share_scope.options.suborg_private'),
        ];

        if (SubOrgSharingPolicy::mode('activities', 'suborg_to_suborg') === 'allow') {
            $options[Activity::SHARE_SCOPE_SUBORG_SHARED] = __('suborgs.share_scope.options.suborg_shared');
        }

        if (in_array(SubOrgSharingPolicy::mode('activities', 'suborg_to_master'), ['allow', 'on_approval'], true)) {
            $options[Activity::SHARE_SCOPE_SUBMITTED_UP] = __('suborgs.share_scope.options.submitted_up');
        }

        return $options;
    }

    public function render(): View
    {
        $categories = ActivityCategory::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('livewire.admin.activities.activity-form', [
            'categories' => $categories,
            'searchedMembers' => $this->getSearchedMembersProperty(),
            'shareScopeOptions' => $this->shareScopeOptions(),
            'shareTargetOptions' => $this->suborgsEnabled
                ? SubOrg::query()->withoutGlobalScopes()->orderBy('name_en')->pluck('name_en', 'id')->all()
                : [],
        ])->layout('layouts.dashboard');
    }
}
