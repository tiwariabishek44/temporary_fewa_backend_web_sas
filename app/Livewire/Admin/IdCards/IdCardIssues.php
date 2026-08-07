<?php

namespace App\Livewire\Admin\IdCards;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\BoardMember;
use App\Models\FoundingMember;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Services\IdCards\IssueService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * "Generated cards" tab — a GALLERY of the real rendered card fronts.
 *
 * A tenant-wide, paginated grid of ALL generated ID cards across every template
 * (the per-template generator lives in IdCardGenerator). It used to be a table of
 * serials; admins want to SEE the cards, so every tile is the actual front render
 * streamed through the gated `admin.id-cards.view` route, with the recipient's
 * name, serial, lifecycle state (Current / Superseded / Revoked) and render state
 * (Pending / Rendering / Ready / Failed) underneath.
 *
 * Three things on this screen are subtler than they look:
 *
 *  1. CACHE-BUSTING. Under row-reuse an issue's id is STABLE across regenerates
 *     (a regenerate refreshes the row in place — same id, same serial, same URL),
 *     and IdCardDownloadController sends `Cache-Control: private, max-age=300`.
 *     Without a version stamp the browser would keep showing the OLD card for five
 *     minutes after the single most likely action on this screen (regenerate to fix
 *     a typo). Every card URL therefore carries `?v={id}-{updated_at}` — see
 *     versionStamp(). Any in-place refresh or finalize() touches `updated_at`, so
 *     the stamp — and the URL — changes exactly when the bytes do.
 *
 *  2. POLLING. Card images are private-disk PNGs streamed through PHP. An idle
 *     gallery that polled would re-stream 15 of them every few seconds, so the
 *     poll is armed ONLY when a card on the CURRENT page is pending/rendering
 *     ($hasInFlightRenders).
 *
 *  3. RECIPIENT NAMES. Resolving them per tile (IdCardIssue::recipient() does a
 *     fresh find() with an eager-loaded user) was 15 queries per render — re-run on
 *     every poll tick. resolveRecipientNames() does at most ONE query per recipient
 *     TYPE per page instead.
 *
 * Bulk actions:
 *  - Download ZIP  — front/back PNGs of the selected GENERATED issues.
 *  - Regenerate    — IssueService::regenerateForIssue(), DEDUPED BY RECIPIENT (see
 *                    bulkRegenerate: N rows of one member collapse to ONE job).
 *  - Revoke        — IssueService::revokeIssue() per selected issue.
 *
 * Gated on `id_cards.generate` (page route + every mutating action).
 */
