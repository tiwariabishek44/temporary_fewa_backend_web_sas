<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Superadmin\Tenants\TenantProvisioningPage;
use App\Models\ProvisioningLog;
use App\Models\Sector;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantProvisioningPageTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);
        Event::fake([TenantCreated::class, TenantDeleted::class]);
        $this->seed(SectorSeeder::class);
        $admin = SuperadminUser::create(['name' => 'A', 'email' => 'a@b.c', 'password' => bcrypt('x'), 'is_active' => true]);
        $this->actingAs($admin, 'superadmin');

        $this->tenant = Tenant::create([
            'id' => 'acme', 'name' => 'Acme', 'slug' => 'acme',
            'admin_email' => 'a@b.com', 'admin_name' => 'A',
            'sector_id' => Sector::first()->id, 'status' => 'provisioning',
        ]);
    }

    public function test_renders_log_rows(): void
    {
        ProvisioningLog::create(['tenant_id' => $this->tenant->id, 'step' => 'validate', 'status' => 'done', 'duration_ms' => 50]);
        ProvisioningLog::create(['tenant_id' => $this->tenant->id, 'step' => 'create_db', 'status' => 'started']);

        Livewire::test(TenantProvisioningPage::class, ['tenant' => $this->tenant])
            ->assertSee('validate')
            ->assertSee('create_db');
    }

    public function test_auto_redirects_when_tenant_active_and_all_steps_done(): void
    {
        $steps = ['validate', 'create_db', 'migrate', 'seed_sector_modules', 'seed_app_data', 'create_admin', 'attach_subscription', 'send_welcome'];
        foreach ($steps as $s) {
            ProvisioningLog::create(['tenant_id' => $this->tenant->id, 'step' => $s, 'status' => 'done', 'duration_ms' => 50]);
        }
        $this->tenant->update(['status' => 'active']);

        Livewire::test(TenantProvisioningPage::class, ['tenant' => $this->tenant])
            ->assertRedirect(route('superadmin.tenants.show', $this->tenant));
    }

    public function test_shows_failed_step_message(): void
    {
        ProvisioningLog::create(['tenant_id' => $this->tenant->id, 'step' => 'migrate', 'status' => 'failed', 'message' => 'connection refused']);

        Livewire::test(TenantProvisioningPage::class, ['tenant' => $this->tenant])
            ->assertSee('connection refused');
    }
}
