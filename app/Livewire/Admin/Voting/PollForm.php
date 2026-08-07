<?php

namespace App\Livewire\Admin\Voting;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\MembershipType;
use App\Models\Poll;
use App\Models\PollOption;
use App\Models\User;
use App\Services\Audience\AudienceResolver;
use App\Services\Voting\PollNotifier;
use App\Support\Permissions\PermissionHelper;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class PollForm extends Component
{
    use InteractsWithToasts;

    public ?int $pollId = null;

    public string $title = '';

    public ?string $description = null;

    public int $maxSelections = 1;

    public bool $allowRevote = false;

    public ?string $opensAt = null;

    public ?string $closesAt = null;

    /**
     * Options repeater. Each entry: ['label' => string].
     *
     * @var array<int,array{label:string}>
     */
    public array $options = [
        ['label' => ''],
        ['label' => ''],
    ];

    // --- Audience picker (subset of the notice vocabulary) ---

    public bool $broadcastAll = true;

    /** @var array<int,string> */
    public array $audienceMembershipStatuses = [];

    /** @var array<int,int> */
    public array $audienceMembershipTypeIds = [];

    /** @var array<int,int> */
    public array $audienceUserIds = [];

    public string $userSearch = '';

    /** @var array<int,array<string,mixed>> */
    public array $userSearchResults = [];

    /** @var array<int,array<string,mixed>> */
    public array $selectedUsers = [];

    /** @var array<int,array{id:int,name:string}> */
    public array $membershipTypeOptions = [];

    /** @var array<int,string> */
    public array $availableMembershipStatuses = ['active', 'pending', 'expired', 'suspended'];

    /** Live estimate of how many members can vote with the current audience. */
    public int $eligibleCount = 0;

    public function mount(Poll|int|null $poll = null): void
    {
        $resolved = null;

        if ($poll instanceof Poll) {
            $resolved = $poll->loadMissing('options');
        } elseif ($poll) {
            $resolved = Poll::query()->with('options')->findOrFail($poll);
        }

        // Editing an existing draft requires update; creating requires create.
        $ability = $resolved && $resolved->exists ? 'voting.update' : 'voting.create';
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), $ability), 403);

        $this->membershipTypeOptions = MembershipType::query()
            ->orderBy('name_en')
            ->orderBy('id')
            ->get()
            ->map(static fn (MembershipType $type): array => [
                'id' => $type->id,
                'name' => $type->name_en ?: ($type->name_ne ?: 'Type #'.$type->id),
            ])->all();

        if ($resolved && $resolved->exists) {
            $this->pollId = $resolved->id;
            $this->title = $resolved->title;
            $this->description = $resolved->description;
            $this->maxSelections = (int) $resolved->max_selections;
            $this->allowRevote = (bool) $resolved->allow_revote;
            $this->opensAt = $resolved->opens_at?->timezone('Asia/Kathmandu')->format('Y-m-d\TH:i');
            $this->closesAt = $resolved->closes_at?->timezone('Asia/Kathmandu')->format('Y-m-d\TH:i');

            $options = $resolved->options->map(static fn (PollOption $option): array => ['label' => $option->label])->values()->all();
            $this->options = count($options) >= 2 ? $options : array_pad($options, 2, ['label' => '']);

            $filters = $resolved->audience_filters ?? [];
            $this->broadcastAll = (bool) ($filters['broadcast'] ?? empty(array_filter($filters)));
            $this->audienceMembershipStatuses = array_values($filters['membership_status'] ?? []);
            $this->audienceMembershipTypeIds = array_map('intval', $filters['membership_type_ids'] ?? []);
            $this->audienceUserIds = array_map('intval', $filters['user_ids'] ?? []);
        }

        $this->refreshSelectedUsers();
        $this->recomputeEligibleCount();
    }

    // --- Reactive recompute hooks ---

    public function updatedBroadcastAll(): void
    {
        $this->recomputeEligibleCount();
    }

    public function updatedAudienceMembershipStatuses(): void
    {
        $this->recomputeEligibleCount();
    }

    public function updatedAudienceMembershipTypeIds(): void
    {
        $this->recomputeEligibleCount();
    }

    public function updatedUserSearch(): void
    {
        $this->performUserSearch();
    }

    // --- Options repeater ---

    public function addOption(): void
    {
        $this->options[] = ['label' => ''];
    }

    public function removeOption(int $index): void
    {
        if (count($this->options) <= 2) {
            return;
        }

        unset($this->options[$index]);
        $this->options = array_values($this->options);
    }

    public function moveOption(int $index, string $direction): void
    {
        $target = $direction === 'up' ? $index - 1 : $index + 1;

        if (! isset($this->options[$index], $this->options[$target])) {
            return;
        }

        [$this->options[$index], $this->options[$target]] = [$this->options[$target], $this->options[$index]];
        $this->options = array_values($this->options);
    }

    // --- Audience users ---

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
        $this->recomputeEligibleCount();
    }

    public function removeAudienceUser(int $userId): void
    {
        $this->audienceUserIds = array_values(array_filter(
            $this->audienceUserIds,
            static fn ($id) => (int) $id !== (int) $userId,
        ));

        $this->refreshSelectedUsers();
        $this->recomputeEligibleCount();
    }

    // --- Persistence ---

    public function saveDraft(): void
    {
        $this->persist(Poll::STATUS_DRAFT);
    }

    public function publish(): void
    {
        $this->persist(Poll::STATUS_PUBLISHED);
    }

    /**
     * Build the audience_filters JSON the AudienceResolver understands.
     *
     * @return array<string,mixed>
     */
    public function buildAudienceFilters(): array
    {
        if ($this->broadcastAll) {
            return ['broadcast' => true];
        }

        $statuses = array_values(array_filter(
            $this->audienceMembershipStatuses,
            fn ($status) => in_array($status, $this->availableMembershipStatuses, true),
        ));
        $typeIds = array_values(array_unique(array_map('intval', array_filter($this->audienceMembershipTypeIds, static fn ($id) => $id))));
        $userIds = array_values(array_unique(array_map('intval', array_filter($this->audienceUserIds, static fn ($id) => $id))));

        $filters = ['broadcast' => false];

        if (! empty($statuses)) {
            $filters['membership_status'] = $statuses;
        }
        if (! empty($typeIds)) {
            $filters['membership_type_ids'] = $typeIds;
        }
        if (! empty($userIds)) {
            $filters['user_ids'] = $userIds;
        }

        return $filters;
    }

    public function render(): View
    {
        return view('livewire.admin.voting.poll-form')->layout('layouts.dashboard');
    }

    private function persist(string $status): void
    {
        $ability = $this->pollId ? 'voting.update' : 'voting.create';
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), $ability), 403);

        if ($status === Poll::STATUS_PUBLISHED) {
            abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'voting.publish'), 403);
        }

        $this->normalizeOptions();

        if (! $this->passesValidation()) {
            return;
        }

        $opensAt = $this->parseKathmandu($this->opensAt);
        $closesAt = $this->parseKathmandu($this->closesAt);

        $labels = array_values(array_filter(array_map(
            static fn (array $option): string => trim((string) ($option['label'] ?? '')),
            $this->options,
        ), static fn (string $label) => $label !== ''));

        $poll = DB::transaction(function () use ($status, $opensAt, $closesAt, $labels): Poll {
            $poll = $this->pollId
                ? Poll::query()->findOrFail($this->pollId)
                : new Poll;

            $poll->title = trim($this->title);
            $poll->description = $this->description !== null && trim($this->description) !== '' ? trim($this->description) : null;
            $poll->max_selections = max(1, $this->maxSelections);
            $poll->allow_revote = $this->allowRevote;
            $poll->audience_filters = $this->buildAudienceFilters();
            $poll->opens_at = $opensAt;
            $poll->closes_at = $closesAt;

            if (! $poll->exists) {
                $poll->created_by_admin_user_id = auth('admin')->id();
                $poll->status = Poll::STATUS_DRAFT;
            }

            if ($status === Poll::STATUS_PUBLISHED && $poll->status !== Poll::STATUS_PUBLISHED) {
                $poll->status = Poll::STATUS_PUBLISHED;
                $poll->published_at = now();
            }

            $poll->save();

            // Replace options (delete-and-recreate keeps ordering simple).
            $poll->options()->delete();
            foreach ($labels as $sortOrder => $label) {
                $poll->options()->create([
                    'label' => $label,
                    'sort_order' => $sortOrder,
                ]);
            }

            return $poll;
        });

        $this->pollId = $poll->id;

        if ($status === Poll::STATUS_PUBLISHED) {
            app(PollNotifier::class)->notifyOpened($poll->fresh('options'));
            $this->toastSuccess(__('voting.flash.published'));
        } else {
            $this->toastSuccess(__('voting.flash.draft_saved'));
        }

        $this->redirect(route('admin.voting.index'));
    }

    private function normalizeOptions(): void
    {
        $this->options = array_values(array_map(
            static fn ($option): array => ['label' => trim((string) ($option['label'] ?? ''))],
            $this->options,
        ));

        if (count($this->options) < 2) {
            $this->options = array_pad($this->options, 2, ['label' => '']);
        }
    }

    /**
     * Validate the form. Adds errors to the bag and returns false on failure
     * (so the caller can abort) rather than throwing, keeping control flow
     * explicit and the error bag assertable in tests.
     */
    private function passesValidation(): bool
    {
        $this->resetErrorBag();
        $valid = true;

        if (trim($this->title) === '') {
            $this->addError('title', __('voting.validation_title_required'));
            $valid = false;
        }

        if ($this->maxSelections < 1) {
            $this->addError('maxSelections', __('voting.validation_max_selections_min'));
            $valid = false;
        }

        $nonEmpty = array_values(array_filter(
            $this->options,
            static fn (array $option) => trim((string) ($option['label'] ?? '')) !== '',
        ));
        if (count($nonEmpty) < 2) {
            $this->addError('options', __('voting.validation_options_min'));
            $valid = false;
        }

        if ($this->opensAt && $this->closesAt) {
            $opens = $this->parseKathmandu($this->opensAt);
            $closes = $this->parseKathmandu($this->closesAt);
            if ($opens && $closes && $closes->lte($opens)) {
                $this->addError('closesAt', __('voting.validation_closes_after_opens'));
                $valid = false;
            }
        }

        return $valid;
    }

    /**
     * datetime-local strings carry no timezone. The admin enters them in Nepal
     * time (Asia/Kathmandu); parse there and convert to UTC for storage so the
     * naive value is not silently shifted by 5h45m (project rule
     * datetime_local_kathmandu — app.timezone is UTC).
     */
    private function parseKathmandu(?string $value): ?Carbon
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return Carbon::parse($value, 'Asia/Kathmandu')->utc();
    }

    private function recomputeEligibleCount(): void
    {
        $this->eligibleCount = app(AudienceResolver::class)->count($this->buildAudienceFilters());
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
            ->where('is_admin', false)
            ->orderBy('name')
            ->limit(12)
            ->get()
            ->reject(fn (User $user) => in_array($user->id, $this->audienceUserIds, true))
            ->map(static fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name ?: ('User #'.$user->id),
                'email' => $user->email,
                'member_code' => $user->member?->member_code,
            ])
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
            ->map(static fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name ?: ('User #'.$user->id),
                'email' => $user->email,
                'member_code' => $user->member?->member_code,
            ])
            ->keyBy('id');

        $this->selectedUsers = array_values(array_map(
            static fn ($id) => $users->get($id, ['id' => $id, 'name' => 'User #'.$id, 'email' => null, 'member_code' => null]),
            $this->audienceUserIds,
        ));
    }
}
