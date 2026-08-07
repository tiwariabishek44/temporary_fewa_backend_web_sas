<?php

namespace App\Livewire\Admin\IdCards;

use App\Jobs\IdCards\RenderIdCardJob;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\BoardMember;
use App\Models\FoundingMember;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Services\IdCards\DemoPayloadBuilder;
use App\Services\IdCards\IssueService;
use App\Services\IdCards\Renderer;
use App\Services\IdCards\TemplateService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class IdCardGenerator extends Component
{
    use InteractsWithToasts;

    public array $templateOptions = [];

    public ?int $templateId = null;

    public string $recipientType = 'member';

    public string $recipientQuery = '';

    public array $recipientResults = [];

    public ?int $selectedRecipientId = null;

    public array $recentIssues = [];

    public ?string $previewDataUri = null;

    public bool $isGenerating = false;

    public ?int $pendingIssueId = null;

    public array $pendingBulkIds = [];

    public int $bulkTotal = 0;

    public int $bulkCompleted = 0;

    // Preview modal
    public ?int $previewIssueId = null;

    public ?array $previewMeta = null;

    // Bulk selection on the Generated list
    public array $selectedIssueIds = [];

    public bool $selectAll = false;

    // --- Selected-template design preview ----------------------------------
    // A live, inline SVG render of the SELECTED template's DESIGN (its real
    // colours, logo, signatures and slot map) filled with DEMO member data, so
    // the admin sees what they are about to generate before generating it. Same
    // machinery as the superadmin design gallery (DemoPayloadBuilder +
    // Renderer::renderPreviewSvg) — no Imagick/librsvg, the browser rasterises.
    //
    // These are rebuilt ONLY when the template selection changes (mount +
    // updatedTemplateId); never in render(), which runs every 2s under the
    // list's wire:poll.

    public ?string $templatePreviewSvg = null;

    public ?string $templatePreviewBackSvg = null;

    /** Human-readable reason the selected design could not be previewed. */
    public ?string $templatePreviewError = null;

    /** @var array<string, mixed> Name/preset/dimensions of the previewed design. */
    public array $templatePreviewMeta = [];

    /**
     * Whether the shared @font-face <style> has already been shipped to the DOM.
     * See render() — the block is ~1.3 MB of base64 and must NOT ride along on
     * every wire:poll response.
     */
    public bool $fontFacesEmitted = false;

    protected TemplateService $templateService;

    protected IssueService $issueService;

    protected $queryString = [
        'templateId' => ['except' => null],
    ];

    public function boot(TemplateService $templateService, IssueService $issueService): void
    {
        $this->templateService = $templateService;
        $this->issueService = $issueService;
    }

    public function mount(): void
    {
        $this->loadTemplates();

        if (! $this->templateId && ! empty($this->templateOptions)) {
            $default = collect($this->templateOptions)->firstWhere('is_default', true)
                ?? $this->templateOptions[0] ?? null;

            if ($default) {
                $this->templateId = (int) $default['id'];
            }
        }

        if ($this->templateId) {
            $this->refreshIssues();
        }

        $this->buildTemplatePreview();
    }

    public function render(): View
    {
        // ONE shared @font-face <style> for the inline design SVGs on this page:
        // renderPreviewSvg() deliberately does NOT inline fonts (they would be
        // repeated per card), so the page must provide them or the Devanagari
        // labels baked into the layouts render as tofu.
        //
        // It is ~1.3 MB of base64, and the "Generated ID cards" list polls every
        // 2s (wire:poll → full component re-render), so it is emitted on the
        // component's FIRST render only. The blade keeps it inside a permanent
        // `<div wire:ignore>`: Livewire's morph skips that subtree
        // (livewire.js: `__livewire_ignore === true → skip()`), so the style
        // stays in the DOM while every later response carries an empty div.
        $emitFontFaces = ! $this->fontFacesEmitted;

        if ($emitFontFaces) {
            // Livewire dehydrates AFTER render(), so this flip is persisted into
            // the snapshot and the block is never re-sent for this instance.
            $this->fontFacesEmitted = true;
        }

        return view('livewire.admin.id-cards.id-card-generator', [
            'fontFaceStyle' => $emitFontFaces ? app(DemoPayloadBuilder::class)->fontFaceStyle() : '',
        ]);
    }

    public function updatedRecipientQuery(): void
    {
        $this->searchRecipients();
    }

    public function updatedRecipientType(): void
    {
        $this->recipientQuery = '';
        $this->recipientResults = [];
        $this->selectedRecipientId = null;
    }

    public function updatedTemplateId(): void
    {
        if ($this->templateId) {
            $this->refreshIssues();
        }

        // Recompute the design preview ONLY here (and in mount) — never in
        // render(), which the 2s poll re-runs.
        $this->buildTemplatePreview();
    }

    public function searchRecipients(): void
    {
        $query = trim($this->recipientQuery);

        if ($query === '') {
            $this->recipientResults = [];

            return;
        }

        $this->recipientResults = match ($this->recipientType) {
            'member' => $this->searchMembers($query),
            'board_member' => $this->searchBoardMembers($query),
            'founding_member' => $this->searchFoundingMembers($query),
            default => [],
        };
    }

    public function selectRecipient(int $id): void
    {
        $this->selectedRecipientId = $id;
        $this->recipientResults = [];
        $this->toastSuccess(__('Recipient selected.'));
    }

    public function clearRecipient(): void
    {
        $this->selectedRecipientId = null;
        $this->recipientResults = [];
        $this->recipientQuery = '';
    }

    /**
     * ONE LIVE CARD PER RECIPIENT — this tab must not be an exception.
     *
     * It used to call IssueService::createDraft() directly (+ its own pending flip
     * + its own dispatch), bypassing the one-card-per-recipient core: pressing
     * Generate twice for the same member minted TWO live rows, each with its own
     * serial and its own rendered files. issueForRecipient() find-or-refreshes the
     * recipient's single live card instead — same id, same serial — and owns the
     * pending flip + the after-commit dispatch itself, so none of that is repeated
     * here.
     *
     * The admin's TEMPLATE PICK is passed through explicitly (the service would
     * otherwise fall back to the tenant default), so generating on a non-default
     * design still honours the selection.
     */
    public function generateSingle(): void
    {
        if (! $this->templateId) {
            throw ValidationException::withMessages(['templateId' => __('Please select a template.')]);
        }

        if (! $this->selectedRecipientId) {
            throw ValidationException::withMessages(['recipientQuery' => __('Please select a recipient.')]);
        }

        $actor = auth('admin')->user();

        if (! $actor) {
            throw ValidationException::withMessages(['templateId' => __('Unauthorized.')]);
        }

        $template = $this->templateService->find($this->templateId);

        try {
            $issue = $this->issueService->issueForRecipient(
                $this->recipientType,
                $this->selectedRecipientId,
                $actor,
                $template,
            );
        } catch (LockTimeoutException) {
            $this->toastError(__('An ID card is already being issued for this recipient. Try again in a moment.'));

            return;
        }

        $this->pendingIssueId = $issue->id;
        $this->isGenerating = true;
        $this->previewDataUri = null;

        $this->toastInfo(__('ID card generation queued.'));
        $this->refreshIssues();
    }

    /**
     * Bulk generate — same in-place core as generateSingle() (see its docblock), so
     * re-running "Generate All Active" refreshes everyone's existing card instead of
     * doubling the tenant's live rows.
     *
     * A recipient whose lock is held by a concurrent request is SKIPPED, not
     * retried: their card is already being issued by whoever holds the lock. Skipped
     * recipients are excluded from $bulkTotal — the progress banner counts only what
     * was actually queued, otherwise it could never reach 100% and would poll forever.
     */
    public function generateBulk(): void
    {
        if (! $this->templateId) {
            throw ValidationException::withMessages(['templateId' => __('Please select a template.')]);
        }

        $actor = auth('admin')->user();

        if (! $actor) {
            throw ValidationException::withMessages(['templateId' => __('Unauthorized.')]);
        }

        $template = $this->templateService->find($this->templateId);
        $recipients = $this->getAllActiveRecipients();

        if ($recipients->isEmpty()) {
            $this->toastError(__('No active recipients found for the selected type.'));

            return;
        }

        $this->pendingBulkIds = [];
        $this->bulkCompleted = 0;
        $skipped = 0;

        foreach ($recipients as $recipient) {
            try {
                $issue = $this->issueService->issueForRecipient(
                    $this->recipientType,
                    (int) $recipient['id'],
                    $actor,
                    $template,
                );
            } catch (LockTimeoutException) {
                $skipped++;

                continue;
            }

            $this->pendingBulkIds[] = $issue->id;
        }

        $this->bulkTotal = count($this->pendingBulkIds);

        if ($this->bulkTotal === 0) {
            $this->isGenerating = false;
            $this->toastError(__('No ID cards could be queued — every recipient is already being issued one.'));

            return;
        }

        $this->isGenerating = true;
        $this->toastInfo(__('Bulk generation queued for :count recipients.', ['count' => $this->bulkTotal]));

        if ($skipped > 0) {
            $this->toastWarning(__(':count recipient(s) were already being issued a card — skipped.', ['count' => $skipped]));
        }

        $this->refreshIssues();
    }

    /**
     * The poll handler behind the "Generating…" banner's wire:poll.
     *
     * It is the ONLY thing that advances the tab out of the generating state, so
     * it must (a) re-read the queued issues from the DB, (b) refresh the list so
     * statuses visibly move pending → rendering → ready/failed, and (c) clear
     * `isGenerating` on EVERY terminal outcome — ready, failed, or the row having
     * vanished. `isGenerating` is derived from what is still in flight at the end
     * of the method (never set branch-by-branch), so a finished single generation
     * can't stop a still-running bulk run, and nothing can leave the banner up /
     * the generate buttons disabled forever.
     *
     * The banner carries the poll, so once `isGenerating` flips false the element
     * is removed and polling stops by itself; a fresh generate/retry re-renders
     * the banner and re-arms it.
     */
    public function pollPendingIssue(): void
    {
        // Defensive: generating with nothing queued (e.g. state restored from an
        // old snapshot) must not keep the UI hostage.
        if (! $this->pendingIssueId && empty($this->pendingBulkIds)) {
            $this->isGenerating = false;

            return;
        }

        // Single issue polling
        if ($this->pendingIssueId) {
            $issue = IdCardIssue::query()->with('file')->find($this->pendingIssueId);

            if (! $issue) {
                // Row deleted while rendering — nothing left to wait for.
                $this->pendingIssueId = null;
            } elseif ($issue->render_status === 'failed') {
                $this->pendingIssueId = null;
                $this->toastError(__('ID card render failed: :reason', ['reason' => $issue->failure_reason ?? 'Unknown error']));
            } elseif ($issue->render_status === 'ready') {
                // Terminal even when file_id is somehow missing: the render is
                // done, so stop polling (the preview simply stays empty).
                $this->previewDataUri = $issue->file_id ? $this->buildPreviewDataUri($issue) : null;
                $this->pendingIssueId = null;
                $this->toastSuccess(__('ID card generated successfully.'));
            }
        }

        // Bulk polling
        if (! empty($this->pendingBulkIds)) {
            $completed = IdCardIssue::query()
                ->whereIn('id', $this->pendingBulkIds)
                ->whereIn('render_status', ['ready', 'failed'])
                ->count();

            // Rows deleted mid-run still exist in $pendingBulkIds; count them as
            // settled, otherwise $completed could never reach $bulkTotal and the
            // banner would poll forever.
            $stillPresent = IdCardIssue::query()->whereIn('id', $this->pendingBulkIds)->count();
            $vanished = max(0, $this->bulkTotal - $stillPresent);

            // Monotonic (belt-and-braces): a row requeued mid-run (Retry) leaves
            // the ready/failed set for a while, so the raw recount can dip. The
            // displayed progress must never run backwards. It can only reach
            // $bulkTotal on a tick where everything was settled — and that same
            // tick clears $pendingBulkIds — so this can't complete a run early.
            $this->bulkCompleted = max(
                $this->bulkCompleted,
                min($this->bulkTotal, $completed + $vanished),
            );

            if ($this->bulkCompleted >= $this->bulkTotal) {
                $this->pendingBulkIds = [];
                $this->toastSuccess(__('Bulk generation completed.'));
            }
        }

        // Statuses in the "Generated ID cards" list advance only because of this
        // re-read (render() does not re-query).
        $this->refreshIssues();

        // Single source of truth for the banner + the disabled generate buttons.
        $this->isGenerating = $this->pendingIssueId !== null || ! empty($this->pendingBulkIds);
    }

    /**
     * Requeue one failed render.
     *
     * ONE OWNER PER IN-FLIGHT ROW: if the row is still tracked by a bulk run, the
     * BULK tracker keeps it — we must NOT also put it in $pendingIssueId.
     * Double-tracking made pollPendingIssue() count the row twice: the bulk tick
     * recomputes $bulkCompleted from the rows currently in ['ready','failed'], so
     * a retried row flipping back to `pending` dropped out of that set and the
     * progress counter ran BACKWARDS (e.g. 1/5 → 0/5), while the row could also
     * fire both the single-issue and the bulk-completed toast.
     */
    public function retryIssue(int $issueId): void
    {
        $issue = IdCardIssue::query()->find($issueId);

        if (! $issue) {
            $this->toastError(__('Issue not found.'));

            return;
        }

        $issue->forceFill([
            'render_status' => 'pending',
            'failure_reason' => null,
        ])->save();

        RenderIdCardJob::dispatch($issue->id);

        // Only take single-issue ownership when no bulk run already owns the row.
        if (! in_array($issue->id, $this->pendingBulkIds, true)) {
            $this->pendingIssueId = $issue->id;
            $this->previewDataUri = null;
        }

        $this->isGenerating = true;

        $this->toastInfo(__('Render requeued.'));
        $this->refreshIssues();
    }

    /**
     * DESTRUCTIVE-ACTION GUARD — "Clear failed" must never sweep a real card.
     *
     * It used to be `where('render_status','failed')->delete()`. That was harmless
     * when a failed render could only ever be a throwaway draft row. It is not any
     * more: under row-reuse a failed RE-render sits on the member's ONE card row —
     * the row that still holds the front/back PNGs of the card they have already
     * printed, and the serial their card's QR points at. Deleting it destroys that
     * card permanently (the QR 404s forever) and the "failure" was only ever the
     * refresh attempt.
     *
     * So the sweep is scoped to IdCardIssue::scopeNeverRendered() — rows with no
     * files, never issued, never `generated`. Anything that has EVER rendered is
     * kept, and the admin is told how many.
     */
    public function clearFailed(): void
    {
        $deleted = IdCardIssue::query()
            ->where('render_status', 'failed')
            ->neverRendered()
            ->delete();

        // Whatever is still `failed` after the sweep is precisely what the guard
        // protected: rows that have already produced a card somebody may hold.
        $kept = IdCardIssue::query()
            ->where('render_status', 'failed')
            ->count();

        if ($deleted === 0 && $kept === 0) {
            $this->toastInfo(__('There are no failed renders to clear.'));
            $this->refreshIssues();

            return;
        }

        // Only when something actually went. Toasting "Cleared 0 failed draft render(s)"
        // alongside the guard's warning is noise, and it says the opposite of what just
        // happened: nothing was cleared, precisely because the rows were real cards.
        if ($deleted > 0) {
            $this->toastSuccess(__('Cleared :count failed draft render(s).', ['count' => $deleted]));
        }

        if ($kept > 0) {
            $this->toastWarning(__(
                ':count failed card(s) were kept: they have already been rendered once, so deleting them would destroy a card the recipient may be holding. Use Retry instead.',
                ['count' => $kept],
            ));
        }

        $this->refreshIssues();
    }

    /**
     * DESTRUCTIVE-ACTION GUARD — refuse to delete a recipient's LAST live card.
     *
     * Row-reuse means a recipient's live row IS their card: its files are the PNGs
     * they printed and its serial is what /verify/id-card/{serial} resolves. Deleting
     * one of a DUPLICATE pair is still allowed (prod carries duplicates from the old
     * behaviour and they must stay cleanable) — deleting the last one is not.
     * Revoke it instead if it must stop verifying.
     */
    public function deleteIssue(int $issueId): void
    {
        $issue = IdCardIssue::query()->find($issueId);

        if (! $issue) {
            $this->toastError(__('Issue not found.'));

            return;
        }

        // Atomic: the guard and the delete run under one row lock, so two admins
        // deleting a recipient's duplicate pair at once cannot both pass the check.
        if (! $this->issueService->deleteUnlessSoleLiveCard($issue)) {
            $this->toastError(__(
                'Card :serial is this recipient’s only live ID card — deleting it would permanently destroy the card they hold (its QR would stop verifying). Revoke it instead, or regenerate it to replace the contents.',
                ['serial' => $issue->serial],
            ));

            return;
        }

        $this->refreshIssues();
        $this->toastSuccess(__('ID card removed.'));
    }

    public function refreshIssues(): void
    {
        if (! $this->templateId) {
            return;
        }

        $template = $this->templateService->find($this->templateId);
        $this->recentIssues = $this->issueService->listRecent($template, 50)
            ->map(fn (IdCardIssue $issue) => $this->mapIssue($issue))
            ->all();

        // Drop any selected IDs that are no longer in the list
        // (e.g. after a delete or filter change).
        $visibleIds = array_column($this->recentIssues, 'id');
        $this->selectedIssueIds = array_values(array_intersect($this->selectedIssueIds, $visibleIds));
        $this->selectAll = ! empty($visibleIds) && count($this->selectedIssueIds) === count($visibleIds);
    }

    public function openPreview(int $issueId): void
    {
        $issue = IdCardIssue::query()->with(['template'])->find($issueId);

        if (! $issue || $issue->render_status !== 'ready' || ! $issue->file_id) {
            $this->toastError(__('Preview not available yet.'));

            return;
        }

        $recipient = $issue->recipient();
        $recipientName = match ($issue->recipient_type) {
            'member' => $recipient?->user?->name ?? $recipient?->member_code ?? 'Unknown',
            'board_member' => $recipient?->full_name_en ?? 'Unknown',
            'founding_member' => $recipient?->full_name_en ?? 'Unknown',
            default => 'Unknown',
        };

        $this->previewIssueId = $issue->id;
        $this->previewMeta = [
            'id' => $issue->id,
            'serial' => $issue->serial,
            'recipient_name' => $recipientName,
            'recipient_type' => $issue->recipient_type,
            'issued_at' => optional($issue->issued_at)->toDateString(),
            'valid_from' => optional($issue->valid_from)->toDateString(),
            'valid_until' => optional($issue->valid_until)->toDateString(),
            'has_back' => (bool) $issue->back_file_id,
            'template_name' => $issue->template?->name ?? '',
            // CACHE-BUSTER. The issue id survives a regenerate (the row is refreshed
            // in place) and IdCardDownloadController sends `max-age=300`, so a bare
            // route('admin.id-cards.view', $id) would serve the PREVIOUS card from
            // the browser cache for five minutes after the regenerate that was meant
            // to fix it. updated_at moves whenever the bytes do.
            'version' => $issue->id.'-'.($issue->updated_at?->timestamp ?? 0),
        ];
    }

    public function closePreview(): void
    {
        $this->previewIssueId = null;
        $this->previewMeta = null;
    }

    public function toggleSelect(int $issueId): void
    {
        if (in_array($issueId, $this->selectedIssueIds, true)) {
            $this->selectedIssueIds = array_values(array_diff($this->selectedIssueIds, [$issueId]));
        } else {
            $this->selectedIssueIds[] = $issueId;
        }
        $visibleIds = array_column($this->recentIssues, 'id');
        $this->selectAll = ! empty($visibleIds) && count($this->selectedIssueIds) === count($visibleIds);
    }

    public function toggleSelectAll(): void
    {
        $visibleIds = array_column($this->recentIssues, 'id');
        if (count($this->selectedIssueIds) === count($visibleIds) && ! empty($visibleIds)) {
            $this->selectedIssueIds = [];
            $this->selectAll = false;
        } else {
            $this->selectedIssueIds = $visibleIds;
            $this->selectAll = true;
        }
    }

    public function clearSelection(): void
    {
        $this->selectedIssueIds = [];
        $this->selectAll = false;
    }

    /**
     * DESTRUCTIVE-ACTION GUARD — the worst of the three.
     *
     * The row checkbox is offered only for `ready` rows, i.e. EXACTLY the live cards,
     * so the old `whereIn(selected)->delete()` turned "select all + Delete" into
     * "destroy every real member's card". Each row is now vetted with
     * IssueService::isSoleLiveCard(): a duplicate live row is still deletable (that
     * is the point of the button), the recipient's LAST live card is not.
     *
     * The check is re-evaluated per row against the DB, so deleting one of a
     * duplicate PAIR promotes the survivor to "sole" and the second delete is
     * refused — a selection can never walk a recipient down to zero live cards.
     */
    public function bulkDelete(): void
    {
        if (empty($this->selectedIssueIds)) {
            return;
        }

        $issues = IdCardIssue::query()
            ->whereIn('id', $this->selectedIssueIds)
            ->get();

        $deleted = 0;
        $refused = 0;

        foreach ($issues as $issue) {
            // Atomic per row. Each delete re-checks under a lock against the CURRENT
            // world, so selecting both of a recipient's duplicates deletes the first and
            // correctly refuses the second (it is by then the sole live card) — and a
            // concurrent admin cannot interleave to take the count to zero either.
            if ($this->issueService->deleteUnlessSoleLiveCard($issue)) {
                $deleted++;

                continue;
            }

            $refused++;
        }

        $this->selectedIssueIds = [];
        $this->selectAll = false;
        $this->refreshIssues();

        if ($deleted > 0) {
            $this->toastSuccess(__(':count ID card(s) deleted.', ['count' => $deleted]));
        }

        if ($refused > 0) {
            $this->toastError(__(
                ':count card(s) were NOT deleted: they are their recipient’s only live ID card, and deleting them would destroy a card that may already be printed. Revoke them instead.',
                ['count' => $refused],
            ));
        }
    }

    /**
     * OOM FIX — redirect to the streaming controller instead of returning the ZIP.
     *
     * Livewire 3's SupportFileDownloads reads any StreamedResponse/BinaryFileResponse
     * a component action returns FULLY into memory (base64-encoded) to smuggle it
     * through the AJAX response cycle. A multi-card front+back PNG ZIP was the worst
     * offender in the audit — it blew past the PHP memory_limit inside Livewire's own
     * internals. The action now only validates the selection and redirects to
     * IdCardDownloadController::bulkDownload(), which streams the archive straight
     * through PHP-FPM. A redirect's effect payload is just a URL string, so
     * SupportFileDownloads never sees a file response at all.
     *
     * The return type MUST stay `mixed`: inside a Livewire action `redirect()` is
     * rebound to Livewire\Features\SupportRedirects\Redirector, whose route()/to()
     * return the Redirector (not an Illuminate RedirectResponse). Mirrors
     * App\Livewire\Admin\IdCards\IdCardIssues::bulkDownloadZip().
     */
    public function bulkDownloadZip(): mixed
    {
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

    protected function loadTemplates(): void
    {
        $this->templateOptions = $this->templateService->list()
            ->map(fn (IdCardTemplate $template) => [
                'id' => $template->id,
                'name' => $template->name,
                'is_default' => $template->is_default,
                'preset_key' => $template->preset_key,
            ])
            ->values()
            ->all();
    }

    protected function searchMembers(string $query): array
    {
        return Member::query()
            ->with('user')
            ->where('is_active', true)
            ->whereNull('suspended_at')
            ->where(function (Builder $builder) use ($query): void {
                $builder->where('member_code', 'like', '%'.$query.'%')
                    ->orWhereHas('user', function (Builder $userQuery) use ($query): void {
                        $userQuery->where('name', 'like', '%'.$query.'%')
                            ->orWhere('email', 'like', '%'.$query.'%');
                    });
            })
            ->limit(7)
            ->get()
            ->map(fn (Member $member) => [
                'id' => $member->id,
                'display' => sprintf('%s — %s', $member->member_code ?? 'N/A', $member->user?->name ?? 'N/A'),
            ])
            ->all();
    }

    protected function searchBoardMembers(string $query): array
    {
        return BoardMember::query()
            ->where('is_active', true)
            ->where('publish_status', 'published')
            ->where('full_name_en', 'like', '%'.$query.'%')
            ->limit(7)
            ->get()
            ->map(fn (BoardMember $m) => [
                'id' => $m->id,
                'display' => sprintf('%s — %s', $m->full_name_en, $m->role_title_en ?? 'Board Member'),
            ])
            ->all();
    }

    protected function searchFoundingMembers(string $query): array
    {
        return FoundingMember::query()
            ->where('is_active', true)
            ->where('publish_status', 'published')
            ->where('full_name_en', 'like', '%'.$query.'%')
            ->limit(7)
            ->get()
            ->map(fn (FoundingMember $m) => [
                'id' => $m->id,
                'display' => $m->full_name_en,
            ])
            ->all();
    }

    protected function getAllActiveRecipients(): \Illuminate\Support\Collection
    {
        return match ($this->recipientType) {
            'member' => Member::query()
                ->where('is_active', true)
                ->whereNull('suspended_at')
                ->select('id')
                ->get()
                ->map(fn ($m) => ['id' => $m->id]),
            'board_member' => BoardMember::query()
                ->where('is_active', true)
                ->where('publish_status', 'published')
                ->select('id')
                ->get()
                ->map(fn ($m) => ['id' => $m->id]),
            'founding_member' => FoundingMember::query()
                ->where('is_active', true)
                ->where('publish_status', 'published')
                ->select('id')
                ->get()
                ->map(fn ($m) => ['id' => $m->id]),
            default => collect(),
        };
    }

    protected function mapIssue(IdCardIssue $issue): array
    {
        $recipient = $issue->recipient();

        $recipientName = match ($issue->recipient_type) {
            'member' => $recipient?->user?->name ?? $recipient?->member_code ?? 'Unknown',
            'board_member' => $recipient?->full_name_en ?? 'Unknown',
            'founding_member' => $recipient?->full_name_en ?? 'Unknown',
            default => 'Unknown',
        };

        return [
            'id' => $issue->id,
            'serial' => $issue->serial,
            'status' => $issue->status,
            'render_status' => $issue->render_status ?? 'pending',
            'failure_reason' => $issue->failure_reason,
            'issued_at' => optional($issue->issued_at)->toDateString(),
            'recipient_type' => $issue->recipient_type,
            'recipient_name' => $recipientName,
            'file_available' => (bool) $issue->file_id,
            'has_back' => (bool) $issue->back_file_id,
            'render_error' => $issue->render_error,
            'render_started_at' => optional($issue->render_started_at)->toDateTimeString(),
            'render_completed_at' => optional($issue->render_completed_at)->toDateTimeString(),
        ];
    }

    /**
     * Build the inline demo SVG(s) for the SELECTED template so the admin can
     * see the design before generating.
     *
     * Uses the tenant's REAL IdCardTemplate row (its colours, logo, signatures
     * and options_json/slot map) — only the member data is synthetic. The demo
     * template/issue/payload triple comes from DemoPayloadBuilder (the same
     * service the superadmin design gallery uses); Renderer::renderPreviewSvg()
     * runs the normal loadLayout() + substitute() path but returns the SVG
     * string instead of rasterising it, so no Imagick/librsvg is involved.
     *
     * Never throws: a preview failure leaves an explanatory note and the
     * generate/bulk flows keep working.
     */
    protected function buildTemplatePreview(): void
    {
        $this->templatePreviewSvg = null;
        $this->templatePreviewBackSvg = null;
        $this->templatePreviewError = null;
        $this->templatePreviewMeta = [];

        if (! $this->templateId) {
            return;
        }

        try {
            $template = IdCardTemplate::query()->find($this->templateId);

            if (! $template) {
                $this->templatePreviewError = __('The selected template no longer exists.');

                return;
            }

            $renderer = app(Renderer::class);
            $builder = app(DemoPayloadBuilder::class);

            $demo = $builder->forPreset(
                (string) ($template->preset_key ?: $template->layout_key),
                $this->presetShapeFor($template),
                [
                    'name' => (string) $template->name,
                    'primary_color' => $template->primary_color,
                    'secondary_color' => $template->secondary_color,
                    'accent_color' => $template->accent_color,
                ],
                [
                    'logo_file_id' => $template->logo_file_id,
                    'president_signature_file_id' => $template->president_signature_file_id,
                    'secretary_signature_file_id' => $template->secretary_signature_file_id,
                    'options_json' => is_array($template->options_json) ? $template->options_json : null,
                ],
            );

            $front = $renderer->renderPreviewSvg($demo['template'], $demo['issue'], $demo['payload'], 'front');

            if ($front === null) {
                $this->templatePreviewError = __('This design has no front layout on disk, so it cannot be previewed.');

                return;
            }

            $this->templatePreviewMeta = [
                'name' => (string) $template->name,
                'preset_key' => (string) ($template->preset_key ?: $template->layout_key),
                'width' => (int) ($template->width ?? 638),
                'height' => (int) ($template->height ?? 1012),
                'has_back' => (bool) $template->has_back,
            ];

            // Namespace the internal ids so the front and back SVGs sitting side
            // by side on one page keep their own gradients/clip-paths (duplicate
            // ids otherwise all resolve to the first definition document-wide).
            $this->templatePreviewSvg = $this->namespaceSvgIds($front, 'idc-gen-front');

            if ($template->has_back) {
                $back = $renderer->renderPreviewSvg($demo['template'], $demo['issue'], $demo['payload'], 'back');

                if ($back !== null) {
                    $this->templatePreviewBackSvg = $this->namespaceSvgIds($back, 'idc-gen-back');
                }
            }
        } catch (\Throwable $e) {
            $this->templatePreviewSvg = null;
            $this->templatePreviewBackSvg = null;
            $this->templatePreviewMeta = [];
            $this->templatePreviewError = __('Preview unavailable: :reason', ['reason' => $e->getMessage()]);
        }
    }

    /**
     * The preset-shaped array DemoPayloadBuilder::forPreset() expects, built from
     * the REAL template row so the preview honours the row's own layout/size/back
     * flags. config/id-cards.php only supplies the native `colors` fallback (used
     * when the row leaves a colour null).
     *
     * @return array<string, mixed>
     */
    protected function presetShapeFor(IdCardTemplate $template): array
    {
        $preset = $this->templateService->getPresets()[$template->preset_key] ?? [];

        return [
            'name' => (string) $template->name,
            'layout' => $template->layout_key ?: ($preset['layout'] ?? $template->preset_key),
            'has_back' => (bool) $template->has_back,
            'width' => $template->width ?? ($preset['width'] ?? 638),
            'height' => $template->height ?? ($preset['height'] ?? 1012),
            'colors' => is_array($preset['colors'] ?? null) ? $preset['colors'] : [],
        ];
    }

    /**
     * Prefix every internal id in a standalone SVG (and its url(#..) / href="#.."
     * references) so two inline SVGs on one page don't cross-reference each
     * other's gradients, clip-paths and filters.
     *
     * Mirrors App\Livewire\Superadmin\Tenants\TenantIdCard::namespaceSvgIds().
     */
    protected function namespaceSvgIds(string $svg, string $prefix): string
    {
        if (! preg_match_all('/\bid="([^"]+)"/', $svg, $matches)) {
            return $svg;
        }

        $map = [];
        foreach (array_unique($matches[1]) as $id) {
            $new = $prefix.'-'.$id;
            $map['id="'.$id.'"'] = 'id="'.$new.'"';
            $map['url(#'.$id.')'] = 'url(#'.$new.')';
            // Covers both href="#id" and xlink:href="#id" (substring match).
            $map['href="#'.$id.'"'] = 'href="#'.$new.'"';
        }

        return strtr($svg, $map);
    }

    protected function buildPreviewDataUri(IdCardIssue $issue): ?string
    {
        $file = $issue->file;

        if (! $file) {
            return null;
        }

        $disk = Storage::disk($file->disk);

        if (! $disk->exists($file->path)) {
            return null;
        }

        $binary = $disk->get($file->path);

        return 'data:image/png;base64,'.base64_encode($binary);
    }
}
