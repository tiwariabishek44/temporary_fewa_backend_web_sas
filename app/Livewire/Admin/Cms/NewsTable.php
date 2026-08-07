<?php

namespace App\Livewire\Admin\Cms;

use App\Events\NewsPublished;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\News;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Sub-Orgs SP1 Phase A (Task W / wrap): master-only full-management screen.
 *
 * News carries the SubOrgScope global scope (via BelongsToSubOrg), but that
 * scope keys off current_sub_org() -- the REQUEST HOST's suborg -- not the
 * acting admin's own admin_users.sub_org_id. This admin screen is served on
 * the master host, so the scope is always a no-op here regardless of who's
 * looking: a suborg-scoped admin granted cms.news.manage would otherwise see
 * and edit every suborg's + master's news through this table. Phase A's
 * stance is that suborg staff don't manage content yet (that's a later
 * phase), so this screen is gated master-only, mirroring the isMasterAdmin()
 * guard used by SubOrgTable/SharingPolicyPage/ContentApprovalQueue.
 * Zero-impact: every current admin has sub_org_id === null (isMasterAdmin()
 * true), so this guard is a no-op today.
 */
class NewsTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        $this->guardMasterOnly();
    }

    public function publish(int $newsId): void
    {
        $this->guardMasterOnly();
        $this->assertCanPublish();

        $news = News::query()->findOrFail($newsId);
        $wasPublished = $news->publish_status === 'published';
        $news->forceFill([
            'publish_status' => 'published',
            'published_at' => $news->published_at ?? now(),
        ])->save();

        if (! $wasPublished) {
            NewsPublished::dispatch($news->fresh());
        }

        $this->toastSuccess(__('news.admin.notifications.published'));
    }

    public function archive(int $newsId): void
    {
        $this->guardMasterOnly();

        $news = News::query()->findOrFail($newsId);
        $news->forceFill([
            'publish_status' => 'archived',
            'published_at' => null,
        ])->save();

        $this->toastSuccess(__('news.admin.notifications.archived'));
    }

    public function markDraft(int $newsId): void
    {
        $this->guardMasterOnly();

        $news = News::query()->findOrFail($newsId);
        $news->forceFill([
            'publish_status' => 'draft',
        ])->save();

        $this->toastSuccess(__('news.admin.notifications.drafted'));
    }

    public function toggleFeatured(int $newsId): void
    {
        $this->guardMasterOnly();

        $news = News::query()->findOrFail($newsId);
        $news->forceFill([
            'is_featured' => ! $news->is_featured,
        ])->save();

        $message = $news->is_featured
            ? __('news.admin.notifications.featured_on')
            : __('news.admin.notifications.featured_off');

        $this->toastSuccess($message);
    }

    public function render(): View
    {
        $newsItems = News::query()
            ->with('author')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(12);

        return view('livewire.admin.cms.news-table', [
            'newsItems' => $newsItems,
        ]);
    }

    private function assertCanPublish(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'cms.news.publish')) {
            throw ValidationException::withMessages([
                'status' => __('permissions.messages.generic', ['permission' => 'cms.news.publish']),
            ]);
        }
    }

    private function guardMasterOnly(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.news.manage'), 403);
        abort_unless((bool) auth('admin')->user()?->isMasterAdmin(), 403);
    }
}
