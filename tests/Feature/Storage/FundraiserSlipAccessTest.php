<?php

namespace Tests\Feature\Storage;

use App\Http\Controllers\Web\PrivateFileDownloadController;
use App\Models\AdminUser;
use App\Models\DocumentType;
use App\Models\File;
use App\Models\FrCampaign;
use App\Models\FrDonation;
use App\Models\FrPayment;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Fundraiser donation slips had NO branch in
 * PrivateFileDownloadController::authorizedForPath(), so every
 * `fundraiser/slips/…` path fell through to the method's final `return false`
 * and 403'd for everyone — including the reviewing admin, whose "View Slip"
 * button has shipped in the admin review table since day one. These tests pin
 * both the new branch and the legacy `uploads/…` resolution.
 *
 * Two layers of coverage:
 *   - the authorization matrix, driven against the private authorizedForPath()
 *     by reflection (matching the sibling AccountingReceiptAccessTest) so each
 *     allow/deny case is pinned in isolation; and
 *   - three end-to-end HTTP cases that go through the REAL signed route the
 *     admin "View Slip" button builds, proving the whole pipeline — signed URL,
 *     `signed.or.sanctum`, controller — actually serves the file now.
 */
class FundraiserSlipAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The `files.private` route lives in tenant-web.php and the test host
        // (localhost) is in tenancy.central_domains, so the HTTP cases below
        // 404 on the tenancy guard unless it is skipped — the house pattern.
        // `signed.or.sanctum` is deliberately LEFT IN PLACE: it is part of what
        // these end-to-end tests are proving.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    private function authorize(string $path, array $query = []): bool
    {
        $controller = new PrivateFileDownloadController;
        $method = (new \ReflectionClass($controller))->getMethod('authorizedForPath');
        $method->setAccessible(true);

        $request = Request::create('/files/private/'.$path, 'GET', $query);

        return (bool) $method->invoke($controller, $request, $path);
    }

    private function adminWith(?string $permission): AdminUser
    {
        $admin = AdminUser::factory()->create();

        if ($permission !== null) {
            $perm = Permission::query()->updateOrCreate(
                ['name' => $permission],
                ['display_name' => $permission, 'group' => 'fundraiser']
            );
            $role = Role::query()->firstOrCreate(['name' => 'fr-tester'], ['display_name' => 'FR Tester']);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
            $admin->roles()->attach($role->id);
        }

        return $admin;
    }

    /**
     * MIRROR PRODUCTION. FundraiserDonationService::createDonation() stores
     * `'donor_email' => $data['donor_email'] ?? $user?->email`, so an
     * AUTHENTICATED donation carries the donating user's own email — it is
     * never null. An earlier version of this fixture had it backwards (null for
     * authenticated donations, an address only for guests), which made the
     * guest-endpoint attack chain literally unconstructible in tests and is why
     * the suite was green over a P0. Fixtures that invert production do not
     * merely miss bugs, they actively hide them.
     */
    private function donation(?int $userId): FrDonation
    {
        $campaign = FrCampaign::query()->create([
            'title_en' => 'Flood Relief',
            'slug' => 'flood-'.uniqid(),
            'status' => FrCampaign::STATUS_ACTIVE,
            'min_donation_npr' => 1,
            'published_at' => now(),
        ]);

        $donorEmail = $userId === null
            ? 'guest@example.com'
            : User::query()->findOrFail($userId)->email;

        return FrDonation::query()->create([
            'fr_campaign_id' => $campaign->id,
            'user_id' => $userId,
            'donor_email' => $donorEmail,
            'amount_npr' => 100,
            'status' => FrDonation::STATUS_PENDING_REVIEW,
            'reference_no' => FrDonation::generateReferenceNo(),
        ]);
    }

    // ------------------------------------------- one-call path prefix branch

    public function test_donation_owner_can_read_their_own_slip(): void
    {
        $user = User::factory()->create();
        $donation = $this->donation($user->id);
        Auth::guard('web')->setUser($user);

        $this->assertTrue($this->authorize('fundraiser/slips/'.$donation->id.'/slip.pdf'));
    }

    public function test_a_different_member_cannot_read_someone_elses_slip(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $donation = $this->donation($owner->id);
        Auth::guard('web')->setUser($stranger);

        $this->assertFalse($this->authorize('fundraiser/slips/'.$donation->id.'/slip.pdf'));
    }

    public function test_admin_with_fundraiser_payments_review_can_read_the_slip(): void
    {
        $donation = $this->donation(User::factory()->create()->id);
        Auth::guard('admin')->setUser($this->adminWith('fundraiser.payments.review'));

        $this->assertTrue($this->authorize('fundraiser/slips/'.$donation->id.'/slip.pdf'));
    }

    public function test_admin_without_the_fundraiser_permission_is_denied(): void
    {
        $donation = $this->donation(User::factory()->create()->id);
        Auth::guard('admin')->setUser($this->adminWith(null));

        $this->assertFalse($this->authorize('fundraiser/slips/'.$donation->id.'/slip.pdf'));
    }

    /**
     * The membership module's permissions must NOT open a fundraiser slip —
     * copying the neighbouring payments/slips/ branch's identifiers verbatim
     * would have granted membership clerks access while still 403ing the actual
     * fundraiser reviewers.
     */
    public function test_membership_permissions_do_not_open_a_fundraiser_slip(): void
    {
        $donation = $this->donation(User::factory()->create()->id);
        Auth::guard('admin')->setUser($this->adminWith('membership.requests.review'));

        $this->assertFalse($this->authorize('fundraiser/slips/'.$donation->id.'/slip.pdf'));
    }

    public function test_anonymous_signed_request_bound_to_the_owner_is_allowed(): void
    {
        $user = User::factory()->create();
        $donation = $this->donation($user->id);

        $this->assertTrue($this->authorize('fundraiser/slips/'.$donation->id.'/slip.pdf', ['uid' => $user->id]));
    }

    public function test_anonymous_signed_request_with_a_foreign_uid_is_denied(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $donation = $this->donation($owner->id);

        $this->assertFalse($this->authorize('fundraiser/slips/'.$donation->id.'/slip.pdf', ['uid' => $stranger->id]));
    }

    // ------------------------------------------------------ fail-closed cases

    public function test_unknown_donation_id_fails_closed(): void
    {
        $user = User::factory()->create();
        Auth::guard('web')->setUser($user);

        $this->assertFalse($this->authorize('fundraiser/slips/999999/slip.pdf'));
    }

    public function test_unparseable_donation_id_fails_closed(): void
    {
        $user = User::factory()->create();
        Auth::guard('web')->setUser($user);

        $this->assertFalse($this->authorize('fundraiser/slips/not-a-number/slip.pdf'));
        $this->assertFalse($this->authorize('fundraiser/slips/'));
    }

    /**
     * fr_donations.user_id is NULLABLE. A loose comparison would make
     * `null == null` true and hand a guest donation's slip to any anonymous
     * caller — the same null trap as the write-side short-circuit bug.
     */
    public function test_guest_donation_slip_is_not_readable_by_a_member_or_anonymous_caller(): void
    {
        $donation = $this->donation(null);

        $this->assertFalse($this->authorize('fundraiser/slips/'.$donation->id.'/slip.pdf'));

        $stranger = User::factory()->create();
        Auth::guard('web')->setUser($stranger);
        $this->assertFalse($this->authorize('fundraiser/slips/'.$donation->id.'/slip.pdf'));
    }

    public function test_guest_donation_slip_is_still_readable_by_the_reviewing_admin(): void
    {
        $donation = $this->donation(null);
        Auth::guard('admin')->setUser($this->adminWith('fundraiser.payments.review'));

        $this->assertTrue($this->authorize('fundraiser/slips/'.$donation->id.'/slip.pdf'));
    }

    // ------------------------------------------- legacy three-call uploads/

    /**
     * @param  int|null  $ownerUserId  defaults to the donor; pass an explicit id
     *                                 to model a MALICIOUSLY-referenced file
     *                                 (an FrPayment pointing at someone else's
     *                                 upload), which is the dangerous case the
     *                                 earlier version of this helper could not
     *                                 construct because it always used the
     *                                 donor's own id.
     */
    private function legacyUploadSlip(FrDonation $donation, string $collection, ?int $ownerUserId = -1): string
    {
        $path = 'uploads/'.$collection.'/'.uniqid().'.pdf';

        $file = File::query()->create([
            'disk' => 'private',
            'path' => $path,
            'original_name' => 'slip.pdf',
            'mime_type' => 'application/pdf',
            'size' => 1024,
            'scope' => 'private',
            'collection' => $collection,
            'owner_user_id' => $ownerUserId === -1 ? $donation->user_id : $ownerUserId,
        ]);

        FrPayment::query()->create([
            'fr_donation_id' => $donation->id,
            'method' => FrPayment::METHOD_MANUAL_SLIP,
            'source' => FrPayment::SOURCE_MANUAL_SLIP,
            'amount_npr' => $donation->amount_npr,
            'status' => FrPayment::STATUS_PENDING_REVIEW,
            'slip_path' => $path,
            'slip_file_id' => $file->id,
            'submitted_by' => $donation->user_id,
            'submitted_at' => now(),
        ]);

        return $path;
    }

    public function test_legacy_uploads_slip_is_readable_by_its_donation_owner(): void
    {
        $user = User::factory()->create();
        $donation = $this->donation($user->id);
        $path = $this->legacyUploadSlip($donation, 'fundraiser_slip');

        Auth::guard('web')->setUser($user);
        $this->assertTrue($this->authorize($path));
    }

    /**
     * REVERSED, deliberately. This test used to assert that a file in the
     * `payment_slip` collection, bound to a donation the caller owns, "still
     * resolves by the FUNDRAISER rule" — and that grant WAS the bug. The
     * fundraiser branch now refuses to authorize anything outside
     * `fundraiser_slip`, so the row is judged by the membership `payment_slip`
     * rule it always belonged to: no MembershipRequest claims this file, so the
     * donor is denied.
     *
     * The GRANT-ONLY property is what makes the reversal safe — the fundraiser
     * branch declining does not deny anything, it falls through. The sibling
     * test test_legitimate_membership_payment_slip_still_resolves_true() pins
     * the positive direction of that fall-through.
     */
    public function test_payment_slip_collection_is_no_longer_granted_by_the_fundraiser_rule(): void
    {
        $user = User::factory()->create();
        $donation = $this->donation($user->id);
        $path = $this->legacyUploadSlip($donation, 'payment_slip');

        Auth::guard('web')->setUser($user);
        $this->assertFalse(
            $this->authorize($path),
            'Owning the donation must not authorize a file outside the slip collection.'
        );

        Auth::guard('web')->setUser(User::factory()->create());
        $this->assertFalse($this->authorize($path));
    }

    public function test_legacy_uploads_slip_is_readable_by_the_reviewing_admin(): void
    {
        $donation = $this->donation(User::factory()->create()->id);
        $path = $this->legacyUploadSlip($donation, 'fundraiser_slip');

        Auth::guard('admin')->setUser($this->adminWith('fundraiser.payments.review'));
        $this->assertTrue($this->authorize($path));
    }

    /**
     * The mobile app fetches slips with a signed URL and no bearer, so the
     * signed-uid case must keep working on the `uploads/` path too — not just on
     * the fundraiser/slips/ prefix, where it is already pinned. Narrowing the
     * collection must not cost the legitimate owner this route.
     */
    public function test_legacy_uploads_slip_is_readable_by_an_anonymous_signed_request_bound_to_the_owner(): void
    {
        $owner = User::factory()->create();
        $donation = $this->donation($owner->id);
        $path = $this->legacyUploadSlip($donation, 'fundraiser_slip');

        $this->assertTrue($this->authorize($path, ['uid' => $owner->id]));
        $this->assertFalse($this->authorize($path, ['uid' => User::factory()->create()->id]));
    }

    // ------------- matched owner, FOREIGN collection (the round-3 bypass)

    /**
     * @return array<string,array{0:string}>
     */
    public static function foreignCollectionProvider(): array
    {
        return [
            'member document' => ['member_document'],
            'ADR report' => ['adr_report'],
            'accounting receipt' => ['accounting_receipt'],
            'membership payment slip' => ['payment_slip'],
        ];
    }

    /**
     * THE ROUND-3 BYPASS.
     *
     * The collection allowlist was applied to only ONE arm of the provenance
     * ternary — the null-owner arm. When the file owner and the donor were the
     * same non-null user, `$provenanceOk` was true for ANY collection, and the
     * fundraiser branch then granted to every admin holding
     * `fundraiser.payments.review`. A fundraiser clerk could therefore read a
     * member document, an ADR medical report, an accounting receipt or a
     * membership payment slip, bypassing membership.documents.review /
     * adr.reports.view / accounting.view entirely.
     *
     * Two live routes produce the required row, so this is not theoretical:
     *   1. `main` is deployed, and its submitSlipGuest() resolves slip_file_id
     *      with a bare File::findOrFail() behind an email guard that is skipped
     *      by omitting the field. An unauthenticated caller posts the VICTIM'S
     *      own file id against the VICTIM'S own donation reference — file owner
     *      and donor match, collection is foreign.
     *   2. The three-call submitSlip() scoped the file to scope+owner but not
     *      collection, so any member could bind their own member_document as a
     *      slip. (Now also refused on the write side.)
     *
     * No URL forging is needed: fr-payment-review-table.blade.php signs a URL
     * for every listed payment, and the table has no owner filter.
     */
    #[DataProvider('foreignCollectionProvider')]
    public function test_matched_owner_file_in_a_foreign_collection_is_refused_to_the_fundraiser_reviewer(string $collection): void
    {
        $victim = User::factory()->create();
        $donation = $this->donation($victim->id);

        // Owner === donor. The ONLY thing wrong with this row is the collection.
        $path = $this->legacyUploadSlip($donation, $collection);

        Auth::guard('admin')->setUser($this->adminWith('fundraiser.payments.review'));
        $this->assertFalse(
            $this->authorize($path),
            "A fundraiser reviewer must not read a '{$collection}' file just because a donation points at it."
        );
    }

    /**
     * The same row must not open for the donating member either. Owning the
     * donation is not a claim on a file that was never a slip — and for these
     * collections the member's real entitlement runs through the collection's
     * own rule (a MemberDocument row, a MembershipRequest, …), which no fixture
     * here creates.
     */
    #[DataProvider('foreignCollectionProvider')]
    public function test_matched_owner_file_in_a_foreign_collection_is_refused_to_the_donating_member(string $collection): void
    {
        $donor = User::factory()->create();
        $donation = $this->donation($donor->id);
        $path = $this->legacyUploadSlip($donation, $collection);

        Auth::guard('web')->setUser($donor);
        $this->assertFalse($this->authorize($path));
    }

    // ------------------------------------------- end-to-end over HTTP

    /**
     * The admin review table's "View Slip" button, driven end-to-end through the
     * REAL pipeline: the same URL::signedRoute() call the blade makes, the
     * `signed.or.sanctum` middleware, and PrivateFileDownloadController::show().
     *
     * This is the assertion that actually proves the shipped button works —
     * before this change it 403'd for every reviewer, because authorizedForPath()
     * had no fundraiser branch and fell through to `return false`.
     */
    public function test_admin_can_download_the_slip_over_http_via_the_signed_route(): void
    {
        Storage::fake('private');

        $donation = $this->donation(User::factory()->create()->id);
        $path = 'fundraiser/slips/'.$donation->id.'/fr_slip_abc.pdf';
        Storage::disk('private')->put($path, '%PDF-1.4 fake slip');

        $admin = $this->adminWith('fundraiser.payments.review');

        // Byte-for-byte the URL fr-payment-review-table.blade.php builds.
        $url = URL::signedRoute('files.private', ['path' => $path, 'preview' => 1]);

        $this->actingAs($admin, 'admin')
            ->get($url)
            ->assertOk();
    }

    public function test_stranger_is_denied_the_slip_over_http_even_with_a_valid_signature(): void
    {
        Storage::fake('private');

        $donation = $this->donation(User::factory()->create()->id);
        $path = 'fundraiser/slips/'.$donation->id.'/fr_slip_abc.pdf';
        Storage::disk('private')->put($path, '%PDF-1.4 fake slip');

        // A VALID signature is not sufficient — it must be bound to the owner.
        $url = URL::signedRoute('files.private', ['path' => $path]);

        $this->actingAs(User::factory()->create(), 'web')
            ->get($url)
            ->assertForbidden();
    }

    public function test_owner_can_download_their_own_slip_over_http(): void
    {
        Storage::fake('private');

        $owner = User::factory()->create();
        $donation = $this->donation($owner->id);
        $path = 'fundraiser/slips/'.$donation->id.'/fr_slip_abc.pdf';
        Storage::disk('private')->put($path, '%PDF-1.4 fake slip');

        $url = URL::signedRoute('files.private', ['path' => $path]);

        $this->actingAs($owner, 'web')->get($url)->assertOk();
    }

    /**
     * Regression guard: the fundraiser lookup was inserted at the TOP of the
     * uploads/ branch, so it must not shadow the membership payment_slip rule
     * for files that are NOT fundraiser slips.
     */
    public function test_non_fundraiser_upload_is_unaffected_by_the_new_lookup(): void
    {
        $user = User::factory()->create();
        $path = 'uploads/payment_slip/'.uniqid().'.pdf';
        File::query()->create([
            'disk' => 'private',
            'path' => $path,
            'original_name' => 'slip.pdf',
            'mime_type' => 'application/pdf',
            'size' => 1024,
            'scope' => 'private',
            'collection' => 'payment_slip',
            'owner_user_id' => $user->id,
        ]);

        Auth::guard('web')->setUser($user);
        // No membership request claims it => denied, exactly as before.
        $this->assertFalse($this->authorize($path));
    }

    /**
     * The POSITIVE half of the previous test, and the direction that actually
     * matters. Asserting only the deny case cannot detect shadowing — a branch
     * that wrongly returns false looks identical to a correct denial. This pins
     * that a legitimate membership payment_slip still resolves TRUE for the
     * people entitled to it while the fundraiser lookup sits above it.
     */
    public function test_legitimate_membership_payment_slip_still_resolves_true(): void
    {
        $user = User::factory()->create();
        $path = 'uploads/payment_slip/'.uniqid().'.pdf';
        $file = File::query()->create([
            'disk' => 'private',
            'path' => $path,
            'original_name' => 'slip.pdf',
            'mime_type' => 'application/pdf',
            'size' => 1024,
            'scope' => 'private',
            'collection' => 'payment_slip',
            'owner_user_id' => $user->id,
        ]);

        MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'payment_slip_file_id' => $file->id,
        ]);

        Auth::guard('web')->setUser($user);
        $this->assertTrue($this->authorize($path), 'The applicant must still reach their own membership slip.');

        Auth::guard('web')->forgetUser();
        Auth::guard('admin')->setUser($this->adminWith('membership.requests.review'));
        $this->assertTrue($this->authorize($path), 'The membership reviewer must still reach it.');
    }

    // ------------------------- legacy rows predating files.owner_user_id (b)

    /**
     * `files.owner_user_id` arrived in migration 2026_06_28_120000; fr_payments
     * date from 2026_04_03. So real three-call slips exist with a NULL file
     * owner against a genuine donor, and nothing backfills them.
     *
     * The REVIEWER must still be able to open those — they are money-in records
     * awaiting approval, and the reviewer is the only consumer of these files.
     * Failing closed here would permanently hide roughly twelve weeks of
     * production slips, recreating the exact bug this change set fixes.
     */
    public function test_legacy_null_owner_slip_is_still_readable_by_the_reviewing_admin(): void
    {
        $donor = User::factory()->create();
        $donation = $this->donation($donor->id);
        $path = $this->legacyUploadSlip($donation, 'fundraiser_slip', ownerUserId: null);

        Auth::guard('admin')->setUser($this->adminWith('fundraiser.payments.review'));
        $this->assertTrue($this->authorize($path), 'Pre-migration slips must remain reviewable.');
    }

    /**
     * Self-service stays STRICT on the same row: absent provenance is not proof
     * of ownership, and no member-facing surface renders a fundraiser slip
     * today, so nothing legitimate depends on the loose path.
     */
    public function test_legacy_null_owner_slip_is_not_readable_by_self_service(): void
    {
        $donor = User::factory()->create();
        $donation = $this->donation($donor->id);
        $path = $this->legacyUploadSlip($donation, 'fundraiser_slip', ownerUserId: null);

        Auth::guard('web')->setUser($donor);
        $this->assertFalse($this->authorize($path));
    }

    /**
     * THE CELL THE MATRIX MISSED, and the one that grants.
     *
     * The two malicious-reference tests both use a NON-NULL victim owner, and
     * the three legacy tests all use collection `fundraiser_slip`. The two
     * dimensions were never combined — so a NULL-owner file in a FOREIGN
     * collection, which is precisely what the reviewer's null-owner tolerance
     * waves through, had no coverage at all.
     *
     * This is reachable against real data: `main` is deployed, and there the
     * public guest slip endpoint resolves slip_file_id with a bare findOrFail,
     * so an attacker can plant this reference TODAY, before our guard ships.
     * Null owners are abundant on pre-2026_06_28 rows. Without the collection
     * allowlist a fundraiser clerk would be served a member document,
     * bypassing `membership.documents.review` entirely.
     */
    public function test_null_owner_file_in_a_foreign_collection_is_refused_to_the_fundraiser_reviewer(): void
    {
        $victim = User::factory()->create();
        $donation = $this->donation($victim->id);

        // A pre-migration member document: NULL owner, foreign collection.
        $path = $this->legacyUploadSlip($donation, 'member_document', ownerUserId: null);

        Auth::guard('admin')->setUser($this->adminWith('fundraiser.payments.review'));
        $this->assertFalse(
            $this->authorize($path),
            'A null-owner file outside the slip collection must never be served to a fundraiser reviewer.'
        );
    }

    /**
     * Same cell, but on a GUEST donation — where donor and file owner are BOTH
     * null. A strict `fileOwner === donationOwner` test would read null === null
     * as a match and let this through, so the allowlist has to gate on the file
     * owner being null, not on a mismatch.
     */
    public function test_null_owner_foreign_collection_on_a_guest_donation_is_also_refused(): void
    {
        $donation = $this->donation(null);
        $path = $this->legacyUploadSlip($donation, 'member_document', ownerUserId: null);

        Auth::guard('admin')->setUser($this->adminWith('fundraiser.payments.review'));
        $this->assertFalse(
            $this->authorize($path),
            'null === null must not be read as proof of provenance.'
        );
    }

    /**
     * The tolerance must NOT extend to a non-reviewer admin, nor become a
     * general "null owner means public" rule.
     */
    public function test_legacy_null_owner_slip_is_not_readable_by_a_non_reviewer_admin(): void
    {
        $donor = User::factory()->create();
        $donation = $this->donation($donor->id);
        $path = $this->legacyUploadSlip($donation, 'fundraiser_slip', ownerUserId: null);

        Auth::guard('admin')->setUser($this->adminWith('membership.requests.review'));
        $this->assertFalse($this->authorize($path));
    }

    // --------------------------- DoS / access-revocation regression (fix 1)

    /**
     * THE DoS. `FrPayment.slip_file_id` is attacker-influenced, so a hostile
     * caller can make a fundraiser payment point at a VICTIM'S member_document.
     * While the fundraiser lookup could return a negative verdict, that
     * reference shadowed the member_document branch entirely and permanently
     * locked out both the document's owner and the admin holding
     * `membership.documents.review` — access revocation from one call.
     *
     * Grant-only means the reference is simply ignored when it does not
     * authorize, and the document's own rule decides as it always did.
     */
    public function test_maliciously_referenced_member_document_stays_readable_by_its_owner_and_admin(): void
    {
        $victim = User::factory()->create();
        $attacker = User::factory()->create();

        // The victim's genuine member document.
        $path = 'uploads/member_document/'.uniqid().'.pdf';
        $file = File::query()->create([
            'disk' => 'private',
            'path' => $path,
            'original_name' => 'citizenship.pdf',
            'mime_type' => 'application/pdf',
            'size' => 2048,
            'scope' => 'private',
            'collection' => 'member_document',
            'owner_user_id' => $victim->id,
        ]);

        $member = Member::factory()->create(['user_id' => $victim->id]);
        $membership = Membership::factory()->create(['member_id' => $member->id]);
        MemberDocument::query()->create([
            'membership_id' => $membership->id,
            'document_type_id' => DocumentType::factory()->create()->id,
            'file_id' => $file->id,
            'status' => 'pending',
        ]);

        // The attacker points their own donation's payment at the victim's file.
        $attackerDonation = $this->donation($attacker->id);
        FrPayment::query()->create([
            'fr_donation_id' => $attackerDonation->id,
            'method' => FrPayment::METHOD_MANUAL_SLIP,
            'source' => FrPayment::SOURCE_MANUAL_SLIP,
            'amount_npr' => 100,
            'status' => FrPayment::STATUS_PENDING_REVIEW,
            'slip_path' => $path,
            'slip_file_id' => $file->id,
            'submitted_by' => $attacker->id,
            'submitted_at' => now(),
        ]);

        // The victim keeps access.
        Auth::guard('web')->setUser($victim);
        $this->assertTrue($this->authorize($path), 'The owner must not lose access to their own document.');

        // The reviewing admin keeps access.
        Auth::guard('web')->forgetUser();
        Auth::guard('admin')->setUser($this->adminWith('membership.documents.review'));
        $this->assertTrue($this->authorize($path), 'The reviewing admin must not lose access.');
    }

    /**
     * And the flip side of grant-only: the malicious reference must not GRANT
     * the attacker anything either, even though the payment's donation is
     * genuinely theirs.
     */
    public function test_malicious_reference_does_not_grant_the_attacker_the_victims_document(): void
    {
        $victim = User::factory()->create();
        $attacker = User::factory()->create();

        $path = 'uploads/member_document/'.uniqid().'.pdf';
        $file = File::query()->create([
            'disk' => 'private',
            'path' => $path,
            'original_name' => 'citizenship.pdf',
            'mime_type' => 'application/pdf',
            'size' => 2048,
            'scope' => 'private',
            'collection' => 'member_document',
            'owner_user_id' => $victim->id,
        ]);

        $attackerDonation = $this->donation($attacker->id);
        FrPayment::query()->create([
            'fr_donation_id' => $attackerDonation->id,
            'method' => FrPayment::METHOD_MANUAL_SLIP,
            'source' => FrPayment::SOURCE_MANUAL_SLIP,
            'amount_npr' => 100,
            'status' => FrPayment::STATUS_PENDING_REVIEW,
            'slip_path' => $path,
            'slip_file_id' => $file->id,
            'submitted_by' => $attacker->id,
            'submitted_at' => now(),
        ]);

        Auth::guard('web')->setUser($attacker);
        $this->assertFalse(
            $this->authorize($path),
            'Owning the DONATION must never confer read access to a file the attacker chose.'
        );
    }
}
