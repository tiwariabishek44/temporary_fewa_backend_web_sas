<?php

namespace Tests\Feature\SubOrgs;

use App\Jobs\ProvisionTenantJob;
use App\Livewire\Superadmin\Tenants\TenantForm;
use App\Models\Domain;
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
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task D6 (Sub-Orgs Phase D plan, docs/superpowers/plans/2026-07-06-suborgs-
 * phaseD-nested-host.md §3.3 + task D6): wires `ReservedLabelGuard::
 * tenantSlugCollidesWithSuborg()` (D5) into `TenantForm::rules()` so a
 * superadmin cannot mint a new top-level tenant whose slug collides with a
 * live sub-org's first label (the exact cross-tenant fallback-boot hazard
 * documented in the plan's §3.1) — and, folded in per the plan, also closes
 * the pre-existing gap where a tenant could be named `app`/`admin`/
 * `superadmin` (central host labels).
 *
 * Mirrors TenantFormTest's Livewire/Queue-fake harness; adds CreatesTenant so
 * a colliding sub-org host can be registered as a central `domains` row
 * (the same central-registry index `ReservedLabelGuardTest` and
 * `SubOrgDomainAutoRegistrationTest` exercise).
 */
class TenantSlugCollisionGuardTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        $this->seed(SectorSeeder::class);
        $admin = SuperadminUser::create(['name' => 'A', 'email' => 'a@b.c', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');
    }

    public function test_tenant_slug_colliding_with_a_live_suborg_label_is_rejected(): void
    {
        Queue::fake();
        $sector = Sector::where('key', 'cooperative')->first();

        $existingTenant = $this->createTestTenant('acme');
        Domain::create([
            'tenant_id' => $existingTenant->id,
            'domain' => 'uae.acme.fewaoms.com',
            'sub_org_id' => 1,
        ]);

        Livewire::test(TenantForm::class, ['mode' => 'create'])
            ->set('name', 'Uae Trading')
            ->set('slug', 'uae')
            ->set('sector_id', $sector->id)
            ->set('admin_name', 'Ram')
            ->set('admin_email', 'ram@uae.example')
            ->call('save')
            ->assertHasErrors(['slug']);

        $this->assertDatabaseMissing('tenants', ['id' => 'uae'], 'central');
        Queue::assertNotPushed(ProvisionTenantJob::class);
    }

    public function test_tenant_slug_collision_check_is_case_insensitive(): void
    {
        Queue::fake();
        $sector = Sector::where('key', 'cooperative')->first();

        $existingTenant = $this->createTestTenant('acme');
        Domain::create([
            'tenant_id' => $existingTenant->id,
            'domain' => 'uae.acme.fewaoms.com',
            'sub_org_id' => 1,
        ]);

        Livewire::test(TenantForm::class, ['mode' => 'create'])
            ->set('name', 'UAE Trading')
            ->set('slug', 'UAE')
            ->set('sector_id', $sector->id)
            ->set('admin_name', 'Ram')
            ->set('admin_email', 'ram@uae2.example')
            ->call('save')
            ->assertHasErrors(['slug']);

        Queue::assertNotPushed(ProvisionTenantJob::class);
    }

    public function test_tenant_slug_using_a_reserved_central_word_is_rejected(): void
    {
        Queue::fake();
        $sector = Sector::where('key', 'cooperative')->first();

        foreach (['app', 'admin', 'superadmin'] as $reserved) {
            Livewire::test(TenantForm::class, ['mode' => 'create'])
                ->set('name', 'Reserved Co')
                ->set('slug', $reserved)
                ->set('sector_id', $sector->id)
                ->set('admin_name', 'Ram')
                ->set('admin_email', "ram@{$reserved}.example")
                ->call('save')
                ->assertHasErrors(['slug']);

            $this->assertDatabaseMissing('tenants', ['id' => $reserved], 'central');
        }

        Queue::assertNotPushed(ProvisionTenantJob::class);
    }

    public function test_tenant_slug_not_colliding_with_any_suborg_label_passes(): void
    {
        Queue::fake();
        $sector = Sector::where('key', 'cooperative')->first();

        $existingTenant = $this->createTestTenant('acme');
        Domain::create([
            'tenant_id' => $existingTenant->id,
            'domain' => 'uae.acme.fewaoms.com',
            'sub_org_id' => 1,
        ]);

        Livewire::test(TenantForm::class, ['mode' => 'create'])
            ->set('name', 'Ktm Traders')
            ->set('slug', 'ktm-traders')
            ->set('sector_id', $sector->id)
            ->set('admin_name', 'Ram')
            ->set('admin_email', 'ram@ktm-traders.example')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('tenants', ['id' => 'ktm-traders'], 'central');
        Queue::assertPushed(ProvisionTenantJob::class);
    }
}
