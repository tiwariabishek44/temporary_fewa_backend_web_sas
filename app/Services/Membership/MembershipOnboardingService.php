<?php

namespace App\Services\Membership;

use App\Events\MembershipActivated;
use App\Models\AdminUser;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Services\Payments\InvoiceService;
use App\Support\Membership\MembershipTermResolver;
use App\Support\Membership\ProfilePhotoCopier;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Carbon;

class MembershipOnboardingService
{
    public function __construct(
        private readonly DatabaseManager $db,
        private readonly MemberCodeService $memberCodeService,
        private readonly InvoiceService $invoiceService,
        private readonly MemberDocumentMigrationService $documentMigration
    ) {}

    /**
     * Attempt to onboard the user tied to the membership request.
     *
     * @return Membership|null Returns the active membership term when onboarding succeeds.
     */
    public function handle(MembershipRequest $request, ?AdminUser $actor = null): ?Membership
    {
        if (! $this->shouldOnboard($request)) {
            return null;
        }

        $request->loadMissing([
            'user',
            'membershipType',
            'user.member.memberships',
        ]);

        $user = $request->user;
        $membershipType = $request->membershipType;

        if (! $user || ! $membershipType) {
            return null;
        }

        $paymentGraceExpiresAt = $request->grace_expires_at;
        $activationOutcome = null;

        $membership = $this->db->transaction(function () use ($request, $user, $membershipType, $actor, $paymentGraceExpiresAt, &$activationOutcome) {
            /** @var Member $member */
            $member = Member::query()->firstOrNew(['user_id' => $user->id]);

            // forceFill: is_active + created_by_admin_id are not mass-assignable
            // (identity/status columns), so fill() would silently drop them.
            $member->forceFill([
                'membership_type_id' => $membershipType->id,
                'is_active' => true,
                'account_source' => $member->account_source ?: Member::ACCOUNT_SOURCE_SELF_SERVICE,
                'created_by_admin_id' => $member->created_by_admin_id ?: $actor?->id,
                'province_id' => $request->province_id ?? $member->province_id,
                'district_id' => $request->district_id ?? $member->district_id,
                'local_level_id' => $request->local_level_id ?? $member->local_level_id,
            ]);

            $member->save();

            // WS2 — carry the applicant photo collected at registration onto the
            // member profile so it appears on their profile / ID card. The photo
            // is a `file` registration field flagged options.maps_to=profile_photo
            // (tenant-configured; the field code is not hardcoded). Skipped when
            // the member already has a photo (e.g. one they set themselves), so a
            // member-chosen photo is never clobbered by a re-run or a later edit.
            $this->copyApplicantPhotoToMember($request, $member);

            $this->invoiceService->linkInvoicesForRequest($request, $member);

            $user->forceFill([
                'is_member' => true,
                'onboarded_at' => $user->onboarded_at ?? Carbon::now(),
            ])->save();

            [$membership, $activationOutcome] = $this->resolveOrCreateTerm($member, $membershipType, $actor, $paymentGraceExpiresAt);

            // Carry over documents approved during the application phase so the
            // onboarded member doesn't see them as PENDING / get asked to re-upload.
            $this->documentMigration->migrate($request, $membership, $actor);

            return $membership;
        });

        // Dispatch outside the transaction so listeners see the committed row
        // and queued jobs (sync in tests, async in prod) don't fire on rollback.
        if ($activationOutcome === 'created' || $activationOutcome === 'reactivated') {
            MembershipActivated::dispatch($membership, $activationOutcome === 'reactivated');
        }

        return $membership;
    }

    /**
     * Resolve the membership term to activate, creating an initial term when
     * the member has neither a pending nor an active term yet.
     *
     * @return array{0: Membership, 1: 'created'|'reactivated'|'noop'}
     *                                                                 The outcome distinguishes a fresh activation, a pending→active
     *                                                                 transition, and an idempotent return of an already-active term.
     */
    private function resolveOrCreateTerm(
        Member $member,
        $membershipType,
        ?AdminUser $actor,
        mixed $paymentGraceExpiresAt
    ): array {
        $pendingTerm = $member->memberships()
            ->where('status', 'pending')
            ->orderBy('term_start')
            ->first();

        if ($pendingTerm) {
            return [$this->activateTerm($pendingTerm, $member, $actor), 'reactivated'];
        }

        $activeTerm = $member->memberships()
            ->where('status', 'active')
            ->latest('term_start')
            ->first();

        if ($activeTerm) {
            return [$activeTerm, 'noop'];
        }

        $termStart = Carbon::now()->startOfDay();
        $isLifetime = $membershipType->is_lifetime;

        $termEnd = MembershipTermResolver::resolveTermEnd($termStart, $isLifetime, (int) $membershipType->period_months);

        // Use payment grace deadline if member hasn't paid yet; otherwise use renewal grace
        $graceExpiresAt = $paymentGraceExpiresAt ?? MembershipTermResolver::computeGrace($termEnd);

        /** @var Membership $membership */
        $membership = $member->memberships()->create([
            'membership_type_id' => $membershipType->id,
            'term_start' => $termStart,
            'term_end' => $termEnd,
            'is_lifetime' => $isLifetime,
            'grace_expires_at' => $graceExpiresAt,
            'status' => 'active',
            'approved_by' => $actor?->id,
            'approved_at' => Carbon::now(),
            'term_generation_source' => 'initial',
        ]);

        $member->forceFill([
            'is_lifetime' => $isLifetime || (bool) $member->membershipType?->is_lifetime,
        ])->save();

        $this->memberCodeService->ensureCode($membership);

        return [$membership, 'created'];
    }

    /**
     * Copy the applicant photo collected at registration onto the member's
     * profile_photo_file_id so it surfaces on their profile / ID card.
     *
     * Delegates to the shared App\Support\Membership\ProfilePhotoCopier (also
     * used by the admin manual-add path — AdminOnboardService::onboard() —
     * behind a per-tenant setting). The public/self-service path always runs
     * this copy unconditionally; ownership is enforced against the request's
     * own user_id (the applicant), matching the WS1 file-IDOR fix.
     */
    private function copyApplicantPhotoToMember(MembershipRequest $request, Member $member): void
    {
        ProfilePhotoCopier::copy($request, $member, $request->user_id);
    }

    private function shouldOnboard(MembershipRequest $request): bool
    {
        if ($request->status !== 'approved') {
            return false;
        }

        // Always onboard if payment is confirmed or not required
        if (in_array($request->payment_status, ['paid', 'not_required'], true)) {
            return true;
        }

        // Allow onboarding with pending payment when grace period is active
        if ($request->payment_status === 'pending' && $request->grace_expires_at) {
            return true;
        }

        return false;
    }

    private function activateTerm(Membership $term, Member $member, ?AdminUser $actor): Membership
    {
        if ($term->status === 'active') {
            return $term;
        }

        $isLifetime = $member->membershipType?->is_lifetime ?? false;

        if ($isLifetime && $term->term_end !== null) {
            $term->term_end = null;
        }

        $term->forceFill([
            'status' => 'active',
            'approved_by' => $actor?->id,
            'approved_at' => Carbon::now(),
            'is_lifetime' => $isLifetime,
            'grace_expires_at' => MembershipTermResolver::computeGrace($term->term_end),
        ])->save();

        $member->forceFill([
            'is_lifetime' => $isLifetime || (bool) $member->membershipType?->is_lifetime,
        ])->save();

        $this->memberCodeService->ensureCode($term);

        return $term->fresh();
    }
}