class IdCardIssues extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    private const PER_PAGE = 15;

    #[Url(except: '')]
    public string $search = '';

    /** all | current | superseded | revoked */
    #[Url(except: 'current')]
    public string $statusFilter = 'current';

    #[Url(except: null)]
    public ?int $templateFilter = null;

    /** @var array<int, int> */
    public array $selectedIssueIds = [];

    public bool $selectAll = false;

    /** @var array<int, array{id:int,name:string}> */
    public array $templateOptions = [];

    /** The issue whose front+back the View modal is showing (null = closed). */
    public ?int $viewIssueId = null;

    /** @var array<string, mixed>|null Header/footer data for the View modal. */
    public ?array $viewMeta = null;

    protected string $paginationTheme = 'tailwind';

    public function mount(): void
    {
        $this->guard();

        $this->templateOptions = IdCardTemplate::query()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (IdCardTemplate $t) => ['id' => $t->id, 'name' => $t->name])
            ->all();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function updatingTemplateFilter(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }

    public function toggleSelect(int $issueId): void
    {
        if (in_array($issueId, $this->selectedIssueIds, true)) {
            $this->selectedIssueIds = array_values(array_diff($this->selectedIssueIds, [$issueId]));
        } else {
            $this->selectedIssueIds[] = $issueId;
        }

        $pageIds = $this->currentPageIds();
        $this->selectAll = ! empty($pageIds) && count(array_intersect($pageIds, $this->selectedIssueIds)) === count($pageIds);
    }

    public function toggleSelectAll(): void
    {
        $pageIds = $this->currentPageIds();

        if (! empty($pageIds) && count(array_intersect($pageIds, $this->selectedIssueIds)) === count($pageIds)) {
            // Everything on this page is selected → clear just this page's rows.
            $this->selectedIssueIds = array_values(array_diff($this->selectedIssueIds, $pageIds));
            $this->selectAll = false;
        } else {
            $this->selectedIssueIds = array_values(array_unique(array_merge($this->selectedIssueIds, $pageIds)));
            $this->selectAll = true;
        }
    }

    public function clearSelection(): void
    {
        $this->selectedIssueIds = [];
        $this->selectAll = false;
    }

    /**
     * Open the View modal for one card — BOTH faces (front + back), plus the
     * per-side download links the old table row carried.
     *
     * Mirrors IdCardGenerator::openPreview() so the two tabs behave identically.
     */
    public function openView(int $issueId): void
    {
        $this->guard();

        $issue = IdCardIssue::query()->with('template')->find($issueId);

        // Gate on the BYTES, not on render_status. A refresh keeps file_id while
        // render_status goes pending/failed, and that previous card is still what the
        // member is served — refusing to open it would leave the admin unable to view
        // or download a card that demonstrably exists (and, via the sole-card guard,
        // unable to delete it either). A row with no file has genuinely nothing to show.
        if (! $issue || ! $issue->file_id) {
            $this->toastError(__('This card has not been rendered yet.'));

            return;
        }

        $names = $this->resolveRecipientNames(collect([$issue]));

        $this->viewIssueId = $issue->id;
        $this->viewMeta = [
            'id' => $issue->id,
            'serial' => (string) $issue->serial,
            'recipient_name' => $names[$issue->id] ?? __('Unknown'),
            'recipient_type' => (string) $issue->recipient_type,
            'template_name' => $issue->template?->name ?? '—',
            'issued_at' => optional($issue->issued_at)->toDateString(),
            'valid_from' => optional($issue->valid_from)->toDateString(),
            'valid_until' => optional($issue->valid_until)->toDateString(),
            'lifecycle' => $this->lifecycleStatus($issue),
            // A template with has_back=false (or a render that produced no back)
            // leaves back_file_id null → the modal shows the front alone rather
            // than an empty slot / broken <img>.
            'has_back' => (bool) $issue->back_file_id,
            'version' => $this->versionStamp($issue),
        ];
    }

    public function closeView(): void
    {
        $this->viewIssueId = null;
        $this->viewMeta = null;
    }

    /**
     * Validates the selection and hands the actual zip-building/streaming off to
     * IdCardDownloadController::bulkDownload() via a real browser redirect.
     *
     * This method used to build the zip and `return response()->download(...)`
     * directly — but a Livewire component action can NEVER safely return a large
     * file response. Livewire 3's SupportFileDownloads feature reads any
     * StreamedResponse/BinaryFileResponse an action returns FULLY into memory
     * (base64-encoded) to smuggle it through the AJAX response cycle, which blew
     * past the 256MB PHP memory_limit for a multi-card zip in production. A
     * redirect's effect payload is just a URL string, so SupportFileDownloads
     * never sees a file response — and because `redirect()` here is NOT called
     * with `->navigate()`, Livewire's front-end does a real top-level
     * `window.location.href` navigation (see SupportRedirects), which hits the
     * controller route as a plain GET request outside the Livewire request cycle
     * entirely, exactly like the existing per-issue download routes.
     *
     * Return type is deliberately `mixed`, matching this codebase's other
     * redirect-returning Livewire actions (e.g. RoleCreate::save()): Livewire
     * rebinds the `redirect()` helper to Livewire\Features\SupportRedirects\
     * Redirector, whose `to()`/`route()` return `$this` (the Redirector), NOT an
     * Illuminate\Http\RedirectResponse — declaring that concrete type here is a
     * real TypeError at runtime, not just an inaccurate hint.
     */
    public function bulkDownloadZip(): mixed
    {
        $this->guard();

        if (empty($this->selectedIssueIds)) {
            return null;
        }

        $hasGeneratedCards = IdCardIssue::query()
            ->whereIn('id', $this->selectedIssueIds)
            ->where('status', IdCardIssue::STATUS_GENERATED)
            ->exists();

        if (! $hasGeneratedCards) {
            $this->toastError(__('No generated ID cards in selection.'));

            return null;
        }

        return redirect()->route('admin.id-cards.bulk-download', ['ids' => $this->selectedIssueIds]);
    }

    /**
     * Bulk regenerate — ONE RENDER JOB PER RECIPIENT, however many of their rows
     * were selected.
     *
     * Under row-reuse, regenerateForIssue() resolves the recipient behind the row
     * and refreshes their ONE live card, so N selected rows of the SAME member all
     * resolve to the SAME issue id. Looping naively would dispatch N render jobs
     * for that one id: two workers then run finalize() against the identical
     * storage path and one deletes the blob the other just wrote — the member's
     * card ends up pointing at nothing. (RenderIdCardJob carries WithoutOverlapping
     * as defence in depth; this is the dispatch-side half of the fix.)
     *
     * So the selection is deduped by IssueService::recipientKeyFor() BEFORE the
     * loop: one member = one call = one job.
     */
    public function bulkRegenerate(IssueService $issueService): void
    {
        $this->guard();

        if (empty($this->selectedIssueIds)) {
            return;
        }

        $actor = auth('admin')->user();

        $issues = IdCardIssue::query()
            ->whereIn('id', $this->selectedIssueIds)
            ->get();

        $seen = [];
        $queued = 0;
        $busy = 0;

        foreach ($issues as $issue) {
            $key = $issueService->recipientKeyFor($issue);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;

            try {
                $issueService->regenerateForIssue($issue, $actor);
                $queued++;
            } catch (LockTimeoutException) {
                // Another request is already issuing for this recipient — theirs wins.
                $busy++;
            }
        }

        $this->clearSelection();
        $this->resetPage();

        if ($queued > 0) {
            $this->toastSuccess(__(':count ID card(s) queued for regeneration.', ['count' => $queued]));
        }

        if ($busy > 0) {
            $this->toastWarning(__(':count recipient(s) were already being issued a card — skipped.', ['count' => $busy]));
        }
    }

    public function bulkRevoke(IssueService $issueService): void
    {
        $this->guard();

        if (empty($this->selectedIssueIds)) {
            return;
        }

        $actor = auth('admin')->user();

        $issues = IdCardIssue::query()
            ->whereIn('id', $this->selectedIssueIds)
            ->get();

        $count = 0;
        foreach ($issues as $issue) {
            $issueService->revokeIssue($issue, $actor);
            $count++;
        }

        $this->clearSelection();
        $this->toastSuccess(__(':count ID card(s) revoked.', ['count' => $count]));
    }

    public function render(): View
    {
        $issues = $this->issuesQuery()->paginate(self::PER_PAGE);

        /** @var Collection<int, IdCardIssue> $page */
        $page = $issues->getCollection();

        return view('livewire.admin.id-cards.id-card-issues', [
            'issues' => $issues,
            // Recipient names for the whole page in ≤1 query per recipient type
            // (was: one find() per tile, re-run on every poll tick).
            'recipientNames' => $this->resolveRecipientNames($page),
            // The poll is armed ONLY while something on THIS page is still
            // rendering — an idle gallery must not re-stream 15 private-disk PNGs
            // every few seconds.
            'hasInFlightRenders' => $page->contains(
                fn (IdCardIssue $issue) => in_array($issue->render_status, ['pending', 'rendering'], true)
            ),
        ]);
    }

    /**
     * Lifecycle state of an issue for the tile badge, derived from the
     * supersede/revoke timestamps. Revoked takes precedence over superseded.
     * Null timestamps read as "current".
     */
    public function lifecycleStatus(IdCardIssue $issue): string
    {
        if ($issue->revoked_at) {
            return 'revoked';
        }

        if ($issue->superseded_at) {
            return 'superseded';
        }

        return 'current';
    }

    /**
     * CACHE-BUSTER for the card image URLs — see the class docblock (point 1).
     *
     * The issue id alone is NOT enough: it survives a regenerate, so the URL would
     * be byte-identical while the image behind it changed, and the browser would
     * serve the stale card from cache for the 5 minutes the download controller's
     * `max-age=300` allows. `updated_at` moves on every in-place refresh and on
     * finalize(), so the pair (id, updated_at) changes precisely when the pixels do.
     */
    public function versionStamp(IdCardIssue $issue): string
    {
        return $issue->id.'-'.($issue->updated_at?->timestamp ?? 0);
    }

    /**
     * The front-image URL of a card, cache-busted. Blade calls this per tile.
     */
    public function frontUrl(IdCardIssue $issue): string
    {
        return route('admin.id-cards.view', $issue->id).'?v='.$this->versionStamp($issue);
    }

    /**
     * Recipient display names for a whole page of issues, in at most ONE query per
     * recipient TYPE (members / board members / founding members) — replaces the
     * per-tile IdCardIssue::recipient() find(), which was an N+1 re-run on every
     * poll tick.
     *
     * @param  Collection<int, IdCardIssue>  $issues
     * @return array<int, string> issue id => display name
     */
    protected function resolveRecipientNames(Collection $issues): array
    {
        if ($issues->isEmpty()) {
            return [];
        }

        $idsByType = [];
        foreach ($issues as $issue) {
            $idsByType[$issue->recipient_type][] = (int) $issue->recipient_id;
        }

        $members = ! empty($idsByType['member'])
            ? Member::query()
                ->with('user:id,name')
                ->whereIn('id', array_unique($idsByType['member']))
                ->get()
                ->keyBy('id')
            : collect();

        $boardMembers = ! empty($idsByType['board_member'])
            ? BoardMember::query()
                ->whereIn('id', array_unique($idsByType['board_member']))
                ->get(['id', 'full_name_en'])
                ->keyBy('id')
            : collect();

        $foundingMembers = ! empty($idsByType['founding_member'])
            ? FoundingMember::query()
                ->whereIn('id', array_unique($idsByType['founding_member']))
                ->get(['id', 'full_name_en'])
                ->keyBy('id')
            : collect();

        $names = [];

        foreach ($issues as $issue) {
            $names[$issue->id] = match ($issue->recipient_type) {
                'member' => (function () use ($members, $issue): string {
                    $member = $members->get($issue->recipient_id);

                    return $member?->user?->name ?? $member?->member_code ?? __('Unknown');
                })(),
                'board_member' => $boardMembers->get($issue->recipient_id)?->full_name_en ?? __('Unknown'),
                'founding_member' => $foundingMembers->get($issue->recipient_id)?->full_name_en ?? __('Unknown'),
                default => __('Unknown'),
            };
        }

        return $names;
    }

    /**
     * The tenant-wide issue query with the active filters/search applied,
     * newest first. Shared by render() and currentPageIds().
     */
    protected function issuesQuery(): Builder
    {
        return IdCardIssue::query()
            ->with(['template', 'issuer', 'file', 'backFile'])
            ->when($this->templateFilter, fn (Builder $q) => $q->where('template_id', $this->templateFilter))
            ->when($this->statusFilter === 'current', fn (Builder $q) => $q->current())
            ->when($this->statusFilter === 'superseded', fn (Builder $q) => $q->whereNotNull('superseded_at')->whereNull('revoked_at'))
            ->when($this->statusFilter === 'revoked', fn (Builder $q) => $q->whereNotNull('revoked_at'))
            ->where(function (Builder $q): void {
                // ALWAYS hide cards whose recipient's USER ACCOUNT has been
                // deleted (soft-deleted via account-removal / Google Play
                // data-deletion compliance — App\Actions\Account\AnonymizeUserAction
                // sets users.deleted_at and DELIBERATELY keeps the `members` row
                // for FK/audit integrity, so recipient_id keeps resolving —
                // without this filter a removed member's old card kept showing).
                // Only `member` recipients link to a `users` row at all:
                // board_member/founding_member are standalone admin-authored
                // content (no user_id, no deletion concept), so the exclusion
                // can never apply to them — the `!= 'member'` branch lets every
                // one of their cards straight through.
                $q->where('recipient_type', '!=', 'member')
                    ->orWhereIn('recipient_id', function ($sub): void {
                        $sub->select('members.id')
                            ->from('members')
                            ->join('users', 'users.id', '=', 'members.user_id')
                            ->whereNull('users.deleted_at');
                    });
            })
            ->when($this->search !== '', function (Builder $q): void {
                $term = '%'.trim($this->search).'%';
                $memberIds = Member::query()
                    ->where('member_code', 'like', $term)
                    ->orWhereHas('user', fn (Builder $u) => $u->where('name', 'like', $term)->orWhere('email', 'like', $term))
                    ->pluck('id')
                    ->all();

                $q->where(function (Builder $inner) use ($term, $memberIds): void {
                    $inner->where('serial', 'like', $term);
                    if (! empty($memberIds)) {
                        $inner->orWhere(fn (Builder $m) => $m->where('recipient_type', 'member')->whereIn('recipient_id', $memberIds));
                    }
                });
            })
            ->orderByDesc('id');
    }

    /**
     * IDs of the tiles on the current page — drives the "select all on this page"
     * control's semantics (page-scoped selection).
     *
     * @return array<int, int>
     */
    protected function currentPageIds(): array
    {
        return $this->issuesQuery()->paginate(self::PER_PAGE)->pluck('id')->all();
    }

    protected function guard(): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'id_cards.generate'),
            403
        );
    }
}
