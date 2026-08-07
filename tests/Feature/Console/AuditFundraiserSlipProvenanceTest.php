<?php

namespace Tests\Feature\Console;

use App\Models\File;
use App\Models\FrCampaign;
use App\Models\FrDonation;
use App\Models\FrPayment;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * The audit command is the ONLY thing that can answer whether poisoned
 * slip_file_id rows already exist in production — the download guard refuses
 * them, but silently, so without this we would ship blind. It therefore needs
 * to be correct about which rows it flags, and it must never write.
 */
class AuditFundraiserSlipProvenanceTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        // No bootstrappers => tenant()->run() executes against the already
        // migrated test tenant DB instead of trying to switch connections.
        config(['tenancy.bootstrappers' => []]);
    }

    private function donation(?int $userId): FrDonation
    {
        $campaign = FrCampaign::query()->create([
            'title_en' => 'Flood Relief',
            'slug' => 'flood-'.uniqid(),
            'status' => FrCampaign::STATUS_ACTIVE,
            'min_donation_npr' => 1,
            'published_at' => now(),
        ]);

        return FrDonation::query()->create([
            'fr_campaign_id' => $campaign->id,
            'user_id' => $userId,
            'donor_email' => $userId === null ? 'guest@example.com' : User::query()->findOrFail($userId)->email,
            'amount_npr' => 100,
            'status' => FrDonation::STATUS_PENDING_REVIEW,
            'reference_no' => FrDonation::generateReferenceNo(),
        ]);
    }

    private function payment(FrDonation $donation, ?int $fileId, string $path = 'uploads/x/y.pdf'): FrPayment
    {
        return FrPayment::query()->create([
            'fr_donation_id' => $donation->id,
            'method' => FrPayment::METHOD_MANUAL_SLIP,
            'source' => FrPayment::SOURCE_MANUAL_SLIP,
            'amount_npr' => 100,
            'status' => FrPayment::STATUS_PENDING_REVIEW,
            'slip_path' => $path,
            'slip_file_id' => $fileId,
            'submitted_at' => now(),
        ]);
    }

    private function file(?int $owner, string $collection): File
    {
        return File::query()->create([
            'disk' => 'private',
            'path' => 'uploads/'.$collection.'/'.uniqid().'.pdf',
            'original_name' => 'f.pdf',
            'mime_type' => 'application/pdf',
            'size' => 10,
            'scope' => 'private',
            'collection' => $collection,
            'owner_user_id' => $owner,
        ]);
    }

    public function test_clean_data_reports_no_dangerous_rows_and_exits_zero(): void
    {
        $this->createTestTenant('ncda');

        $donor = User::factory()->create();
        $donation = $this->donation($donor->id);
        // Genuine three-call slip: file owned by the donor.
        $this->payment($donation, $this->file($donor->id, 'fundraiser_slip')->id);
        // Genuine pre-migration slip: null owner, allowed collection.
        $this->payment($this->donation($donor->id), $this->file(null, 'fundraiser_slip')->id);

        $this->artisan('fundraiser:audit-slip-provenance', ['--tenant' => 'ncda'])
            ->expectsOutputToContain('No dangerous rows')
            ->assertExitCode(0);
    }

    public function test_null_owner_foreign_collection_is_flagged_dangerous(): void
    {
        $this->createTestTenant('ncda');

        $donor = User::factory()->create();
        $donation = $this->donation($donor->id);
        // Exactly what an attacker can plant against the CURRENTLY DEPLOYED code.
        $poisoned = $this->file(null, 'member_document');
        $payment = $this->payment($donation, $poisoned->id);

        $this->artisan('fundraiser:audit-slip-provenance', ['--tenant' => 'ncda'])
            ->expectsOutputToContain('ACTION REQUIRED')
            ->assertExitCode(1);

        // The row is still there — the command must never repair anything.
        $this->assertDatabaseHas('fr_payments', [
            'id' => $payment->id,
            'slip_file_id' => $poisoned->id,
        ]);
    }

    /**
     * THE AUDIT'S OWN BLIND SPOT, and the reason the predicate is no longer the
     * negation of the guard.
     *
     * The first version asked "what would the guard refuse?" — `if ($fileOwner
     * === null) {…} if ($fileOwner !== $donationOwner) {…}`. A file whose owner
     * IS the donor but whose collection is foreign matched neither arm, so it
     * was silently counted as clean and the command exited 0. That is precisely
     * the row the guard was wrongly SERVING, which made this command green over
     * a live exposure — the worst possible failure mode for a pre-deploy gate.
     *
     * The predicate now asks whether the provenance holds, checking collection
     * and owner independently, so a row can fail on either dimension alone.
     */
    public function test_matched_owner_foreign_collection_is_flagged_dangerous(): void
    {
        $this->createTestTenant('ncda');

        $donor = User::factory()->create();
        $donation = $this->donation($donor->id);
        // Owner === donor. Only the collection is wrong — a member can produce
        // this row for themselves, and an attacker can plant it via main's
        // guest slip endpoint using the victim's own file and donation.
        $poisoned = $this->file($donor->id, 'member_document');
        $this->payment($donation, $poisoned->id);

        $this->artisan('fundraiser:audit-slip-provenance', ['--tenant' => 'ncda'])
            ->expectsOutputToContain('ACTION REQUIRED')
            ->assertExitCode(1);

        $exit = $this->withoutMockingConsoleOutput()
            ->artisan('fundraiser:audit-slip-provenance', ['--tenant' => 'ncda', '--json' => true]);
        $payload = json_decode(\Illuminate\Support\Facades\Artisan::output(), true);

        $this->assertSame(1, $exit);
        $this->assertSame(1, $payload['dangerous_total']);

        $tenant = $payload['tenants']['ncda'];
        // It must NOT be filed as a benign legacy row either — that bucket is
        // the other way this row could disappear from the report.
        $this->assertSame(0, $tenant['benign_legacy']);
        $this->assertCount(1, $tenant['dangerous']);
        $this->assertSame('member_document', $tenant['dangerous'][0]['collection']);
        $this->assertStringContainsString('disallowed collection', $tenant['dangerous'][0]['reason']);
        $this->assertStringContainsString('owner MATCHES the donor', $tenant['dangerous'][0]['reason']);
    }

    public function test_owner_mismatch_is_flagged_dangerous(): void
    {
        $this->createTestTenant('ncda');

        $donor = User::factory()->create();
        $stranger = User::factory()->create();
        $this->payment($this->donation($donor->id), $this->file($stranger->id, 'fundraiser_slip')->id);

        $this->artisan('fundraiser:audit-slip-provenance', ['--tenant' => 'ncda'])
            ->assertExitCode(1);
    }

    public function test_json_output_classifies_each_row(): void
    {
        $this->createTestTenant('ncda');

        $donor = User::factory()->create();
        $stranger = User::factory()->create();

        $this->payment($this->donation($donor->id), $this->file($donor->id, 'fundraiser_slip')->id);   // clean
        $this->payment($this->donation($donor->id), $this->file(null, 'fundraiser_slip')->id);          // benign legacy
        $this->payment($this->donation($donor->id), $this->file(null, 'member_document')->id);          // dangerous
        $this->payment($this->donation($donor->id), $this->file($stranger->id, 'fundraiser_slip')->id); // dangerous

        // NOTE: no dangling case. `fr_payments.slip_file_id` is
        // `->constrained('files')->nullOnDelete()`, so the database refuses an
        // id with no file row and nulls the column when a file is deleted — a
        // dangling reference cannot exist. The command still handles it (a
        // LEFT JOIN and a `dangling` bucket) because the audit is meant to run
        // against production schemas we are not re-verifying at that moment,
        // but it is unreachable here and is deliberately not asserted.

        $this->artisan('fundraiser:audit-slip-provenance', ['--tenant' => 'ncda', '--json' => true])
            ->assertExitCode(1);

        // Re-run capturing the buffer so the shape itself can be asserted.
        $exit = $this->withoutMockingConsoleOutput()
            ->artisan('fundraiser:audit-slip-provenance', ['--tenant' => 'ncda', '--json' => true]);
        $payload = json_decode(\Illuminate\Support\Facades\Artisan::output(), true);

        $this->assertSame(1, $exit);
        $this->assertSame(2, $payload['dangerous_total']);
        $this->assertSame(['fundraiser_slip'], $payload['allowed_collections']);

        $tenant = $payload['tenants']['ncda'];
        $this->assertSame(4, $tenant['total']);
        $this->assertSame(1, $tenant['benign_legacy']);
        $this->assertSame([], $tenant['dangling']);
        $this->assertCount(2, $tenant['dangerous']);

        $reasons = array_column($tenant['dangerous'], 'reason');
        $this->assertNotEmpty(array_filter($reasons, fn ($r) => str_contains($r, 'disallowed collection')));
        $this->assertNotEmpty(array_filter($reasons, fn ($r) => str_contains($r, 'does not match donor')));
    }

    public function test_unknown_tenant_fails_rather_than_reporting_clean(): void
    {
        $this->createTestTenant('ncda');

        $this->artisan('fundraiser:audit-slip-provenance', ['--tenant' => 'nope'])
            ->expectsOutputToContain("Tenant 'nope' not found")
            ->assertExitCode(1);
    }
}
