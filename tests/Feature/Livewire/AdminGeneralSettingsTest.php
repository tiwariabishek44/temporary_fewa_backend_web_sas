<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Admin\Settings\GeneralSettingsForm;
use App\Models\AdminUser;
use App\Models\MembershipType;
use App\Models\Permission;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminGeneralSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_auto_invoice_toggle_requires_default_charge(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = AdminUser::factory()->create(['is_active' => true]);
        $admin->permissions()->attach(collect(['settings.manage'])->map(fn ($name) => Permission::where('name', $name)->value('id'))->filter());

        MembershipType::factory()->create([
            'code_numeric' => '11',
            'default_renewal_charge' => 0,
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(GeneralSettingsForm::class)
            ->set('autoInvoiceOnRegistration', true)
            ->call('save')
            ->assertHasErrors(['autoInvoiceOnRegistration']);

        $type = MembershipType::first();
        $type->update(['default_renewal_charge' => 2500]);

        Livewire::actingAs($admin, 'admin')
            ->test(GeneralSettingsForm::class)
            ->set('autoInvoiceOnRegistration', true)
            ->call('save')
            ->assertHasNoErrors(['autoInvoiceOnRegistration']);
    }
}
