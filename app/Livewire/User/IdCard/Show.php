<?php

namespace App\Livewire\User\IdCard;

use App\Models\IdCardIssue;
use App\Models\Member;
use App\Models\User;
use App\Services\IdCards\QrCodeGenerator;
use App\Support\Members\MemberIdCardAccess;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Member-facing digital ID card screen (/dashboard/id-card).
 *
 * ── What changed and why ─────────────────────────────────────────────────────
 * This component used to HAND-BUILD a lookalike card from Member/User/QR and
 * never once read IdCardIssue. The member was therefore shown a decent-looking
 * FAKE while the real, admin-issued card — the rendered front/back PNGs that get
 * printed and verified — sat unreachable on the private disk. It now renders the
 * REAL card and keeps the hand-built one only as a clearly-labelled PREVIEW for
 * members who have no issue yet, so the page is never empty.
 *
 * ── The five states (mutually exclusive; the preview NEVER sits next to a real
 *    card) ─────────────────────────────────────────────────────────────────────
 *   ready       → the issued front (+ back, if any) PNGs, each with a Download.
 *   preparing   → render_status pending/rendering. Friendly copy + wire:poll, so
 *                 the card appears by itself the moment the queue finishes.
 *   unavailable → render failed, OR ready-but-the-bytes-are-gone. NEUTRAL copy.
 *                 `failure_reason` / `render_error` are NEVER rendered: they carry
 *                 ImagickException text and absolute font paths.
 *   preview     → verified member, no issue yet. The old hand-built card, badged
 *                 as a preview so it can't be mistaken for the official one.
 *   none        → not verified and no card. The pre-existing friendly state.
 *
 * Revoked / superseded / visible_to_member=false issues are simply not
 * "current" (IdCardIssue::scopeCurrent()) and so never reach any branch — a
 * member whose card was revoked falls back to preview/none, never to a card.
 *
 * ── Access ───────────────────────────────────────────────────────────────────
 * Gating for the NAV entry lives in MemberIdCardAccess::canSee() (has-a-card OR
 * verified). This page itself is deliberately more permissive still: any
 * authenticated user may open the URL and gets a friendly state — never a
 * 403/500, never someone else's card.
 *
 * NO IDOR: the member is ALWAYS derived from the authenticated user. There is no
 * member/issue id in the request, route, or query — including on the image route
 * this component links to (/dashboard/id-card/{side}, side ∈ front|back), which
 * resolves the issue from auth alone. There is nothing to tamper with.
 */
#[Layout('layouts.you')]
class Show extends Component
{
    /**
     * Whether the signed-in user is a verified, active member.
     *
     * Kept public (and kept for its original meaning) because callers/tests read
     * it. It no longer decides whether a card is shown — a lapsed member holding
     * a valid card still sees that card.
     */
    public bool $isVerified = false;

    /**
     * Which branch the view is on: ready|preparing|unavailable|preview|none.
     *
     * Recomputed from the DB on EVERY render, so a tampered snapshot value is
     * overwritten before it is ever read — it is an output, not an input.
     */
    public string $state = 'none';

    public function render(QrCodeGenerator $qrCodeGenerator): View
    {
        /** @var User|null $user */
        $user = Auth::guard('web')->user();

        /** @var Member|null $member */
        $member = $user?->member;

        $this->isVerified = MemberIdCardAccess::isVerified($user);

        // The member's own current issue (not superseded, not revoked, visible to
        // them). Resolved from auth — never from a request parameter.
        $issue = MemberIdCardAccess::currentIssue($user);

        $card = null;
        $preview = null;

        if ($issue !== null) {
            [$this->state, $card] = $this->resolveIssue($issue);
        } else {
            $this->state = 'none';
        }

        // Preview ONLY when there is no issue at all. A real card (in any state)
        // owns the page; the preview must never appear beside it.
        if ($this->state === 'none' && $this->isVerified && $member !== null) {
            $member->loadMissing(['membershipType', 'currentMembershipTerm', 'profilePhotoFile', 'province', 'district', 'localLevel']);
            $preview = $this->buildCard($user, $member, $qrCodeGenerator);
            $this->state = 'preview';
        }

        return view('livewire.user.id-card.show', [
            'state' => $this->state,
            'card' => $card,
            'preview' => $preview,
        ])->title(__('id_card.title'));
    }

