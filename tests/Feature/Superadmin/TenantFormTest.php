<?php

namespace Tests\Feature\Superadmin;

use App\Jobs\ProvisionTenantJob;
use App\Livewire\Superadmin\Tenants\TenantForm;
use App\Models\Plan;
use App\Models\Sector;
use App\Models\SuperadminUser;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        $this->seed(SectorSeeder::class);
        $admin = SuperadminUser::create(['name' => 'A', 'email' => 'a@b.c', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');
    }

    public function test_create_with_sector_dispatches_provisioning_job_and_redirects(): void
    {
        Queue::fake();
        $sector = Sector::where('key', 'cooperative')->first();
        $plan = Plan::create([
            'slug' => 'trial', 'name' => 'Trial',
            'is_active' => true, 'is_trial_default' => true,
            'price_monthly' => 0, 'price_yearly' => 0,
            'currency' => 'NPR', 'included_modules' => [],
        ]);

        Livewire::test(TenantForm::class, ['mode' => 'create'])
            ->set('name', 'Acme Coop')
            ->set('slug', 'acme-coop')
            ->set('sector_id', $sector->id)
            ->set('plan_id', $plan->id)
            ->set('admin_name', 'Ram')
            ->set('admin_email', 'ram@acme.example')
            ->call('save')
            ->assertRedirect(route('superadmin.tenants.provisioning', 'acme-coop'));

        $this->assertDatabaseHas('tenants', [
            'id' => 'acme-coop', 'sector_id' => $sector->id, 'status' => 'provisioning',
        ], 'central');
        Queue::assertPushed(ProvisionTenantJob::class);
    }

    public function test_form_no_longer_shows_enabled_modules_checklist(): void
    {
        Livewire::test(TenantForm::class, ['mode' => 'create'])
            ->assertDontSee('Enabled modules');
    }

    public function test_admin_password_when_blank_dispatches_job_without_hash(): void
    {
        Queue::fake();
        $sector = Sector::where('key', 'cooperative')->first();

        Livewire::test(TenantForm::class, ['mode' => 'create'])
            ->set('name', 'Acme Two')
            ->set('slug', 'acme-two')
            ->set('sector_id', $sector->id)
            ->set('admin_name', 'Ram')
            ->set('admin_email', 'ram@acme-two.example')
            ->set('admin_password', '')
            ->call('save');

        Queue::assertPushed(ProvisionTenantJob::class, function ($job) {
            return $job->adminPasswordHash === null;
        });
    }

    public function test_admin_password_when_provided_is_hashed_before_dispatch(): void
    {
        Queue::fake();
        $sector = Sector::where('key', 'cooperative')->first();

        Livewire::test(TenantForm::class, ['mode' => 'create'])
            ->set('name', 'Acme Three')
            ->set('slug', 'acme-three')
            ->set('sector_id', $sector->id)
            ->set('admin_name', 'Ram')
            ->set('admin_email', 'ram@acme-three.example')
            ->set('admin_password', 'CorrectHorseBatteryStaple')
            ->call('save');

        Queue::assertPushed(ProvisionTenantJob::class, function ($job) {
            // Plaintext must NOT be present in the serialized job payload.
            $this->assertNotEquals('CorrectHorseBatteryStaple', $job->adminPasswordHash);
            $this->assertIsString($job->adminPasswordHash);
            $this->assertTrue(\Illuminate\Support\Facades\Hash::check(
                'CorrectHorseBatteryStaple',
                $job->adminPasswordHash,
            ));
            return true;
        });
    }

    public function test_admin_password_validation_rejects_too_short(): void
    {
        Queue::fake();
        $sector = Sector::where('key', 'cooperative')->first();

        Livewire::test(TenantForm::class, ['mode' => 'create'])
            ->set('name', 'Acme Four')
            ->set('slug', 'acme-four')
            ->set('sector_id', $sector->id)
            ->set('admin_name', 'Ram')
            ->set('admin_email', 'ram@acme-four.example')
            ->set('admin_password', 'short')
            ->call('save')
            ->assertHasErrors(['admin_password']);

        Queue::assertNotPushed(ProvisionTenantJob::class);
    }

    public function test_admin_username_when_blank_dispatches_job_with_null_username(): void
    {
        Queue::fake();
        $sector = Sector::where('key', 'cooperative')->first();

        Livewire::test(TenantForm::class, ['mode' => 'create'])
            ->set('name', 'Acme Five')
            ->set('slug', 'acme-five')
            ->set('sector_id', $sector->id)
            ->set('admin_name', 'Ram')
            ->set('admin_email', 'ram@acme-five.example')
            ->set('admin_username', '')
            ->call('save');

        Queue::assertPushed(ProvisionTenantJob::class, function ($job) {
            return $job->adminUsername === null;
        });
    }

    public function test_admin_username_when_provided_is_forwarded_to_job(): void
    {
        Queue::fake();
        $sector = Sector::where('key', 'cooperative')->first();

        Livewire::test(TenantForm::class, ['mode' => 'create'])
            ->set('name', 'Acme Six')
            ->set('slug', 'acme-six')
            ->set('sector_id', $sector->id)
            ->set('admin_name', 'Ram')
            ->set('admin_email', 'ram@acme-six.example')
            ->set('admin_username', 'acme-admin')
            ->call('save');

        Queue::assertPushed(ProvisionTenantJob::class, function ($job) {
            return $job->adminUsername === 'acme-admin';
        });
    }

    public function test_admin_username_validation_rejects_invalid_chars(): void
    {
        Queue::fake();
        $sector = Sector::where('key', 'cooperative')->first();

        Livewire::test(TenantForm::class, ['mode' => 'create'])
            ->set('name', 'Acme Seven')
            ->set('slug', 'acme-seven')
            ->set('sector_id', $sector->id)
            ->set('admin_name', 'Ram')
            ->set('admin_email', 'ram@acme-seven.example')
            ->set('admin_username', 'has spaces!')
            ->call('save')
            ->assertHasErrors(['admin_username']);

        Queue::assertNotPushed(ProvisionTenantJob::class);
    }

    /**
     * Phase E review fix I-2 (root cause): an uppercase slug must be
     * lowercased BEFORE save — parity with SubOrgForm::save() — because
     * SubOrgObserver::created() interpolates the tenant slug verbatim into
     * the nested sub-org host (`<suborg>.<tenant-slug>.<domain>`); an
     * uppercase tenant slug would otherwise produce a host the wildcard-TLS
     * provisioner (deploy/custom-domain/provision-suborg-wildcard-tls.sh)
     * rejects forever (its regex requires an all-lowercase DNS label).
     */
    public function test_uppercase_slug_is_lowercased_before_save(): void
    {
        Queue::fake();
        $sector = Sector::where('key', 'cooperative')->first();

        Livewire::test(TenantForm::class, ['mode' => 'create'])
            ->set('name', 'Acme Eight')
            ->set('slug', 'ACME-EIGHT')
            ->set('sector_id', $sector->id)
            ->set('admin_name', 'Ram')
            ->set('admin_email', 'ram@acme-eight.example')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('superadmin.tenants.provisioning', 'acme-eight'));

        $this->assertDatabaseHas('tenants', [
            'id' => 'acme-eight', 'slug' => 'acme-eight',
        ], 'central');
        // assertDatabaseMissing would false-pass/fail unreliably here since
        // MySQL's default collation compares strings case-insensitively —
        // assert the exact stored bytes with a strict PHP comparison instead.
        $stored = \App\Models\Tenant::on('central')->findOrFail('acme-eight');
        $this->assertSame('acme-eight', $stored->id);
        $this->assertSame('acme-eight', $stored->slug);
        Queue::assertPushed(ProvisionTenantJob::class);
    }

    /**
     * Phase E review fix I-2: the slug must be a valid DNS label — reject
     * underscores (alpha_dash:ascii previously allowed them), since an
     * underscore in a nested sub-org host is not a legal hostname character.
     */
    public function test_slug_with_underscore_is_rejected(): void
    {
        Queue::fake();
        $sector = Sector::where('key', 'cooperative')->first();

        Livewire::test(TenantForm::class, ['mode' => 'create'])
            ->set('name', 'Acme Nine')
            ->set('slug', 'acme_nine')
            ->set('sector_id', $sector->id)
            ->set('admin_name', 'Ram')
            ->set('admin_email', 'ram@acme-nine.example')
            ->call('save')
            ->assertHasErrors(['slug']);

        Queue::assertNotPushed(ProvisionTenantJob::class);
    }
}
