<?php

namespace App\Support\Members;

use App\Models\File;
use App\Models\IdCardIssue;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * Single source of truth for "may this user reach the ID-card surface, and which
 * card is theirs right now?".
 *
 * WHY THIS EXISTS. The bottom-nav ID Card tab and the /you shortcut used to be
 * gated on `$user->is_member && $member && $member->is_active` — a MEMBERSHIP
 * predicate, not a CARD predicate. Two consequences, both bugs:
 *
 *  1. MembershipDeprovisioningService flips `users.is_member = false` AND
 *     `members.is_active = false` when a term lapses. A member holding a
 *     perfectly valid, un-revoked issued card lost the button to look at it.
 *  2. Only two onboarding paths ever set `is_member = true`, so members created
 *     any other way (import, admin create, …) never got the flag — and so never
 *     got the tab — even with a card in hand.
 *
 * The gate is therefore `isVerified() || currentIssue() !== null` — a strict
 * SUPERSET of the old rule, so nothing that shows today can disappear. A tenant
 * that has never issued a card still shows nothing to a non-verified user.
 *
 * NO MODULE GATE ON PURPOSE. `MenuTree::routeModule('dashboard.id-card')`
 * returns null (the route lives in the `cms_pages` group), so no `module:id_cards`
 * gate has ever applied to this surface. Adding one here would newly HIDE the
 * card from members who already hold one — a regression dressed up as a fix.
 *
 * "Current" matches the mobile `/api/v1/me/id-card` semantics exactly: the
 * member's latest issue that is member-visible, not superseded and not revoked
 * (IdCardIssue::scopeCurrent()). Render status is deliberately NOT part of it —
 * a still-rendering card is a card; the UI shows a "being prepared" state for it.
 *
 * MEMOISATION BOUNDARY (read before trusting it). The per-issue lookup is
 * memoised in the CONTAINER, keyed by tenant + user id + member id:
 *
 *   - PHP-FPM: the container is built and torn down per request, so the memo
 *     lives exactly one request. Nothing to leak.
 *   - Queue worker: `queue:work` holds ONE long-lived container across many
 *     jobs, so the memo genuinely survives between jobs. It cannot serve the
 *     WRONG member's card (tenant + user + member are all in the key), but it
 *     CAN serve a STALE card to a repeated (tenant, member) lookup inside one
 *     worker process. Anything in a job that must observe a just-regenerated
 *     card must call flush() first. This class is a read-path helper for the web
 *     surface; do not treat it as a job-safe cache.
 */
class MemberIdCardAccess
{
    /** Container binding that holds the per-process memo array. */
    private const MEMO_KEY = 'members.id_card_access.memo';

    /** The card is rendered and downloadable. */
    public const STATE_READY = 'ready';

    /** The render pipeline is still working (pending/rendering). */
    public const STATE_PREPARING = 'preparing';

    /** Render failed, or the row is otherwise not serveable. */
    public const STATE_FAILED = 'failed';

    /**
     * The legacy membership predicate. Kept as the FIRST half of canSee() so the
     * new gate is a superset of the old one, and so a verified member with no
     * card yet still reaches the page (and gets the labelled preview).
     */
    public static function isVerified(?User $user): bool
    {
        if ($user === null) {
            return false;
        }

        $member = $user->member;

        return (bool) $user->is_member
            && $member !== null
            && (bool) $member->is_active;
    }

    /**
     * The member's CURRENT id-card issue, or null.
     *
     * Same predicate as GET /api/v1/me/id-card: recipient is this member, visible
     * to the member, not superseded, not revoked, latest first. Front/back File
     * rows are eager-loaded because every caller immediately needs them.
     */
    public static function currentIssue(?User $user): ?IdCardIssue
    {
        if ($user === null) {
            return null;
        }

        $member = $user->member;

        if ($member === null) {
            return null;
        }

        $key = self::memoKey((int) $user->id, (int) $member->id);
        $memo = self::memo();

        if (array_key_exists($key, $memo)) {
            return $memo[$key];
        }

        $issue = IdCardIssue::query()
            ->where('recipient_type', 'member')
            ->where('recipient_id', $member->id)
            ->where('visible_to_member', true)
            ->current()
            ->with(['file', 'backFile'])
            ->latest('id')
            ->first();

        $memo[$key] = $issue;
        app()->instance(self::MEMO_KEY, $memo);

        return $issue;
    }

