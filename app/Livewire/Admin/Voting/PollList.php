<?php

namespace App\Livewire\Admin\Voting;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Poll;
use App\Models\PollVote;
use App\Services\Audience\AudienceResolver;
use App\Services\Voting\PollNotifier;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class PollList extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    protected string $paginationTheme = 'tailwind';

    public string $search = '';

    public string $status = '';

    /** @var array<int,string> */
    protected $queryString = ['search', 'status'];

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'voting.view'), 403);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'status']);
        $this->resetPage();
    }

    /**
     * Audience size for a poll, resolved through the shared resolver so the
     * admin column matches exactly who the API treats as eligible.
     */
    public function audienceCount(Poll $poll): int
    {
        return app(AudienceResolver::class)->count($poll->audience_filters ?? []);
    }

    public function publish(int $pollId): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'voting.publish'), 403);

        $poll = Poll::query()->findOrFail($pollId);

        // Only a draft can be published; ignore already-published/closed polls.
        if ($poll->status !== Poll::STATUS_DRAFT) {
            return;
        }

        $poll->update([
            'status' => Poll::STATUS_PUBLISHED,
            'published_at' => now(),
        ]);

        app(PollNotifier::class)->notifyOpened($poll->fresh('options'));

        $this->toastSuccess(__('voting.flash.published'));
    }

    public function close(int $pollId): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'voting.close'), 403);

        $poll = Poll::query()->findOrFail($pollId);

        // Only an open (published) poll can be closed.
        if ($poll->status !== Poll::STATUS_PUBLISHED) {
            return;
        }

        $poll->update([
            'status' => Poll::STATUS_CLOSED,
            'closed_at' => now(),
        ]);

        $this->toastSuccess(__('voting.flash.closed'));
    }

    public function delete(int $pollId): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'voting.delete'), 403);

        $poll = Poll::query()->findOrFail($pollId);
        $poll->delete();

        $this->toastSuccess(__('voting.flash.deleted'));
    }

    public function render(): View
    {
        $polls = Poll::query()
            ->addSelect(['distinct_voters' => PollVote::query()
                ->selectRaw('COUNT(DISTINCT member_id)')
                ->whereColumn('poll_votes.poll_id', 'polls.id'),
            ])
            ->when($this->search !== '', function ($query): void {
                $query->where('title', 'like', '%'.$this->search.'%');
            })
            ->when($this->status !== '', function ($query): void {
                $query->where('status', $this->status);
            })
            ->orderByRaw("CASE status WHEN 'published' THEN 0 WHEN 'draft' THEN 1 ELSE 2 END")
            ->orderByDesc('id')
            ->paginate(15);

        $admin = auth('admin')->user();
        $can = [
            'create' => PermissionHelper::adminCan($admin, 'voting.create'),
            'update' => PermissionHelper::adminCan($admin, 'voting.update'),
            'publish' => PermissionHelper::adminCan($admin, 'voting.publish'),
            'close' => PermissionHelper::adminCan($admin, 'voting.close'),
            'delete' => PermissionHelper::adminCan($admin, 'voting.delete'),
            'view_results' => PermissionHelper::adminCan($admin, 'voting.view_results'),
        ];

        return view('livewire.admin.voting.poll-list', [
            'polls' => $polls,
            'can' => $can,
        ])->layout('layouts.dashboard');
    }
}
