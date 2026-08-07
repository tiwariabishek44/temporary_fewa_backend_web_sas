<?php

namespace Tests\Feature\Superadmin\Tenants;

use App\Jobs\ProvisionTenantJob;
use App\Livewire\Superadmin\Tenants\TenantForm;
use App\Models\SduiLayout;
use App\Models\Sector;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use Database\Seeders\SduiFederationLayoutSeeder;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Choosing a layout when the tenant is created.
 *
 * `TenantForm` had zero SDUI references. The layout was never chosen — only
 * derived from the tenant's sector during provisioning, and editable afterwards
 * on a separate tab. Worse, `ProvisionTenantJob::stepAssignSduiLayout` overwrote
 * `platform_settings.sdui.layout_key` unconditionally, so even a hand-set choice
 * would have been silently replaced by the sector default.
 */
class TenantCreateLayoutPickerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $hosts = config('tenancy.central_domains', []);
        \URL::defaults(['centraldomain' => $hosts[0] ?? 'localhost']);

        $this->seed([SduiFederationLayoutSeeder::class]);

        $admin = SuperadminUser::create([
            'name' => 'Test Admin',
            'email' => 'tenant-layout-test@example.com',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        $this->actingAs($admin, 'superadmin');

        Queue::fake(); // don't actually provision a database
    }

    private function sector(): Sector
    {
        return Sector::create([
            'key' => 'cooperative',
            'name' => 'Cooperative',
            'default_layout_key' => 'cooperative',
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    private function fill(object $c, Sector $sector): object
    {
        return $c->set('name', 'Sports Club')
            ->set('slug', 'sportsclub')
            ->set('admin_name', 'Admin')
            ->set('admin_email', 'admin@sportsclub.example.com')
            ->set('sector_id', $sector->id)
            ->set('status', 'active');
    }

    public function test_only_published_layouts_are_offered(): void
    {
        SduiLayout::create(['key' => 'secret_draft', 'name' => 'Secret Draft', 'status' => 'draft', 'version' => 1]);

        Livewire::test(TenantForm::class)
            ->assertViewHas('sduiLayouts', function ($layouts): bool {
                $keys = $layouts->pluck('key')->all();

                return in_array('federation', $keys, true) && ! in_array('secret_draft', $keys, true);
            });
    }

    public function test_a_draft_layout_cannot_be_assigned(): void
    {
        SduiLayout::create(['key' => 'secret_draft', 'name' => 'Secret Draft', 'status' => 'draft', 'version' => 1]);

        $component = Livewire::test(TenantForm::class);
        $this->fill($component, $this->sector())
            ->set('sdui_layout_key', 'secret_draft')
            ->call('save')
            ->assertHasErrors('sdui_layout_key');

        $this->assertNull(Tenant::find('sportsclub'));
    }

    public function test_the_explicit_choice_is_recorded_before_provisioning_runs(): void
    {
        $component = Livewire::test(TenantForm::class);
        $this->fill($component, $this->sector())
            ->set('sdui_layout_key', 'federation')
            ->call('save')
            ->assertHasNoErrors();

        $tenant = Tenant::findOrFail('sportsclub');
        $this->assertSame('federation', data_get($tenant->platform_settings, 'sdui.layout_key'));

        Queue::assertPushed(ProvisionTenantJob::class);
    }

    public function test_leaving_it_blank_defers_to_the_sector_default(): void
    {
        $component = Livewire::test(TenantForm::class);
        $this->fill($component, $this->sector())
            ->set('sdui_layout_key', null)
            ->call('save')
            ->assertHasNoErrors();

        $tenant = Tenant::findOrFail('sportsclub');

        // Nothing written here; provisioning derives it from the sector.
        $this->assertNull(data_get($tenant->platform_settings, 'sdui.layout_key'));
    }
}