    /**
     * The gate. Superset of the legacy verified-only rule: a member who HOLDS a
     * card sees the ID Card entry even when their membership flags have lapsed.
     */
    public static function canSee(?User $user): bool
    {
        return self::isVerified($user) || self::currentIssue($user) !== null;
    }

    /**
     * Map an issue to the member-facing render state.
     *
     * STATUS_GENERATED wins over a `failed` render_status ON PURPOSE: a failed
     * RE-render lands on the row that still holds the member's previous, valid
     * card (see IdCardIssue::scopeNeverRendered()), and that card is still on
     * disk. Treating the row as failed would blank out a card the member is
     * legitimately holding. Same precedence the mobile endpoint uses.
     */
    public static function renderState(IdCardIssue $issue): string
    {
        if ($issue->status === IdCardIssue::STATUS_GENERATED) {
            return self::STATE_READY;
        }

        if ($issue->render_status === 'failed'
            || $issue->render_error !== null
            || $issue->failure_reason !== null) {
            return self::STATE_FAILED;
        }

        return self::STATE_PREPARING;
    }

    /**
     * Are the bytes actually on disk? A File row can outlive its blob (manual
     * cleanup, a restore that missed storage/, a half-finished import), and an
     * <img> pointed at a missing blob renders as a broken-image glyph. Callers
     * degrade to the neutral "not available" state instead.
     */
    public static function fileIsPresent(?File $file): bool
    {
        if ($file === null) {
            return false;
        }

        return Storage::disk($file->disk)->exists($file->path);
    }

    /**
     * The versioned URL for ONE face of an issue, or null when that face has no
     * bytes on disk (front-only template, or a File row that outlived its blob).
     *
     * ONE definition of the URL shape, so the view never hand-builds it:
     *
     *   /dashboard/id-card/{front|back}?v={id}-{updated_at}[&download=1]
     *
     * NO IDENTIFIER in the path — the streaming controller resolves the issue from
     * auth alone (see MemberIdCardImageController). The `v` param is a CACHE
     * BUSTER, not an identifier: a regenerate REFRESHES the member's existing issue
     * row in place (the id is stable), so without it a browser holding the previous
     * face under `Cache-Control: private, max-age=…` would keep serving the OLD
     * card after a regenerate. `updated_at` moves, the URL moves, the new card is
     * fetched — while an unchanged card stays cached.
     */
    public static function faceUrl(IdCardIssue $issue, string $side, bool $download = false): ?string
    {
        $file = $side === 'back' ? $issue->backFile : $issue->file;

        if (! self::fileIsPresent($file)) {
            return null;
        }

        $query = ['v' => $issue->id.'-'.($issue->updated_at?->getTimestamp() ?? 0)];

        if ($download) {
            $query['download'] = 1;
        }

        return route('dashboard.id-card.image', ['side' => $side]).'?'.http_build_query($query);
    }

    /** Drop the memo (tests, and any job that must re-read after a regenerate). */
    public static function flush(): void
    {
        app()->forgetInstance(self::MEMO_KEY);
    }

    /**
     * @return array<string, IdCardIssue|null>
     */
    private static function memo(): array
    {
        return app()->bound(self::MEMO_KEY) ? app(self::MEMO_KEY) : [];
    }

    /**
     * Tenant + user + member. The tenant segment is what stops one tenant's
     * lookup from answering another's inside a long-lived worker container; the
     * user/member segments stop it inside a single tenant.
     */
    private static function memoKey(int $userId, int $memberId): string
    {
        $tenant = (function_exists('tenancy') && tenancy()->initialized)
            ? (string) tenant()->getTenantKey()
            : 'central';

        return $tenant.'|u'.$userId.'|m'.$memberId;
    }
}
