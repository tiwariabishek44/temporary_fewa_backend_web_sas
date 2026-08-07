<?php

namespace Tests\Feature\Superadmin;

use App\Events\ModuleStateChanged;
use App\Livewire\Superadmin\Tenants\TenantDetail;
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

class TenantDetailSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Sector $sector;

    protected function setUp(): void
    {
        parent::setUp();

        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);
        Event::fake([TenantCreated::class, TenantDeleted::class, ModuleStateChanged::class]);

        $this->seed(SectorSeeder::class);
        $this->sector = Sector::where('key', 'cooperative')->firstOrFail();

        $this->tenant = Tenant::create([
            'id' => 'acme', 'name' => 'Acme', 'slug' => 'acme',
            'admin_email' => 'a@b.com', 'admin_name' => 'A',
            'sector_id' => $this->sector->id, 'status' => 'active',
        ]);

        $this->actingAs(SuperadminUser::create([
            'name' => 'Sup', 'email' => 'sup@b.c',
            'password' => bcrypt('x'), 'is_active' => true,
        ]), 'superadmin');
    }

    public function test_save_details_updates_central_tenant_record(): void
    {
        $generic = Sector::where('key', 'generic')->firstOrFail();

        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->set('activeTab', 'settings')
            ->set('edit_name', 'Acme Updated')
            ->set('edit_admin_name', 'Bob Boss')
            ->set('edit_admin_email', 'bob@boss.test')
            ->set('edit_status', 'suspended')
            ->set('edit_sector_id', $generic->id)
            ->call('saveDetails')
            ->assertSessionHas('message');

        $this->assertDatabaseHas('tenants', [
            'id' => 'acme',
            'name' => 'Acme Updated',
            'admin_name' => 'Bob Boss',
            'admin_email' => 'bob@boss.test',
            'status' => 'suspended',
            'sector_id' => $generic->id,
        ], 'central');
    }

    public function test_save_details_validates_required_fields(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->set('activeTab', 'settings')
            ->set('edit_name', '')
            ->set('edit_admin_email', 'not-an-email')
            ->call('saveDetails')
            ->assertHasErrors(['edit_name', 'edit_admin_email']);
    }

    public function test_request_deletion_marks_tenant_pending(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->call('requestDeletion');

        $this->tenant->refresh();
        $this->assertSame('pending_deletion', $this->tenant->status);
        $this->assertNotNull($this->tenant->deletion_scheduled_at);
    }

    public function test_update_credentials_surfaces_error_when_tenant_db_unavailable(): void
    {
        // The tenant DB doesn't actually exist in this test environment, so the
        // run() call should throw and surface a credentials_error flash rather
        // than 500ing the page.
        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->set('admin_username', 'newadmin')
            ->set('admin_password', 'secret-pw-99')
            ->set('admin_password_confirmation', 'secret-pw-99')
            ->call('updateAdminCredentials')
            ->assertSessionHas('credentials_error');
    }

    public function test_update_credentials_validates_username_format(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->set('admin_username', 'no spaces!')
            ->call('updateAdminCredentials')
            ->assertHasErrors(['admin_username']);
    }

    public function test_update_credentials_requires_password_confirmation_match(): void
    {
        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->set('admin_username', 'admin')
            ->set('admin_password', 'aaaaaaaa')
            ->set('admin_password_confirmation', 'bbbbbbbb')
            ->call('updateAdminCredentials')
            ->assertHasErrors(['admin_password']);
    }
}
