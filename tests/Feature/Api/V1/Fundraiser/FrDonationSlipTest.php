<?php

namespace Tests\Feature\Api\V1\Fundraiser;

use App\Models\AppSetting;
use App\Models\File;
use App\Models\FrCampaign;
use App\Models\FrDonation;
use App\Models\FrPayment;
use App\Models\PaymentMethod;
use App\Models\PaymentMethodAccount;
use App\Models\User;
use App\Services\Fundraiser\FundraiserSlipService;
use App\Support\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Covers the one-call multipart donate endpoint and the four authorization
 * defects fixed alongside it.
 *
 * Test-file hygiene: UploadedFile::fake()->create('x.pdf', …) writes an EMPTY
 * temp file. Laravel's `mimes:` rule is CONTENT-based — it guesses the extension
 * from the bytes via finfo — so an empty file sniffs as `application/x-empty`
 * and is rejected however it is named. The happy paths here therefore build
 * files with genuine bytes (`->image()` for JPEG/PNG, realPdf() for PDF), and
 * the fake is used only where rejection is the point.
 */
class FrDonationSlipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The test host (localhost) is in tenancy.central_domains, so skip the
        // tenancy guards — the house pattern (RecallNoticeIndexTest et al).
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        // fund_raiser is seeded OFF; without this every route below 403s on the
        // module gate, which reads exactly like an authz bug in our own code.
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.fund_raiser'],
            ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null]
        );
        Settings::flushCache();

        Storage::fake('private');
    }

    // ---------------------------------------------------------------- helpers

    private function campaign(array $overrides = []): FrCampaign
    {
        return FrCampaign::query()->create(array_merge([
            'title_en' => 'Flood Relief',
            'slug' => 'flood-relief-'.uniqid(),
            'status' => FrCampaign::STATUS_ACTIVE,
            'min_donation_npr' => 1,
            'allow_guest_donations' => true,
            'published_at' => now(),
        ], $overrides));
    }

    /** A real PDF: `mimes:` sniffs the bytes, so the content must be genuine. */
    private function realPdf(string $name = 'slip.pdf'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'frslip').'.pdf';
        file_put_contents(
            $path,
            "%PDF-1.4\n1 0 obj\n<</Type/Catalog>>\nendobj\ntrailer\n<</Root 1 0 R>>\n%%EOF\n"
        );

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }

    private function privateFileOwnedBy(?int $userId, string $collection = 'fundraiser_slip'): File
    {
        return File::query()->create([
            'disk' => 'private',
            'path' => 'uploads/'.$collection.'/'.uniqid().'.pdf',
            'original_name' => 'slip.pdf',
            'mime_type' => 'application/pdf',
            'size' => 1024,
            'scope' => 'private',
            'collection' => $collection,
            'owner_user_id' => $userId,
        ]);
    }

    /** @return array{0: PaymentMethod, 1: PaymentMethodAccount} */
    private function methodWithAccount(bool $active = true): array
    {
        $method = PaymentMethod::query()->create([
            'code' => 'bank-'.uniqid(),
            'driver' => 'manual_slip',
            'name_en' => 'Bank Transfer',
        ]);

        $account = PaymentMethodAccount::query()->create([
            'payment_method_id' => $method->id,
            'label' => 'Main account',
            'account_number' => '00112233',
            'is_active' => $active,
        ]);

        return [$method, $account];
    }

    // ------------------------------------------------- 1. one-call multipart

    public function test_one_call_donate_creates_donation_and_payment_atomically(): void
    {
        $user = User::factory()->create();
        $campaign = $this->campaign();

        $response = $this->actingAs($user, 'sanctum')
            ->post('/api/v1/fundraiser/campaigns/'.$campaign->id.'/donate', [
                'amount_npr' => '500.50',
                'message' => 'For the flood victims',
                'slip_file' => $this->realPdf(),
            ], ['Accept' => 'application/json']);

        $response->assertStatus(201);

        // BOTH halves come back in the one response.
        $this->assertNotNull($response->json('data.donation.id'));
        $this->assertNotNull($response->json('data.payment.id'));
        $this->assertNull($response->json('error'));
        $this->assertSame('pending_review', $response->json('data.payment.status'));

        $donation = FrDonation::query()->findOrFail($response->json('data.donation.id'));
        $this->assertSame($user->id, $donation->user_id);
        // The donation is NOT left stranded in pending_payment — submitSlip
        // advanced it, which is the entire point of the one-call flow.
        $this->assertSame(FrDonation::STATUS_PENDING_REVIEW, $donation->status);
        $this->assertSame('500.50', (string) $donation->amount_npr);

        $payment = $donation->payments()->firstOrFail();
        $this->assertStringStartsWith('fundraiser/slips/'.$donation->id.'/', $payment->slip_path);
        Storage::disk('private')->assertExists($payment->slip_path);
        $this->assertSame($user->id, $payment->submitted_by);
    }

    /**
     * THE ORPHAN BUG. The donation is created successfully and the slip step
     * THEN blows up — the exact sequence that used to strand a donor with a
     * `pending_payment` donation they could never attach a slip to. Only a
     * transaction around both steps makes this assertion hold.
     *
     * The slip service is mocked to throw because it cannot be made to fail
     * naturally after a successful createDonation: a freshly created donation
     * passes both of its guards by construction.
     */
    public function test_one_call_donate_rolls_back_the_donation_when_the_slip_step_throws(): void
    {
        $user = User::factory()->create();
        $campaign = $this->campaign();

        $this->mock(FundraiserSlipService::class, function ($mock): void {
            $mock->shouldReceive('submitSlip')->andThrow(new \RuntimeException('disk write failed'));
        });

        $this->actingAs($user, 'sanctum')
            ->post('/api/v1/fundraiser/campaigns/'.$campaign->id.'/donate', [
                'amount_npr' => '500',
                'slip_file' => $this->realPdf(),
            ], ['Accept' => 'application/json']);

        $this->assertSame(
            0,
            FrDonation::query()->count(),
            'A failed slip step must roll the donation back — no orphaned pending_payment row.'
        );
        $this->assertSame(0, FrPayment::query()->count());
    }

    public function test_one_call_donate_persists_nothing_when_the_amount_is_rejected(): void
    {
        $user = User::factory()->create();
        $campaign = $this->campaign(['max_donation_npr' => 100]);

        $response = $this->actingAs($user, 'sanctum')
            ->post('/api/v1/fundraiser/campaigns/'.$campaign->id.'/donate', [
                'amount_npr' => '5000',
                'slip_file' => $this->realPdf(),
            ], ['Accept' => 'application/json']);

        $response->assertStatus(422);
        $this->assertSame(0, FrDonation::query()->count());
    }

    public function test_json_only_donate_still_works_without_slip_file(): void
    {
        $user = User::factory()->create();
        $campaign = $this->campaign();

        // The BACKWARD-COMPATIBILITY guarantee: the shipped mobile app posts
        // JSON with no slip and expects data.donation only.
        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/fundraiser/campaigns/'.$campaign->id.'/donate', [
                'amount_npr' => 750,
                'is_anonymous' => true,
            ]);

        $response->assertStatus(201)
            ->assertJsonStructure(['data' => ['donation' => ['id', 'reference_no', 'amount_npr', 'status']], 'meta', 'error']);

        $this->assertNull($response->json('data.payment'), 'A donation-only request must not invent a payment.');
        $this->assertSame('pending_payment', $response->json('data.donation.status'));
        $this->assertSame(0, FrPayment::query()->count());
    }

    public function test_three_call_slip_flow_still_works_for_the_owner(): void
    {
        $user = User::factory()->create();
        $campaign = $this->campaign();
        $donation = FrDonation::query()->create([
            'fr_campaign_id' => $campaign->id,
            'user_id' => $user->id,
            'amount_npr' => 200,
            'status' => FrDonation::STATUS_PENDING_PAYMENT,
            'reference_no' => FrDonation::generateReferenceNo(),
        ]);
        $file = $this->privateFileOwnedBy($user->id);

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/fundraiser/donations/'.$donation->id.'/slip', [
                'slip_file_id' => $file->id,
            ]);

        $response->assertStatus(201);
        $this->assertNotNull($response->json('data.payment.id'));
    }

    // --------------------------------------------- 2a. null short-circuit IDOR

    public function test_user_cannot_attach_slip_to_another_users_donation(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $donation = FrDonation::query()->create([
            'fr_campaign_id' => $this->campaign()->id,
            'user_id' => $owner->id,
            'amount_npr' => 100,
            'status' => FrDonation::STATUS_PENDING_PAYMENT,
            'reference_no' => FrDonation::generateReferenceNo(),
        ]);
        $file = $this->privateFileOwnedBy($attacker->id);

        $this->actingAs($attacker, 'sanctum')
            ->postJson('/api/v1/fundraiser/donations/'.$donation->id.'/slip', [
                'slip_file_id' => $file->id,
            ])
            ->assertStatus(403);
    }

    /**
     * THE 2a BUG. The old guard was
     *     if ($frDonation->user_id && $frDonation->user_id !== $user->id)
     * whose leading truthiness test short-circuits when user_id is NULL, so the
     * ownership check never ran for a GUEST donation and any authenticated user
     * could attach a slip to it. This is the case that proves the fix.
     */
    public function test_user_cannot_attach_slip_to_a_guest_donation_with_null_user_id(): void
    {
        $attacker = User::factory()->create();
        $donation = FrDonation::query()->create([
            'fr_campaign_id' => $this->campaign()->id,
            'user_id' => null,
            'donor_name' => 'Some Guest',
            'donor_email' => 'guest@example.com',
            'amount_npr' => 100,
            'status' => FrDonation::STATUS_PENDING_PAYMENT,
            'reference_no' => FrDonation::generateReferenceNo(),
        ]);
        $file = $this->privateFileOwnedBy($attacker->id);

        $this->actingAs($attacker, 'sanctum')
            ->postJson('/api/v1/fundraiser/donations/'.$donation->id.'/slip', [
                'slip_file_id' => $file->id,
            ])
            ->assertStatus(403);

        $this->assertSame(0, $donation->payments()->count());
    }

    // ------------------------------------------------- 2b. file ownership

    public function test_slip_file_owned_by_another_user_is_rejected(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $donation = FrDonation::query()->create([
            'fr_campaign_id' => $this->campaign()->id,
            'user_id' => $owner->id,
            'amount_npr' => 100,
            'status' => FrDonation::STATUS_PENDING_PAYMENT,
            'reference_no' => FrDonation::generateReferenceNo(),
        ]);

        // The caller owns the DONATION but names a file belonging to someone else.
        $victimsFile = $this->privateFileOwnedBy($stranger->id);

        $response = $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v1/fundraiser/donations/'.$donation->id.'/slip', [
                'slip_file_id' => $victimsFile->id,
            ]);

        $response->assertStatus(422);
        $this->assertSame('VALIDATION_ERROR', $response->json('error.code'));
        $this->assertSame(0, $donation->payments()->count());
    }

    /**
     * Owner-scoping alone is not enough on the WRITE side. A member owns their
     * own member_document / adr_report / accounting_receipt outright, so
     * `owner_user_id = <caller>` happily accepted one as a slip — and the
     * reviewing admin's read is authorized through the DONATION, so the file
     * then became readable by anyone holding `fundraiser.payments.review`,
     * bypassing membership.documents.review / adr.reports.view /
     * accounting.view. PrivateFileDownloadController refuses that reference on
     * the way out; this refuses it on the way in, so the row is never written.
     */
    #[DataProvider('foreignCollectionProvider')]
    public function test_slip_file_in_a_foreign_collection_is_rejected_even_when_the_caller_owns_it(string $collection): void
    {
        $owner = User::factory()->create();
        $donation = FrDonation::query()->create([
            'fr_campaign_id' => $this->campaign()->id,
            'user_id' => $owner->id,
            'amount_npr' => 100,
            'status' => FrDonation::STATUS_PENDING_PAYMENT,
            'reference_no' => FrDonation::generateReferenceNo(),
        ]);

        $ownFile = $this->privateFileOwnedBy($owner->id, $collection);

        $response = $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v1/fundraiser/donations/'.$donation->id.'/slip', [
                'slip_file_id' => $ownFile->id,
            ]);

        $response->assertStatus(422);
        $this->assertSame('VALIDATION_ERROR', $response->json('error.code'));
        $this->assertSame(0, $donation->payments()->count());
        $this->assertSame(0, FrPayment::query()->where('slip_file_id', $ownFile->id)->count());
    }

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

    public function test_slip_file_with_null_owner_is_rejected(): void
    {
        $owner = User::factory()->create();
        $donation = FrDonation::query()->create([
            'fr_campaign_id' => $this->campaign()->id,
            'user_id' => $owner->id,
            'amount_npr' => 100,
            'status' => FrDonation::STATUS_PENDING_PAYMENT,
            'reference_no' => FrDonation::generateReferenceNo(),
        ]);

        // Legacy/orphaned rows fail closed rather than becoming a free-for-all.
        $orphan = $this->privateFileOwnedBy(null);

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/v1/fundraiser/donations/'.$donation->id.'/slip', [
                'slip_file_id' => $orphan->id,
            ])
            ->assertStatus(422);
    }

    // ------------------------------------- 2c. payment_method_account_id

    /**
     * NOTE the multipart form: `payment_method_account_id` is validated only on
     * the path that CONSUMES it (a slip is attached). On the donation-only path
     * it is ignored — see test_json_only_donate_ignores_an_unlinked_payment_account.
     */
    public function test_inactive_payment_method_account_is_rejected(): void
    {
        $user = User::factory()->create();
        $campaign = $this->campaign();
        [$method, $account] = $this->methodWithAccount(active: false);
        $campaign->paymentMethods()->attach($method->id);

        $response = $this->actingAs($user, 'sanctum')
            ->post('/api/v1/fundraiser/campaigns/'.$campaign->id.'/donate', [
                'amount_npr' => 100,
                'payment_method_account_id' => $account->id,
                'slip_file' => $this->realPdf(),
            ], ['Accept' => 'application/json']);

        $response->assertStatus(422);
        $this->assertSame('PAYMENT_METHOD_ACCOUNT_INVALID', $response->json('error.code'));
        $this->assertSame(0, FrDonation::query()->count());
    }

    public function test_payment_method_account_not_linked_to_this_campaign_is_rejected(): void
    {
        $user = User::factory()->create();
        $campaign = $this->campaign();
        // Active account, but its method was never attached to THIS campaign.
        [, $account] = $this->methodWithAccount();

        $response = $this->actingAs($user, 'sanctum')
            ->post('/api/v1/fundraiser/campaigns/'.$campaign->id.'/donate', [
                'amount_npr' => 100,
                'payment_method_account_id' => $account->id,
                'slip_file' => $this->realPdf(),
            ], ['Accept' => 'application/json']);

        $response->assertStatus(422);
        $this->assertSame('PAYMENT_METHOD_ACCOUNT_INVALID', $response->json('error.code'));
        $this->assertSame(0, FrDonation::query()->count());
    }

    /**
     * The three-call slip endpoint also consumes the account, so the same guard
     * must hold there — that path is unaffected by the donation-only exemption.
     */
    public function test_three_call_slip_rejects_an_off_campaign_payment_account(): void
    {
        $user = User::factory()->create();
        $donation = FrDonation::query()->create([
            'fr_campaign_id' => $this->campaign()->id,
            'user_id' => $user->id,
            'donor_email' => $user->email,
            'amount_npr' => 100,
            'status' => FrDonation::STATUS_PENDING_PAYMENT,
            'reference_no' => FrDonation::generateReferenceNo(),
        ]);
        [, $account] = $this->methodWithAccount();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/fundraiser/donations/'.$donation->id.'/slip', [
                'slip_file_id' => $this->privateFileOwnedBy($user->id)->id,
                'payment_method_account_id' => $account->id,
            ]);

        $response->assertStatus(422);
        $this->assertSame('PAYMENT_METHOD_ACCOUNT_INVALID', $response->json('error.code'));
    }

    public function test_active_on_campaign_payment_method_account_is_accepted(): void
    {
        $user = User::factory()->create();
        $campaign = $this->campaign();
        [$method, $account] = $this->methodWithAccount();
        $campaign->paymentMethods()->attach($method->id);

        $response = $this->actingAs($user, 'sanctum')
            ->post('/api/v1/fundraiser/campaigns/'.$campaign->id.'/donate', [
                'amount_npr' => 100,
                'payment_method_account_id' => $account->id,
                'slip_file' => $this->realPdf(),
            ], ['Accept' => 'application/json']);

        $response->assertStatus(201);
        $this->assertSame(
            $account->id,
            FrDonation::query()->firstOrFail()->payments()->firstOrFail()->payment_method_account_id
        );
    }

    // ----------------------------------------------- 2d. guest slip authz

    public function test_guest_slip_submission_without_donor_email_is_rejected(): void
    {
        $donation = FrDonation::query()->create([
            'fr_campaign_id' => $this->campaign()->id,
            'user_id' => null,
            'donor_name' => 'Some Guest',
            'donor_email' => 'guest@example.com',
            'amount_npr' => 100,
            'status' => FrDonation::STATUS_PENDING_PAYMENT,
            'reference_no' => FrDonation::generateReferenceNo(),
        ]);
        $file = $this->privateFileOwnedBy(null);

        // Reference numbers are enumerable; omitting donor_email used to skip
        // the ownership check outright. It is now required => 422.
        $response = $this->postJson(
            '/api/v1/fundraiser/donations/'.$donation->reference_no.'/slip/guest',
            ['slip_file_id' => $file->id]
        );

        $response->assertStatus(422);
        $this->assertSame(0, $donation->payments()->count());
    }

    public function test_guest_slip_submission_with_wrong_donor_email_is_rejected(): void
    {
        $donation = FrDonation::query()->create([
            'fr_campaign_id' => $this->campaign()->id,
            'user_id' => null,
            'donor_email' => 'guest@example.com',
            'amount_npr' => 100,
            'status' => FrDonation::STATUS_PENDING_PAYMENT,
            'reference_no' => FrDonation::generateReferenceNo(),
        ]);
        $file = $this->privateFileOwnedBy(null);

        $this->postJson(
            '/api/v1/fundraiser/donations/'.$donation->reference_no.'/slip/guest',
            ['slip_file_id' => $file->id, 'donor_email' => 'attacker@example.com']
        )->assertStatus(403);
    }

    // ------------------------------- P0 exploit chain (guest slip -> file read)

    /**
     * THE FULL CHAIN, end to end, as the security review reported it. Each step
     * is asserted independently so a future regression names the exact link that
     * broke rather than just "the exploit works again".
     *
     * The chain was: an authenticated donation carries the donor's OWN email
     * (FundraiserDonationService), so an attacker could satisfy the guest
     * endpoint's hash_equals against their own address, on their own donation,
     * and the guest endpoint's unscoped File::findOrFail() would then bind ANY
     * tenant file to it. Because the donation's user_id was the attacker, the
     * private-file resolver treated the victim's file as owner-readable — a
     * tenant-wide private-file read reachable by any registered member.
     */
    public function test_guest_slip_exploit_chain_cannot_read_another_users_private_file(): void
    {
        $victim = User::factory()->create();
        $attacker = User::factory()->create();
        $campaign = $this->campaign();

        // The victim's private document, uploaded through the normal API.
        $victimFile = $this->privateFileOwnedBy($victim->id, 'member_document');

        // STEP 1 — attacker creates their own donation. Succeeds by design; the
        // donation carries the attacker's own email, exactly as production does.
        $donateResponse = $this->actingAs($attacker, 'sanctum')
            ->postJson('/api/v1/fundraiser/campaigns/'.$campaign->id.'/donate', ['amount_npr' => 1]);
        $donateResponse->assertStatus(201);

        $donation = FrDonation::query()->findOrFail($donateResponse->json('data.donation.id'));
        $this->assertSame($attacker->id, $donation->user_id);
        $this->assertSame($attacker->email, $donation->donor_email, 'Production stamps the donor email; the chain depends on it.');

        // STEP 2 — the public guest slip endpoint must REFUSE, because the
        // donation belongs to a user. This is the link that breaks the chain.
        $slipResponse = $this->postJson(
            '/api/v1/fundraiser/donations/'.$donation->reference_no.'/slip/guest',
            ['slip_file_id' => $victimFile->id, 'donor_email' => $attacker->email]
        );
        $slipResponse->assertStatus(403);

        // Nothing was bound.
        $this->assertSame(0, FrPayment::query()->where('slip_file_id', $victimFile->id)->count());

        // STEP 3 (the read-back) is asserted separately, in
        // test_forced_malicious_slip_reference_is_still_not_readable_over_http —
        // it cannot live in this method because step 1's `auth:sanctum` calls
        // AuthManager::shouldUse('sanctum'), which persists for the rest of the
        // PHP process and makes a later SESSION-backed web request explode in
        // AuthenticateSession (viaRemember() on a RequestGuard). That is a
        // harness artifact of two guards in one test, not product behaviour;
        // in production each request is a fresh process.
    }

    /**
     * DEFENCE IN DEPTH for step 3. Rather than depend on the write guards, this
     * FORCES the post-exploit state directly into the database — an FrPayment on
     * the attacker's own donation pointing at the victim's file — and asserts
     * the read is STILL refused over the real HTTP file route.
     *
     * So even if a future change reopened a write path, the reader does not hand
     * the file over: the private-file resolver requires the file's owner and the
     * donation's owner to be the same before a fundraiser payment authorizes
     * anything.
     */
    public function test_forced_malicious_slip_reference_is_still_not_readable_over_http(): void
    {
        $victim = User::factory()->create();
        $attacker = User::factory()->create();

        $victimFile = $this->privateFileOwnedBy($victim->id, 'member_document');
        Storage::disk('private')->put($victimFile->path, 'victim private bytes');

        $attackerDonation = FrDonation::query()->create([
            'fr_campaign_id' => $this->campaign()->id,
            'user_id' => $attacker->id,
            'donor_email' => $attacker->email,
            'amount_npr' => 100,
            'status' => FrDonation::STATUS_PENDING_REVIEW,
            'reference_no' => FrDonation::generateReferenceNo(),
        ]);

        FrPayment::query()->create([
            'fr_donation_id' => $attackerDonation->id,
            'method' => FrPayment::METHOD_MANUAL_SLIP,
            'source' => FrPayment::SOURCE_MANUAL_SLIP,
            'amount_npr' => 100,
            'status' => FrPayment::STATUS_PENDING_REVIEW,
            'slip_path' => $victimFile->path,
            'slip_file_id' => $victimFile->id,
            'submitted_by' => $attacker->id,
            'submitted_at' => now(),
        ]);

        // A VALID signature too — strictly more than an attacker could obtain,
        // so a denial here denies the weaker bearer-token case as well.
        $url = URL::signedRoute('files.private', ['path' => $victimFile->path]);

        $this->actingAs($attacker, 'web')->get($url)->assertForbidden();
    }

    public function test_guest_slip_endpoint_refuses_a_donation_that_belongs_to_a_user(): void
    {
        $user = User::factory()->create();
        $donation = FrDonation::query()->create([
            'fr_campaign_id' => $this->campaign()->id,
            'user_id' => $user->id,
            'donor_email' => $user->email,
            'amount_npr' => 100,
            'status' => FrDonation::STATUS_PENDING_PAYMENT,
            'reference_no' => FrDonation::generateReferenceNo(),
        ]);
        $file = $this->privateFileOwnedBy(null);

        // Even with a perfectly matching email, an OWNED donation is off-limits
        // to the public endpoint — it has an authenticated path.
        $this->postJson(
            '/api/v1/fundraiser/donations/'.$donation->reference_no.'/slip/guest',
            ['slip_file_id' => $file->id, 'donor_email' => $user->email]
        )->assertStatus(403);
    }

    /**
     * The case the earlier guest tests never constructed: a CORRECT email (so
     * the ownership guard passes) combined with a file belonging to someone
     * else. The file lookup itself must reject it.
     */
    public function test_guest_slip_with_matching_email_but_a_foreign_file_is_rejected(): void
    {
        $victim = User::factory()->create();
        $donation = FrDonation::query()->create([
            'fr_campaign_id' => $this->campaign()->id,
            'user_id' => null,
            'donor_email' => 'guest@example.com',
            'amount_npr' => 100,
            'status' => FrDonation::STATUS_PENDING_PAYMENT,
            'reference_no' => FrDonation::generateReferenceNo(),
        ]);

        $victimFile = $this->privateFileOwnedBy($victim->id, 'member_document');

        $response = $this->postJson(
            '/api/v1/fundraiser/donations/'.$donation->reference_no.'/slip/guest',
            ['slip_file_id' => $victimFile->id, 'donor_email' => 'guest@example.com']
        );

        $response->assertStatus(422);
        $this->assertSame(0, FrPayment::query()->where('slip_file_id', $victimFile->id)->count());
    }

    public function test_guest_slip_accepts_an_unowned_fundraiser_slip_file(): void
    {
        $donation = FrDonation::query()->create([
            'fr_campaign_id' => $this->campaign()->id,
            'user_id' => null,
            'donor_email' => 'guest@example.com',
            'amount_npr' => 100,
            'status' => FrDonation::STATUS_PENDING_PAYMENT,
            'reference_no' => FrDonation::generateReferenceNo(),
        ]);

        // The only file class a guest flow can legitimately produce.
        $file = $this->privateFileOwnedBy(null, 'fundraiser_slip');

        $this->postJson(
            '/api/v1/fundraiser/donations/'.$donation->reference_no.'/slip/guest',
            ['slip_file_id' => $file->id, 'donor_email' => 'guest@example.com']
        )->assertStatus(201);
    }

    /**
     * P3b: the `exists:` rule must not fire on the donation-only path either.
     * A nonexistent account id is simply ignored there, as on main — the value
     * is discarded, so validating it can only manufacture a 201 -> 422 flip.
     */
    public function test_json_only_donate_ignores_a_nonexistent_payment_account_id(): void
    {
        $user = User::factory()->create();
        $campaign = $this->campaign();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/fundraiser/campaigns/'.$campaign->id.'/donate', [
                'amount_npr' => 100,
                'payment_method_account_id' => 999999,
            ])
            ->assertStatus(201);
    }

    // ---------------------------------------------- P2: JSON donate regression

    /**
     * `payment_method_account_id` is consumed ONLY when a slip is attached, so
     * validating it on the donation-only path 422'd a good request for a value
     * that was then discarded — breaking donate outright for any campaign whose
     * fr_campaign_payment_methods pivot is unpopulated.
     */
    public function test_json_only_donate_ignores_an_unlinked_payment_account(): void
    {
        $user = User::factory()->create();
        $campaign = $this->campaign();
        [, $account] = $this->methodWithAccount();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/fundraiser/campaigns/'.$campaign->id.'/donate', [
                'amount_npr' => 100,
                'payment_method_account_id' => $account->id,
            ]);

        $response->assertStatus(201);
        $this->assertSame(1, FrDonation::query()->count());
    }

    // ------------------------------------------------- file-shape rejections

    public function test_oversize_slip_file_is_rejected(): void
    {
        $user = User::factory()->create();
        $campaign = $this->campaign();

        // 6 MB > the 5120 KB ceiling.
        $response = $this->actingAs($user, 'sanctum')
            ->post('/api/v1/fundraiser/campaigns/'.$campaign->id.'/donate', [
                'amount_npr' => 100,
                'slip_file' => UploadedFile::fake()->create('big.pdf', 6144, 'application/pdf'),
            ], ['Accept' => 'application/json']);

        $response->assertStatus(422);
        $this->assertSame(0, FrDonation::query()->count());
    }

    public function test_webp_slip_file_is_rejected(): void
    {
        $user = User::factory()->create();
        $campaign = $this->campaign();

        // webp is allowed for image-first collections but NOT for slips.
        $response = $this->actingAs($user, 'sanctum')
            ->post('/api/v1/fundraiser/campaigns/'.$campaign->id.'/donate', [
                'amount_npr' => 100,
                'slip_file' => UploadedFile::fake()->create('slip.webp', 10, 'image/webp'),
            ], ['Accept' => 'application/json']);

        $response->assertStatus(422);
        $this->assertSame(0, FrDonation::query()->count());
    }

    /**
     * A file named `.pdf` and declared `application/pdf` whose BYTES are a GIF
     * is rejected.
     *
     * This corrects an earlier docblock claiming the request "clears `mimes:`
     * and is caught only by the magic-number check". It does not. Laravel's
     * `mimes:` rule validates `UploadedFile::guessExtension()`, which
     * content-sniffs through finfo and ignores BOTH the client filename and the
     * client-declared content type. GIF bytes guess `gif`, which is absent from
     * `mimes:pdf,png,jpg,jpeg`, so the FormRequest rejects this before the
     * controller ever runs.
     *
     * The controller's separate mime_content_type() check was therefore
     * unreachable — deleting it left every test in this file green, confirmed
     * twice independently — so it has been removed rather than kept as
     * decorative defence. The BEHAVIOUR asserted here is real and worth
     * pinning; only the attribution was wrong.
     */
    public function test_file_with_spoofed_extension_is_rejected_by_content_sniffing(): void
    {
        $user = User::factory()->create();
        $campaign = $this->campaign();

        $path = tempnam(sys_get_temp_dir(), 'spoof').'.pdf';
        file_put_contents($path, 'GIF89a'.str_repeat("\x00", 64));

        $response = $this->actingAs($user, 'sanctum')
            ->post('/api/v1/fundraiser/campaigns/'.$campaign->id.'/donate', [
                'amount_npr' => 100,
                'slip_file' => new UploadedFile($path, 'slip.pdf', 'application/pdf', null, true),
            ], ['Accept' => 'application/json']);

        $response->assertStatus(422);
        $this->assertSame(0, FrDonation::query()->count(), 'A spoofed slip must not create a donation.');
    }

    public function test_image_slip_file_is_accepted(): void
    {
        $user = User::factory()->create();
        $campaign = $this->campaign();

        $response = $this->actingAs($user, 'sanctum')
            ->post('/api/v1/fundraiser/campaigns/'.$campaign->id.'/donate', [
                'amount_npr' => 100,
                'slip_file' => UploadedFile::fake()->image('slip.jpg', 60, 60),
            ], ['Accept' => 'application/json']);

        $response->assertStatus(201);
        $this->assertNotNull($response->json('data.payment.id'));
    }

    // --------------------------------------------------------- amount scale

    public function test_amount_with_more_than_two_decimals_is_rejected(): void
    {
        $user = User::factory()->create();
        $campaign = $this->campaign();

        // Previously accepted and silently truncated by the decimal:2 cast.
        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/fundraiser/campaigns/'.$campaign->id.'/donate', [
                'amount_npr' => '500.999',
            ]);

        $response->assertStatus(422);

        // The mobile app renders this string straight to the donor, so it has to
        // say what a valid amount looks like — not just that something is wrong.
        $this->assertStringContainsString(
            '2 decimal places',
            $response->json('error.details.amount_npr.0') ?? ''
        );
    }

    /**
     * Whitespace around the amount was accepted before `decimal:0,2` and is a
     * pure regression otherwise — no donor means something different by " 500".
     * The genuinely-invalid shapes must still fail.
     */
    public function test_amount_with_surrounding_whitespace_is_accepted(): void
    {
        $user = User::factory()->create();
        $campaign = $this->campaign();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/fundraiser/campaigns/'.$campaign->id.'/donate', [
                'amount_npr' => '  500.50  ',
            ]);

        $response->assertStatus(201);
        $this->assertSame('500.50', (string) FrDonation::query()->firstOrFail()->amount_npr);
    }

    public function test_amount_in_scientific_notation_is_rejected(): void
    {
        $user = User::factory()->create();
        $campaign = $this->campaign();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/fundraiser/campaigns/'.$campaign->id.'/donate', ['amount_npr' => '1e3'])
            ->assertStatus(422);
    }
}