    /**
     * Map a current issue onto [state, card-payload]. Only the `ready` branch
     * produces a payload; every other branch renders copy alone.
     *
     * A `ready` issue whose FRONT bytes are missing on disk degrades to
     * `unavailable` — never a broken <img>. A missing BACK is not fatal: plenty of
     * templates are front-only, so the back is simply omitted.
     *
     * @return array{0: string, 1: array<string, mixed>|null}
     */
    private function resolveIssue(IdCardIssue $issue): array
    {
        $renderState = MemberIdCardAccess::renderState($issue);

        if ($renderState === MemberIdCardAccess::STATE_PREPARING) {
            return ['preparing', null];
        }

        if ($renderState !== MemberIdCardAccess::STATE_READY) {
            // Failed. The member gets neutral copy; the reason stays server-side.
            return ['unavailable', null];
        }

        $frontUrl = MemberIdCardAccess::faceUrl($issue, 'front');

        if ($frontUrl === null) {
            // Pipeline says ready, disk says otherwise.
            return ['unavailable', null];
        }

        return ['ready', [
            'serial' => $issue->serial,
            'front_url' => $frontUrl,
            'front_download_url' => MemberIdCardAccess::faceUrl($issue, 'front', download: true),
            'back_url' => MemberIdCardAccess::faceUrl($issue, 'back'),
            'back_download_url' => MemberIdCardAccess::faceUrl($issue, 'back', download: true),
            'validity_label' => $this->issueValidityLabel($issue),
            'verification_url' => $issue->serial ? $issue->verificationUrl() : null,
        ]];
    }

    /**
     * Validity copy for a REAL issue, read off the issue's own dates (which is
     * what the printed card and the verify page agree on) — not off the member's
     * current term, which can have moved on since the card was issued.
     */
    private function issueValidityLabel(IdCardIssue $issue): string
    {
        if ($issue->valid_until === null) {
            return __('id_card.validity.lifetime');
        }

        return __('id_card.validity.valid_until', [
            'date' => Carbon::parse($issue->valid_until)->format('M j, Y'),
        ]);
    }

    /**
     * The hand-built PREVIEW payload (photo, member_code, name, type, QR/verify
     * link, validity), scoped entirely to the authenticated member.
     *
     * This is NOT the official card — it is what a verified member sees while the
     * office has not issued them one yet, and the view badges it as such. The
     * verify URL is derived from the member's own code, so scanning it resolves
     * THIS member only.
     *
     * @return array<string, mixed>
     */
    private function buildCard(User $user, Member $member, QrCodeGenerator $qrCodeGenerator): array
    {
        $locale = app()->getLocale();

        $code = $member->member_code ?: '—';
        $identifier = $member->member_code ?: (string) $member->id;
        $verificationUrl = route('member.verify', ['identifier' => $identifier]);

        $typeLabel = $member->membershipType
            ? ($member->membershipType->{'name_'.$locale} ?? $member->membershipType->name_en)
            : null;

        $term = $member->currentMembershipTerm;
        $isLifetime = (bool) ($member->is_lifetime || $term?->is_lifetime);
        $validUntil = $term?->term_end ? Carbon::parse($term->term_end) : null;
        $validityLabel = $isLifetime
            ? __('id_card.validity.lifetime')
            : ($validUntil
                ? __('id_card.validity.valid_until', ['date' => $validUntil->format('M j, Y')])
                : __('id_card.validity.active'));

        return [
            'name' => $user->name ?: '—',
            'code' => $code,
            'has_code' => $code !== '—',
            'type_label' => $typeLabel,
            'address' => $this->composeAddress($member) ?: null,
            'phone' => $user->phone ?: null,
            'email' => $user->email ?: null,
            'validity_label' => $validityLabel,
            'photo_url' => $member->profilePhotoUrl() ?? $user->profilePhotoUrl(),
            'qr_data_uri' => $qrCodeGenerator->generate($verificationUrl, 220),
            'verification_url' => $verificationUrl,
        ];
    }

    /**
     * "Local level, District, Province" from the member's structured location —
     * the same composition IdCards\IssueService uses for the {{address}} token,
     * so the preview and the issued card agree. Replaces the free-text
     * `users.user_address`, which was dropped with the legacy store fields.
     */
    private function composeAddress(Member $member): string
    {
        return implode(', ', array_filter([
            $member->localLevel?->name_en,
            $member->district?->name_en,
            $member->province?->name_en,
        ]));
    }
}
