<?php

namespace App\Livewire\Admin\Cms;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\BoardMember;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Admin list + lifecycle actions for board members.
 *
 * The NCDA mobile client renders the board roster from `GET /api/v1/board/members`
 * and each member's detail (bio / term / email / phone / socials) from
 * `GET /api/v1/board/members/{id}`. Those detail fields existed on the model but
 * had NO admin authoring surface, so every member's `bio`/`term`/`email` came
 * back null. This table (and its sibling BoardMemberForm) is that missing surface.
 */
class BoardMemberTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'board.manage'), 403);
    }

    public function publish(int $memberId): void
    {
        $this->guard();

        $member = BoardMember::query()->findOrFail($memberId);
        $member->forceFill([
            'publish_status' => 'published',
            'published_at' => $member->published_at ?? now(),
        ])->save();

        $this->toastSuccess(__('cms.board.notifications.published'));
    }

    public function archive(int $memberId): void
    {
        $this->guard();

        $member = BoardMember::query()->findOrFail($memberId);
        $member->forceFill([
            'publish_status' => 'archived',
            'published_at' => null,
        ])->save();

        $this->toastSuccess(__('cms.board.notifications.archived'));
    }

    public function markDraft(int $memberId): void
    {
        $this->guard();

        $member = BoardMember::query()->findOrFail($memberId);
        $member->forceFill([
            'publish_status' => 'draft',
            'published_at' => null,
        ])->save();

        $this->toastSuccess(__('cms.board.notifications.drafted'));
    }

    public function delete(int $memberId): void
    {
        $this->guard();

        BoardMember::query()->findOrFail($memberId)->delete();

        $this->toastSuccess(__('cms.board.notifications.deleted'));
    }

    public function render(): View
    {
        $members = BoardMember::query()
            ->orderBy('order_index')
            ->orderByDesc('id')
            ->paginate(15);

        return view('livewire.admin.cms.board-member-table', [
            'members' => $members,
        ])->layout('layouts.dashboard', [
            'title' => __('nav.admin.board_members'),
        ]);
    }

    private function guard(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'board.manage'), 403);
    }
}
