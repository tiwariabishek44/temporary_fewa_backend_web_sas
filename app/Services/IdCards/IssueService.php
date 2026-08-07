<?php

namespace App\Services\IdCards;

use App\Jobs\IdCards\RenderIdCardJob;
use App\Models\AdminUser;
use App\Models\BoardMember;
use App\Models\File;
use App\Models\FoundingMember;
use App\Models\IdCardIssue;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Models\Membership;
use App\Support\Calendar\BsDateFormatter;
use App\Support\Calendar\NepaliCalendar;
use App\Support\Renderers\CacheHasher;
use App\Support\Settings\Settings;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class IssueService
{
    /**
     * How long the per-recipient issue lock is held before it auto-expires (a
     * crashed request must never wedge a recipient), and how long a competing
     * caller waits for it. Both are generous relative to the work done under the
     * lock (a payload build + one row write).
     */
    private const RECIPIENT_LOCK_TTL = 10;

    private const RECIPIENT_LOCK_WAIT = 5;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createDraft(
        IdCardTemplate $template,
        array $payload,
        ?AdminUser $actor,
        string $recipientType,
        int $recipientId,
        ?int $membershipId = null,
    ): IdCardIssue {
        // Resolve the template's per-tenant field-slot map into concrete payload
        // tokens BEFORE persisting, so the stored payload_json (which the render
        // job later replays) already carries position/citizenship/addresses/etc.
        $payload = $this->applyFieldSlotMap($template, $payload, $recipientType, $recipientId);

        return IdCardIssue::query()->create([
            'template_id' => $template->id,
            'recipient_type' => $recipientType,
            'recipient_id' => $recipientId,
            'membership_id' => $membershipId,
            'issued_by' => $actor?->id,
            'valid_from' => $payload['valid_from'] ?? now()->toDateString(),
            'valid_until' => $payload['valid_until'] ?? null,
            'serial' => $this->generateSerial(),
            'payload_json' => $payload,
            'status' => IdCardIssue::STATUS_DRAFT,
            'render_status' => 'pending',
            'render_started_at' => null,
            'render_completed_at' => null,
            'render_error' => null,
        ]);
    }

    /**
     * ONE LIVE CARD PER RECIPIENT — the single creation core.
     *
     * Every path that puts an ID card in front of a recipient (the Generate tab,
     * the Regenerate buttons, on-join auto-issue) MUST go through here. It
     * find-or-refreshes:
     *
     *  - The recipient already has a CURRENT card (scopeCurrent: not superseded,
     *    not revoked) → that row is REFRESHED IN PLACE (see refreshIssueInPlace).
     *    Same id, same serial, same files — no second row, no new serial.
     *  - No current card → a fresh draft row is minted (createDraft).
     *
     * A revoked or superseded card is NOT "current" and is therefore never
     * resurrected: a new row is minted alongside it and the history is preserved.
     *
     * Self-healing: prod already contains recipients with SEVERAL live rows (the
     * bug this replaces). The newest current row is the one refreshed; any older
     * current rows for the same recipient are marked superseded in the same
     * transaction, so one regenerate collapses a duplicate pair back to the
     * invariant. Nothing is deleted — the superseded rows keep their files and
     * remain deletable from the admin tab.
     *
     * Concurrency — what IS and ISN'T guaranteed:
     *  - REFRESH path: genuinely safe. The current row is taken with
     *    `lockForUpdate()`, so two concurrent refreshes of the same recipient
     *    serialize on the row lock and the second one sees the first one's writes.
     *  - CREATE path: `(recipient_type, recipient_id)` is a PLAIN index, not a
     *    unique one, and `lockForUpdate()` on a row that does not exist takes NO
     *    lock (there is no gap lock to rely on across storage engines/isolation
     *    levels here). Two concurrent FIRST-TIME generates could therefore both
     *    find nothing and both insert. That gap is closed with an atomic cache
     *    lock on the recipient key — which is a BEST-EFFORT guard, not a database
     *    constraint: it holds while the cache lock store is healthy, and it would
     *    NOT hold across a cache flush/eviction or a lock-store outage. A future
     *    hardening would be a real unique index on the "one live card" predicate;
     *    it is deliberately not claimed here.
     *  - The cache lock key is TENANT-SCOPED because CacheTenancyBootstrapper is
     *    disabled (config/tenancy.php) — the cache store is SHARED across tenants,
     *    so a bare `member:7` key would let tenant A block tenant B.
     *
     * The render job is dispatched only AFTER the transaction commits (via
     * ->afterCommit(), which also covers the case where a caller wrapped us in an
     * outer transaction) so a worker can never pick the row up before it exists.
     *
     * @param  IdCardTemplate|null  $template  explicit template (the Generate tab's admin pick);
     *                                         defaults to the tenant default template
     * @param  int|null  $membershipId  explicit membership link; defaults to the member's current term
     *
     * @throws RuntimeException when no ID card template is configured
     * @throws \Illuminate\Contracts\Cache\LockTimeoutException when another request is
     *                                                          already issuing for this recipient
     */
    public function issueForRecipient(
        string $recipientType,
        int $recipientId,
        ?AdminUser $actor = null,
        ?IdCardTemplate $template = null,
        ?int $membershipId = null,
        bool $force = false,
    ): IdCardIssue {
        $template ??= $this->requireDefaultTemplate();
        $membershipId ??= $this->resolveMembershipId($recipientType, $recipientId);

        $lock = Cache::lock(
            $this->recipientLockKey($recipientType, $recipientId),
            self::RECIPIENT_LOCK_TTL,
        );

        // Acquire explicitly rather than via block($seconds, $callback): the callback
        // form releases the lock the moment the closure returns, and that is too early.
        // autoIssueForMembership() is driven from Membership's model hooks, i.e. from
        // INSIDE the caller's transaction, so our DB::transaction() below degrades to a
        // SAVEPOINT and the new row is still uncommitted when the closure returns.
        // Releasing there would let a concurrent generate for the same recipient take
        // the lock, see no committed row, and insert a SECOND live card — the exact
        // invariant this method exists to hold. Throws LockTimeoutException on timeout.
        $lock->block(self::RECIPIENT_LOCK_WAIT);

        // Captured INSIDE the transaction from the pre-refresh row, because
        // refreshIssueInPlace() clears cache_hash and flips render_status to
        // 'pending' — so by the time we reach the skip gate below, the row no
        // longer carries the values we must compare against.
        $refreshedFromHash = null;
        $refreshedFromRenderStatus = null;
        $refreshedFromFileId = null;
        $refreshedFromRenderCompletedAt = null;
        $wasRefreshed = false;

        try {
            $issue = DB::transaction(function () use (
                $recipientType, $recipientId, $actor, $template, $membershipId,
                &$refreshedFromHash, &$refreshedFromRenderStatus, &$refreshedFromFileId,
                &$refreshedFromRenderCompletedAt, &$wasRefreshed,
            ): IdCardIssue {
                $current = IdCardIssue::query()
                    ->where('recipient_type', $recipientType)
                    ->where('recipient_id', $recipientId)
                    ->current()
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->first();

                $payload = $this->buildPayloadForRecipient($recipientType, $recipientId);

                if (! $current) {
                    return $this->createDraft($template, $payload, $actor, $recipientType, $recipientId, $membershipId);
                }

                $refreshedFromHash = $current->cache_hash;
                $refreshedFromRenderStatus = $current->render_status;
                $refreshedFromFileId = $current->file_id;
                $refreshedFromRenderCompletedAt = $current->render_completed_at;
                $wasRefreshed = true;

                // Collapse any pre-existing duplicate live rows onto the one we keep.
                IdCardIssue::query()
                    ->where('recipient_type', $recipientType)
                    ->where('recipient_id', $recipientId)
                    ->whereKeyNot($current->getKey())
                    ->current()
                    ->update([
                        'superseded_at' => now(),
                        'superseded_by' => $actor?->id,
                    ]);

                return $this->refreshIssueInPlace($current, $template, $payload, $actor, $membershipId);
            });
        } catch (Throwable $e) {
            $lock->release();

            throw $e;
        }

        // Release only once the OUTERMOST transaction has committed and the row is
        // visible to everyone else. With no transaction open — the ordinary admin
        // Generate/Regenerate path — afterCommit() fires immediately, so this costs
        // nothing there. If the caller's transaction ultimately rolls back, no callback
        // fires and the lock lapses on its TTL, which is bounded and self-healing.
        DB::afterCommit(fn () => $lock->release());

        // CACHE-HASH SKIP GATE — the fix for "every Regenerate re-runs the full
        // Imagick/librsvg render". cache_hash was previously write-only (set by
        // RenderIdCardJob, never read), so a regenerate whose template+payload are
        // byte-identical to the last successful render still queued a full render.
        //
        // Skip the dispatch when the refreshed row's inputs hash to the SAME value
        // the previous successful render stored AND that render's output is still
        // live (render_status was 'ready' with a real file_id). refreshIssueInPlace()
        // preserves file_id (the member keeps their card), so restoring render_status
        // to 'ready' + re-stamping cache_hash + the previous render_completed_at
        // leaves the row exactly as it was — no work queued, no member-visible change,
        // and no null "last generated" timestamp on a ready card. $force bypasses the
        // gate so admins can still force a fresh render.
        //
        // ACCEPTED LIMITATIONS (deliberate — a maintainer widening the hash inputs
        // must revisit these):
        //  (a) The Renderer reads a few ORG-level Settings at render time that are NOT
        //      in payload_json and therefore NOT in the hash (e.g. org.tagline /
        //      president_name / secretary_name). Safe TODAY because those have no
        //      tenant-facing write path that would change them under a member; a future
        //      admin editor for them would need to fold them into the hash (here AND in
        //      RenderIdCardJob) or ready cards would render stale until forced.
        //  (b) DEPLOY-TIME render inputs — the layout SVGs on disk and config/id-cards.php
        //      — are not part of the hash (only the DB template row's updated_at is). A
        //      layout/config change ships NEW output for the same hash, so existing ready
        //      cards will NOT auto-re-render; they need a $force regenerate or a
        //      payload/template change. This is intentional (a deploy must not stampede
        //      the whole fleet through the render queue).
        if (! $force
            && $wasRefreshed
            && $refreshedFromRenderStatus === 'ready'
            && $refreshedFromFileId !== null
            && CacheHasher::matches(
                $refreshedFromHash,
                $issue->template_id,
                (string) $template->updated_at,
                $issue->payload_json ?? [],
            )
        ) {
            $issue->forceFill([
                'render_status' => 'ready',
                'cache_hash' => $refreshedFromHash,
                'render_completed_at' => $refreshedFromRenderCompletedAt ?? now(),
            ])->save();

            return $issue;
        }

        RenderIdCardJob::dispatch($issue->id)->afterCommit();

        return $issue;
    }

    /**
     * Auto-issue an ID card when a membership becomes active.
     *
     * Called from Membership::autoIssueIdCard() under booted() hooks.
     *
     * Routed through issueForRecipient(), so a RENEWAL (which creates a NEW
     * membership row) refreshes the member's existing live card in place instead
     * of minting a second one. The old membership-keyed idempotency check did the
     * opposite: it only recognised a card issued for *this same membership id*,
     * so every renewal produced another live card.
     */
    public function autoIssueForMembership(Membership $membership): ?IdCardIssue
    {
        if ($membership->status !== 'active') {
            return null;
        }

        $template = $this->defaultTemplate();

        if (! $template) {
            return null;
        }

        // Pre-flight: a membership whose member has vanished (or is unresolvable)
        // must not mint an empty card. Keeps the historical null-return contract.
        if (empty($this->buildMemberPayload($membership->member_id))) {
            return null;
        }

        return $this->issueForRecipient(
            'member',
            $membership->member_id,
            $membership->approver,
            $template,
            $membership->id,
        );
    }

    /**
     * Regenerate a member's ID card — refreshes the member's ONE live card in
     * place (same row, same serial, same files until the new render lands) or
     * mints one when they have none.
     *
     * Callers: the admin member-details "Regenerate" button and the Generated-cards
     * tab. Never throws on a member without a current term — the card simply
     * renders with a now() issue date and blank validity, mirroring the graceful
     * autoIssue/renderer behaviour.
     */
    public function regenerateForMember(Member $member, ?AdminUser $actor = null, bool $force = false): IdCardIssue
    {
        return $this->issueForRecipient(
            'member',
            $member->id,
            $actor,
            membershipId: ($member->activeMembershipTerm ?? $member->currentMembershipTerm)?->id,
            force: $force,
        );
    }

    /**
     * Bulk / row-level regenerate entry: re-derive the recipient (member,
     * board_member, founding_member) from an existing issue row and regenerate
     * exactly as regenerateForMember() does. Used by the Generated-cards tab's
     * bulk "Regenerate" action.
     *
     * NOTE FOR BULK CALLERS: N selected rows of the SAME recipient now collapse to
     * the SAME issue id, so dedupe the selection by recipientKeyFor() before
     * looping — otherwise the same row is refreshed (and re-dispatched) N times.
     */
    public function regenerateForIssue(IdCardIssue $issue, ?AdminUser $actor = null, bool $force = false): IdCardIssue
    {
        return $this->issueForRecipient(
            $issue->recipient_type,
            $issue->recipient_id,
            $actor,
            force: $force,
        );
    }

    /**
     * Stable identity of the recipient behind an issue row — the dedupe key for
     * bulk actions ("these 3 selected rows are all the same member").
     */
    public function recipientKeyFor(IdCardIssue $issue): string
    {
        return $issue->recipient_type.':'.$issue->recipient_id;
    }

    /**
     * DESTRUCTIVE-ACTION GUARD: would deleting this row leave its recipient with
     * NO live card at all?
     *
     * Deliberately NOT "is this card generated?": prod is full of duplicate live
     * pairs today and those must stay cleanable, so deleting ONE of two live rows
     * is allowed (the recipient keeps the other). Deleting the LAST live row is
     * not — under row-reuse that row IS the member's card (it may still hold the
     * rendered files of a card they have already printed).
     *
     * A superseded/revoked row is not live, so it is always safe to delete from
     * this predicate's point of view (pair it with hasRenderedArtifacts() when the
     * caller wants to protect printed history as well).
     */
    public function isSoleLiveCard(IdCardIssue $issue): bool
    {
        if ($issue->isRevoked() || $issue->isSuperseded()) {
            return false;
        }

        return ! IdCardIssue::query()
            ->where('recipient_type', $issue->recipient_type)
            ->where('recipient_id', $issue->recipient_id)
            ->whereKeyNot($issue->getKey())
            ->current()
            ->exists();
    }

    /**
     * Delete an issue UNLESS it is the recipient's last live card. Returns false
     * (deleting nothing) when the guard refuses.
     *
     * The check and the delete must be ONE atomic step. isSoleLiveCard() on its own is
     * check-then-act: two admins each deleting one row of a recipient's duplicate pair
     * both see a sibling, both decide "not sole", and both delete — walking the member
     * to ZERO live cards, exactly what the guard exists to prevent. Taking a row lock on
     * the recipient's live rows serialises the pair, so the second one re-reads a world
     * in which its sibling is already gone and correctly refuses.
     */
    public function deleteUnlessSoleLiveCard(IdCardIssue $issue): bool
    {
        return DB::transaction(function () use ($issue): bool {
            // Lock every live row for this recipient, so a concurrent delete for the
            // same recipient queues behind us instead of racing the count.
            IdCardIssue::query()
                ->where('recipient_type', $issue->recipient_type)
                ->where('recipient_id', $issue->recipient_id)
                ->current()
                ->lockForUpdate()
                ->get();

            $fresh = IdCardIssue::query()->whereKey($issue->getKey())->first();

            if (! $fresh) {
                return false;
            }

            if ($this->isSoleLiveCard($fresh)) {
                return false;
            }

            $fresh->delete();

            return true;
        });
    }

    /**
     * Revoke an issued card. A revoked card is invalid for verification and is
     * excluded from scopeCurrent() (so the mobile `me()` endpoint stops serving
     * it). Idempotent: re-revoking keeps the first revoked_at/actor.
     */
    public function revokeIssue(IdCardIssue $issue, ?AdminUser $actor = null): void
    {
        if ($issue->revoked_at !== null) {
            return;
        }

        $issue->forceFill([
            'revoked_at' => now(),
            'revoked_by' => $actor?->id,
        ])->save();
    }

    /**
     * Refresh a live card IN PLACE — the heart of the one-card-per-recipient
     * invariant. Called inside issueForRecipient()'s transaction, on a row already
     * taken with lockForUpdate().
     *
     * DELIBERATELY PRESERVED (do not "clean these up"):
     *  - `serial` — it is baked into the printed QR and into /verify/id-card/{serial}.
     *    Keeping it means an already-printed card still verifies after a
     *    data-correction regenerate, and it keeps the render output on a stable
     *    storage path.
     *  - `file_id` / `back_file_id` — the recipient must keep seeing their OLD card
     *    until the new render lands (and must keep it FOREVER if the new render
     *    fails). finalize() swaps them only once new bytes exist on disk.
     *  - `status` — a card that has already rendered stays `generated`. The three
     *    read paths that serve a member their card (Api\V1\IdCards\IdCardController,
     *    Web\UserDashboardController, Web\IdCardVerificationController) all filter
     *    `status = generated`; downgrading the row to `draft` would blank the
     *    member's card for the whole re-render window and permanently on a failed
     *    re-render — the exact regression the file_id preservation above exists to
     *    prevent. `render_status = pending` is the single source of truth for "a
     *    re-render is in flight" and is what the admin UI polls. A row that never
     *    rendered stays `draft`.
     *  - `visible_to_member`, `created_at`, `issued_at` — the card's identity/history.
     *  - `issued_by` — a null actor (auto-issue, console) never erases a known issuer.
     *
     * RESET: template, membership link, validity, payload (rebuilt through the
     * field-slot map), render_status, and every render bookkeeping/failure column —
     * so the row is a clean "render me" instruction with an intact previous card
     * hanging off it.
     *
     * @param  array<string, mixed>  $payload
     */
    private function refreshIssueInPlace(
        IdCardIssue $issue,
        IdCardTemplate $template,
        array $payload,
        ?AdminUser $actor,
        ?int $membershipId,
    ): IdCardIssue {
        $payload = $this->applyFieldSlotMap($template, $payload, $issue->recipient_type, $issue->recipient_id);

        $issue->forceFill([
            'template_id' => $template->id,
            'membership_id' => $membershipId ?? $issue->membership_id,
            'issued_by' => $actor?->id ?? $issue->issued_by,
            'valid_from' => $payload['valid_from'] ?? now()->toDateString(),
            'valid_until' => $payload['valid_until'] ?? null,
            'payload_json' => $payload,
            'status' => $issue->hasRenderedArtifacts()
                ? IdCardIssue::STATUS_GENERATED
                : IdCardIssue::STATUS_DRAFT,
            'render_status' => 'pending',
            'render_started_at' => null,
            'render_completed_at' => null,
            'render_error' => null,
            'failure_reason' => null,
            'cache_hash' => null,
        ])->save();

        return $issue;
    }

    /**
     * The tenant's ID-card template: the default one, else the oldest.
     */
    private function defaultTemplate(): ?IdCardTemplate
    {
        return IdCardTemplate::query()
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->first();
    }

    /**
     * @throws RuntimeException when no ID card template is configured (a tenant
     *                          misconfiguration — every id_cards tenant is seeded
     *                          a default template).
     */
    private function requireDefaultTemplate(): IdCardTemplate
    {
        return $this->defaultTemplate()
            ?? throw new RuntimeException('No ID card template configured for this tenant.');
    }

    /**
     * Members carry their validity from the term currently IN EFFECT — the
     * ACTIVE term. Only fall back to the newest term of any status when there is
     * no active term (a brand-new pending first membership, or an all-expired
     * history). This is what links the persisted IdCardIssue to a term, so it
     * must never point at a not-yet-started pending renewal. Board and founding
     * members have no membership link at all.
     */
    private function resolveMembershipId(string $recipientType, int $recipientId): ?int
    {
        if ($recipientType !== 'member') {
            return null;
        }

        $member = Member::with(['activeMembershipTerm', 'currentMembershipTerm'])
            ->find($recipientId);

        return ($member?->activeMembershipTerm ?? $member?->currentMembershipTerm)?->id;
    }

    /**
     * Tenant-scoped so a shared cache store (CacheTenancyBootstrapper is disabled)
     * cannot let one tenant's generate block another tenant's.
     */
    private function recipientLockKey(string $recipientType, int $recipientId): string
    {
        $tenantKey = tenancy()->initialized ? (string) tenant()->getTenantKey() : 'central';

        return 'idcard-issue:'.$tenantKey.':'.$recipientType.':'.$recipientId;
    }

    /**
     * @return Collection<int, IdCardIssue>
     */
    public function listRecent(IdCardTemplate $template, int $limit = 10): Collection
    {
        return IdCardIssue::query()
            ->where('template_id', $template->id)
            ->latest('created_at')
            ->limit($limit)
            ->with(['issuer', 'file', 'backFile'])
            ->get();
    }

    /**
     * Persist a finished render onto the issue row.
     *
     * ONLY EVER CALLED BY RenderIdCardJob, AFTER Renderer::render() has returned
     * the new bytes. Preserve that: it is what makes the purge below non-speculative
     * — a failed render never touches the previous card.
     *
     * Row-reuse makes this method safety-critical. The refreshed row keeps its id
     * AND its serial, so the new PNGs land on the IDENTICAL storage paths as the
     * previous render (`id-cards/issues/{id}/{serial}-front.png`). Three things
     * follow, and each used to be a bug:
     *
     *  1. WRITE THROUGH A TEMP FILE, THEN RENAME. Writing straight onto the live
     *     path would truncate the member's existing card the moment the write
     *     starts — a disk-full/EIO write then leaves them with a corrupt image.
     *     We stage to a temp file and `move()` (rename(2), atomic on the same
     *     filesystem) onto the final path, so the previous card stays byte-intact
     *     until a COMPLETE new one is ready to take its place.
     *  2. NEVER DELETE A BLOB WE JUST WROTE. The old File row usually points at the
     *     exact path we just rewrote. The previous implementation deleted the old
     *     file AFTER writing the new one — i.e. it deleted its own output and left
     *     a File row pointing at nothing. The purge below is PATH-AWARE: the old
     *     File *row* is always dropped, but its blob is deleted only when it is not
     *     one of the paths we just wrote (which is how the long-standing orphan is
     *     also fixed: flipping `has_back` off leaves `{serial}-back.png` on disk
     *     forever because back_file_id is simply nulled).
     *  3. FAIL LOUDLY. config/filesystems.php sets `'throw' => false`, so
     *     Storage::put() returns false instead of throwing. Ignoring that return
     *     value meant a disk-full write produced: File row created, status
     *     generated, render_status ready — and no image. The member's card silently
     *     destroyed. Every write is now throw_unless()'d, so the job fails, retries
     *     (see RenderIdCardJob::$tries) and leaves a visible failure signal, with
     *     the previous card still intact.
     *
     * Writes are ordered front → back → DB, so a failing back write cannot strand
     * an orphan front File row: no DB mutation happens until BOTH faces are on disk.
     *
     * @throws RuntimeException when a storage write/move fails
     */
    public function finalize(IdCardIssue $issue, string $frontBinary, ?string $backBinary = null, string $disk = 'private'): IdCardIssue
    {
        $storage = Storage::disk($disk);

        $directory = 'id-cards/issues/'.$issue->id;
        $storage->makeDirectory($directory);

        $frontFilename = $issue->serial.'-front.png';
        $frontPath = $directory.'/'.$frontFilename;

        $backFilename = $issue->serial.'-back.png';
        $backPath = $directory.'/'.$backFilename;

        /** @var array<string, string> $staged final path => temp path awaiting its move */
        $staged = [];
        /** @var array<string, string> $backups final path => the previous file, renamed aside */
        $backups = [];
        /** @var list<string> $swapped final paths already carrying the NEW bytes */
        $swapped = [];

        try {
            // Phase 1 — stage BOTH faces. Nothing live is touched yet, so a failed
            // write (disk full) leaves the previous card completely intact.
            $staged[$frontPath] = $this->stage($storage, $frontPath, $frontBinary);

            if ($backBinary !== null) {
                $staged[$backPath] = $this->stage($storage, $backPath, $backBinary);
            }

            // Phase 2 — move the CURRENT live faces aside before swapping any of them.
            // Without this, a front that moves successfully followed by a back that
            // fails leaves the card mixed: NEW front + OLD back, on a row whose DB
            // state was never updated. Because the paths are stable (same id + serial),
            // that corrupt pair is what the member and the printer would then get.
            foreach (array_keys($staged) as $finalPath) {
                if ($storage->exists($finalPath)) {
                    $backupPath = $finalPath.'.bak.'.Str::lower(Str::random(12));

                    throw_unless(
                        $storage->move($finalPath, $backupPath),
                        new RuntimeException("Failed to set the previous ID card aside from [{$finalPath}]."),
                    );

                    $backups[$finalPath] = $backupPath;
                }
            }

            // Phase 3 — rename each staged file onto its live path. rename(2) is
            // atomic on the same filesystem: the live file is either the old one
            // or the complete new one, never a half-written one.
            foreach ($staged as $finalPath => $tempPath) {
                throw_unless(
                    $storage->move($tempPath, $finalPath),
                    new RuntimeException("Failed to move ID card render onto [{$finalPath}]."),
                );

                unset($staged[$finalPath]);
                $swapped[] = $finalPath;
            }

            // Every face landed. The previous card is now genuinely superseded on disk.
            foreach ($backups as $backupPath) {
                $storage->delete($backupPath);
            }

            $backups = [];
        } catch (Throwable $e) {
            // Roll the swap back so the member keeps the card they already had, whole.
            // This is what makes "the previous card survives any failure" true rather
            // than aspirational — it previously held only for a put() failure.
            foreach ($swapped as $finalPath) {
                $storage->delete($finalPath);
            }

            foreach ($backups as $finalPath => $backupPath) {
                $storage->move($backupPath, $finalPath);
            }

            throw $e;
        } finally {
            // Anything still staged never made it onto its live path — bin it.
            foreach ($staged as $tempPath) {
                $storage->delete($tempPath);
            }
        }

        $previousFrontId = $issue->file_id;
        $previousBackId = $issue->back_file_id;

        // Paths whose blobs are the render we just wrote — never delete these.
        $writtenPaths = [$frontPath];
        if ($backBinary !== null) {
            $writtenPaths[] = $backPath;
        }

        DB::transaction(function () use (
            $issue, $disk, $frontPath, $frontFilename, $frontBinary,
            $backPath, $backFilename, $backBinary,
            $previousFrontId, $previousBackId, $writtenPaths
        ): void {
            // updateOrCreate keyed on `path`, NOT create: the path is stable across a
            // regenerate (same issue id + same serial), and files.path is UNIQUE, so a
            // plain insert collides with the previous render's row (1062). Reusing the
            // row at that path keeps its primary key, which conveniently means file_id /
            // back_file_id stay valid and never transiently null.
            $frontFile = File::query()->updateOrCreate(
                ['path' => $frontPath],
                [
                    'disk' => $disk,
                    'original_name' => $frontFilename,
                    'mime_type' => 'image/png',
                    'size' => strlen($frontBinary),
                    'scope' => 'private',
                    'collection' => 'id_card_issue_front',
                ],
            );

            $backFileId = null;

            if ($backBinary !== null) {
                $backFileId = File::query()->updateOrCreate(
                    ['path' => $backPath],
                    [
                        'disk' => $disk,
                        'original_name' => $backFilename,
                        'mime_type' => 'image/png',
                        'size' => strlen($backBinary),
                        'scope' => 'private',
                        'collection' => 'id_card_issue_back',
                    ],
                )->id;
            }

            $issue->forceFill([
                'file_id' => $frontFile->id,
                'back_file_id' => $backFileId,
                'status' => IdCardIssue::STATUS_GENERATED,
                'issued_at' => now(),
                'render_completed_at' => now(),
                'render_error' => null,
            ])->save();

            // Drop any PREVIOUS File row that is no longer referenced — e.g. the old
            // back row when has_back flips off, or a legacy row that sat at a different
            // path. A row we just reused via updateOrCreate keeps its id, so guard it
            // out: purging it would delete the row (and, without the writtenPaths guard,
            // the blob) we just refreshed.
            $keepIds = array_filter([$frontFile->id, $backFileId]);

            foreach (array_filter([$previousFrontId, $previousBackId]) as $previousId) {
                if (! in_array($previousId, $keepIds, true)) {
                    $this->purgeReplacedFile($previousId, $disk, $writtenPaths);
                }
            }
        });

        return $issue->fresh(['file', 'backFile']);
    }

    /**
     * Write bytes to a temp file next to their eventual home and return its path.
     *
     * Storage::put() returns FALSE (never throws) on this disk — config/filesystems.php
     * sets `'throw' => false` — so its return value is the ONLY failure signal there
     * is. Ignoring it is what let a disk-full render report success with no image.
     *
     * @param  \Illuminate\Contracts\Filesystem\Filesystem  $storage
     *
     * @throws RuntimeException
     */
    private function stage($storage, string $path, string $binary): string
    {
        $tempPath = $path.'.'.Str::lower(Str::random(12)).'.tmp';

        throw_unless(
            $storage->put($tempPath, $binary),
            new RuntimeException("Failed to write ID card render to [{$tempPath}] (disk full or unwritable?)."),
        );

        return $tempPath;
    }

    /**
     * Drop a superseded File row. Its blob is deleted ONLY when it is not one of
     * the paths the current render just wrote — otherwise we would delete the new
     * card and leave a File row pointing at nothing.
     *
     * @param  array<int, string>  $writtenPaths
     */
    private function purgeReplacedFile(?int $fileId, string $disk, array $writtenPaths): void
    {
        if (! $fileId) {
            return;
        }

        $file = File::query()->find($fileId);

        if (! $file) {
            return;
        }

        $isFreshlyWritten = $file->disk === $disk && in_array($file->path, $writtenPaths, true);

        if (! $isFreshlyWritten) {
            Storage::disk($file->disk)->delete($file->path);
        }

        $file->delete();
    }

    /**
     * @return array<string, mixed>
     */
    public function buildPayloadForRecipient(string $recipientType, int $recipientId): array
    {
        return match ($recipientType) {
            'member' => $this->buildMemberPayload($recipientId),
            'board_member' => $this->buildBoardMemberPayload($recipientId),
            'founding_member' => $this->buildFoundingMemberPayload($recipientId),
            default => [],
        };
    }

    /**
     * Resolve the template's configurable field-slot map into payload tokens.
     *
     * `options_json.fields` is an ordered array of bindings, each shaped like:
     *   { "token": "citizenship_no", "source": "custom:citizenship_number" }
     *
     * `source` grammar (kind:key, with an optional `|bs` suffix):
     *   - column:<path>  → a fixed member column OR a dotted, null-safe relation
     *                      path (e.g. `phone`, `member.created_at`,
     *                      `latestMembershipRequest.submitted_at`).
     *   - custom:<code>  → a per-tenant registration custom-field value, read from
     *                      the request's denormalized custom_field_values JSON and
     *                      falling back to the normalized field-values table.
     *   - text:<literal> → an org-level constant printed verbatim (e.g. estd year,
     *                      registration numbers). Not member-gated — renders for
     *                      every recipient type.
     *   - |bs suffix     → interpret the resolved value as an AD date and format it
     *                      as the long Nepali BS string (works on column dates too).
     *
     * The mechanism is fully generic + config-driven: no tenant-specific codes are
     * baked in here. Every declared token is ALWAYS written to the payload (blank
     * when unresolved) so the Renderer prints it blank rather than leaking the raw
     * token — mirroring the graceful validity/lifetime pattern. Nothing here throws
     * on a missing field/relation/recipient.
     *
     * GENERIC ROW-SLOT ALIASES (added for the superadmin field-slot PICKER —
     * `App\Livewire\Superadmin\Tenants\TenantIdCard`): institutional-portrait-v2's
     * front.svg has exactly SIX physical "member info" row positions (below the
     * always-shown नाम/name row, above the always-shown issue/expiry rows). Those
     * six rows read GENERIC `{{field_slot_N}}` / `{{field_slot_N_label}}` tokens
     * (N = 1..6) rather than the historical fixed names (position,
     * permanent_address, …), so a tenant can point ANY of their available fields —
     * not just those six — at a row, with the row's PRINTED LABEL following the
     * field the tenant actually picked (never a stale/mismatched label).
     *
     * An entry claims a row slot IFF it carries a non-blank `label_ne` — every
     * entry the picker writes sets one; the three literal branding tokens (estd,
     * reg_no_primary, reg_no_secondary) deliberately do NOT, so they are excluded
     * automatically and keep rendering only via their own named token, exactly as
     * before. This is 100% backward compatible with already-persisted templates
     * (NCDA, pre-picker Rolpali): their existing six labelled entries are already
     * in row order, so they alias onto field_slot_1..6 with ZERO data migration.
     * Slots beyond the sixth labelled entry are left unaliased (defensive only —
     * the picker itself caps at six).
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyFieldSlotMap(IdCardTemplate $template, array $payload, string $recipientType, int $recipientId): array
    {
        $options = is_array($template->options_json) ? $template->options_json : [];
        $fields = $options['fields'] ?? null;

        if (! is_array($fields) || $fields === []) {
            return $payload;
        }

        // Only members carry registration custom-field values + the relations the
        // column paths walk; board/founding recipients resolve every slot to blank.
        $member = $recipientType === 'member'
            ? Member::with([
                'user', 'province', 'district', 'localLevel',
                'latestMembershipRequest.fieldValues.registrationField',
            ])->find($recipientId)
            : null;

        $rowSlot = 0;

        foreach ($fields as $field) {
            if (! is_array($field)) {
                continue;
            }

            $token = $field['token'] ?? null;
            $source = $field['source'] ?? null;

            if (! is_string($token) || $token === '' || ! is_string($source) || $source === '') {
                continue;
            }

            // Always set the token — blank when the source can't be resolved.
            $resolved = $this->resolveSlotSource($source, $member) ?? '';
            $payload[$token] = $resolved;

            $label = $field['label_ne'] ?? null;
            if (is_string($label) && trim($label) !== '') {
                $rowSlot++;
                if ($rowSlot <= 6) {
                    $payload['field_slot_'.$rowSlot] = $resolved;
                    $payload['field_slot_'.$rowSlot.'_label'] = $label;
                }
            }
        }

        return $payload;
    }

    /**
     * Resolve a single slot-map `source` expression against a member.
     *
     * Returns null when the value can't be resolved (the caller blanks the token).
     */
    private function resolveSlotSource(string $source, ?Member $member): ?string
    {
        $asBs = false;
        if (str_ends_with($source, '|bs')) {
            $asBs = true;
            $source = substr($source, 0, -3);
        }

        $parts = explode(':', $source, 2);
        if (count($parts) !== 2) {
            return null;
        }

        [$kind, $key] = $parts;
        $key = trim($key);

        if ($key === '') {
            return null;
        }

        $raw = match ($kind) {
            'column' => $member ? $this->resolveMemberColumn($member, $key) : null,
            'custom' => $member ? $this->resolveCustomField($member, $key) : null,
            'text' => $key, // org-level literal constant, not member-gated
            default => null,
        };

        if ($raw === null || $raw === '') {
            return null;
        }

        return $asBs ? $this->formatBsLong($raw) : $this->stringifySlotValue($raw);
    }

    /**
     * Resolve a `column:<path>` source: a common alias, a dotted null-safe
     * relation path over the member, or a direct member attribute. Returns the
     * RAW value (Carbon/scalar) so a `|bs` modifier can still convert dates.
     */
    private function resolveMemberColumn(Member $member, string $attr): mixed
    {
        // A composed "Local level, District, Province" convenience alias.
        if ($attr === 'address') {
            return $this->composeAddress($member) ?: null;
        }

        // Aliases that derive from a relation without needing a dotted path.
        $aliases = [
            'phone' => 'user.phone',
            'email' => 'user.email',
            'name' => 'user.name',
            'province' => 'province.name_en',
            'district' => 'district.name_en',
            'local_level' => 'localLevel.name_en',
        ];

        $path = $aliases[$attr] ?? $attr;

        // A leading `member.` refers to the member root itself
        // (e.g. `member.created_at` → $member->created_at).
        if (str_starts_with($path, 'member.')) {
            $path = substr($path, 7);
        }

        // data_get walks Eloquent relations as properties and short-circuits to
        // null on any missing hop — a safe generic dotted-path resolver.
        return data_get($member, $path);
    }

    /**
     * Resolve a `custom:<code>` source from the member's latest membership
     * request: the denormalized custom_field_values JSON first (keyed by field
     * code), then the normalized membership_request_field_values table.
     */
    private function resolveCustomField(Member $member, string $code): ?string
    {
        $request = $member->latestMembershipRequest;

        if (! $request) {
            return null;
        }

        // Fast path — denormalized JSON keyed by registration_field code.
        $json = $request->custom_field_values;
        if (is_array($json) && array_key_exists($code, $json)) {
            $value = $json[$code];
            if (is_scalar($value) && (string) $value !== '') {
                return (string) $value;
            }
        }

        // Fallback — normalized rows joined to their registration field by code.
        $match = $request->fieldValues
            ->first(fn ($fv) => $fv->registrationField?->code === $code);

        $value = $match?->value;

        return (is_scalar($value) && (string) $value !== '') ? (string) $value : null;
    }

    /**
     * Normalize a resolved slot value to a printable string. Carbon dates render
     * as ISO "Y-m-d"; non-scalar values are dropped (blank token).
     */
    private function stringifySlotValue(mixed $value): ?string
    {
        if ($value instanceof CarbonInterface) {
            return $value->format('Y-m-d');
        }

        if (is_bool($value)) {
            return $value ? '1' : '';
        }

        if (! is_scalar($value)) {
            return null;
        }

        $string = (string) $value;

        return $string === '' ? null : $string;
    }

    /**
     * Convert an AD date value (Carbon or parseable string) to the long Nepali
     * BS string "‹Devanagari year› ‹Nepali month name› ‹Devanagari day›"
     * (e.g. "२०८१ बैशाख १"). Returns null when the value isn't a valid date or
     * falls outside the supported BS range.
     *
     * The `गते` suffix is intentionally OMITTED here: `|bs` drives membership/
     * join dates (सदस्यता मिति) which the mockup renders without गते. The card's
     * official issue/expiry dates (जारी/समाप्त मिति) keep गते and are formatted
     * in the Renderer, not through this slot path.
     */
    private function formatBsLong(mixed $value): ?string
    {
        try {
            $date = $value instanceof CarbonInterface ? $value : Carbon::parse((string) $value);
        } catch (Throwable) {
            return null;
        }

        try {
            $bs = app(NepaliCalendar::class)->toBs($date);
        } catch (Throwable) {
            return null;
        }

        return $bs ? BsDateFormatter::long($bs, withSuffix: false) : null;
    }

    protected function generateSerial(): string
    {
        do {
            $serial = sprintf(
                'IDC-%s-%s',
                now()->format('Ymd'),
                Str::upper(Str::random(5))
            );
        } while (IdCardIssue::query()->where('serial', $serial)->exists());

        return $serial;
    }

    /*
     * REMOVED — markRenderFailed() + deleteFile().
     *
     * markRenderFailed() nulled file_id/back_file_id and downgraded the row to
     * draft on a render failure. Nothing ever called it on the ID-card side (only
     * the Certificates twin, App\Services\Certificates\IssueService, is wired — by
     * RenderCertificateJob's PNG rollback). Under row-reuse it was a loaded gun
     * pointed at the exact property this change exists to protect: a failed
     * RE-render would have deleted the member's previous, perfectly good card.
     * Deleted rather than guarded, so it cannot be re-wired by mistake. A render
     * failure is already recorded by RenderIdCardJob (render_status=failed +
     * failure_reason) and, by design, leaves the previous card untouched.
     *
     * deleteFile() went with it — finalize() now uses the path-aware
     * purgeReplacedFile(), which is the only correct way to delete a file whose
     * path the new render may have just rewritten.
     */

    private function buildMemberPayload(int $memberId): array
    {
        $member = Member::with([
            'user', 'membershipType', 'activeMembershipTerm', 'currentMembershipTerm',
            'province', 'district', 'localLevel',
        ])->find($memberId);

        if (! $member) {
            return [];
        }

        // The card's validity must reflect the term currently IN EFFECT — the
        // ACTIVE term — because these dates are PERSISTED into the IdCardIssue
        // and baked into the rendered PNG, then served verbatim by the mobile
        // id-card endpoints. A not-yet-started pending renewal (newer term_start)
        // would otherwise stamp an unearned extra year of validity. Fall back to
        // the newest term of any status only when there is no active term.
        $term = $member->activeMembershipTerm ?? $member->currentMembershipTerm;

        return [
            'name' => $member->user?->name ?? '',
            'member_code' => $member->member_code ?? '',
            'membership_type' => $member->membershipType?->name_en ?? '',
            'membership_type_ne' => $member->membershipType?->name_ne ?? '',
            'photo_url' => $member->profilePhotoUrl(),
            'valid_from' => $term?->term_start?->toDateString() ?? now()->toDateString(),
            'valid_until' => $term?->is_lifetime ? null : $term?->term_end?->toDateString(),
            'is_lifetime' => (bool) $term?->is_lifetime,
            'address' => $this->composeAddress($member),
            'province' => $member->province?->name_en ?? '',
            'phone' => $member->user?->phone ?? '',
            'email' => $member->user?->email ?? '',
            'org_name' => (string) Settings::get('org.name_en', ''),
            'org_name_ne' => (string) Settings::get('org.name_ne', ''),
        ];
    }

    /**
     * A composed "Local level, District, Province" address (English names) from
     * the member's structured location. Blank when the member has none — the
     * free-text `users.user_address` fallback died with the column.
     */
    private function composeAddress(Member $member): string
    {
        $parts = array_filter([
            $member->localLevel?->name_en,
            $member->district?->name_en,
            $member->province?->name_en,
        ]);

        return implode(', ', $parts);
    }

    private function buildBoardMemberPayload(int $boardMemberId): array
    {
        $member = BoardMember::find($boardMemberId);

        if (! $member) {
            return [];
        }

        return [
            'name' => $member->full_name_en ?? '',
            'member_code' => 'BM-'.str_pad((string) $member->id, 4, '0', STR_PAD_LEFT),
            'membership_type' => $member->role_title_en ?? 'Board Member',
            'photo_url' => $member->photo_path ? Storage::disk('public')->url($member->photo_path) : null,
            'valid_from' => now()->toDateString(),
            'valid_until' => null,
            'is_lifetime' => false,
            'province' => '',
        ];
    }

    private function buildFoundingMemberPayload(int $foundingMemberId): array
    {
        $member = FoundingMember::find($foundingMemberId);

        if (! $member) {
            return [];
        }

        return [
            'name' => $member->full_name_en ?? '',
            'member_code' => 'FM-'.str_pad((string) $member->id, 4, '0', STR_PAD_LEFT),
            'membership_type' => 'Founding Member',
            'photo_url' => $member->photo_path ? Storage::disk('public')->url($member->photo_path) : null,
            'valid_from' => now()->toDateString(),
            'valid_until' => null,
            'is_lifetime' => true,
            'province' => '',
        ];
    }
}
