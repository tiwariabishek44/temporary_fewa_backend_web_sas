<?php

namespace Tests\Feature\Console;

use App\Models\AccountingCategory;
use App\Models\AccountingTransaction;
use App\Models\Invoice;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class AccountingBackfillCommandTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    private function seedAcct(): AccountingCategory
    {
        return AccountingCategory::factory()->membershipIncome()->create();
    }

    private function makeSucceededPayment(): Payment
    {
        $user = User::factory()->create(['is_member' => true]);
        $pm = PaymentMethod::create([
            'code' => 'm_'.uniqid(),
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Manual',
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $type = MembershipType::factory()->create();
        $req = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
        ]);
        $invoice = Invoice::create([
            'membership_request_id' => $req->id,
            'payment_method_id' => $pm->id,
            'amount_npr' => 200,
            'status' => Invoice::STATUS_PAID,
            'invoice_type' => 'initial',
            'issued_at' => now(),
            'paid_at' => now(),
            'reference_no' => 'INV-BCK-'.uniqid(),
        ]);

        return Payment::create([
            'invoice_id' => $invoice->id,
            'payment_method_id' => $pm->id,
            'method' => Payment::METHOD_ADMIN_OVERRIDE,
            'source' => Payment::SOURCE_ADMIN_OVERRIDE,
            'amount_npr' => 200,
            'status' => Payment::STATUS_SUCCEEDED,
            'submitted_by' => $user->id,
            'submitted_at' => now()->subDay(),
            'reviewed_at' => now(),
        ]);
    }

    public function test_dry_run_does_not_persist_mirrors(): void
    {
        $tenant = $this->createTestTenant('bckdry');
        $this->seedAcct();
        $this->makeSucceededPayment();
        $this->makeSucceededPayment();

        $this->artisan('accounting:backfill-membership-income', [
            '--tenant' => 'bckdry',
            '--dry-run' => true,
        ])->assertExitCode(0);

        $this->assertSame(0, AccountingTransaction::query()->mirrored()->count());
    }

    public function test_real_run_creates_mirror_rows(): void
    {
        $tenant = $this->createTestTenant('bckreal');
        $this->seedAcct();
        $this->makeSucceededPayment();
        $this->makeSucceededPayment();

        $this->artisan('accounting:backfill-membership-income', [
            '--tenant' => 'bckreal',
        ])->assertExitCode(0);

        $this->assertSame(2, AccountingTransaction::query()->mirrored()->count());
    }

    public function test_command_is_idempotent_on_re_run(): void
    {
        $tenant = $this->createTestTenant('bckidem');
        $this->seedAcct();
        $this->makeSucceededPayment();

        $this->artisan('accounting:backfill-membership-income', ['--tenant' => 'bckidem'])
            ->assertExitCode(0);
        $this->artisan('accounting:backfill-membership-income', ['--tenant' => 'bckidem'])
            ->assertExitCode(0);

        $this->assertSame(1, AccountingTransaction::query()->mirrored()->count());
    }

    public function test_command_requires_tenant_option(): void
    {
        $this->artisan('accounting:backfill-membership-income')
            ->assertExitCode(1);
    }

    public function test_command_handles_unknown_tenant_slug(): void
    {
        $this->artisan('accounting:backfill-membership-income', ['--tenant' => 'no-such-slug'])
            ->assertExitCode(1);
    }
}
