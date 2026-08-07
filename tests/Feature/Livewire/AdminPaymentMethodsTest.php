<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Admin\Payments\PaymentMethodTable;
use App\Models\AdminUser;
use App\Models\PaymentMethod;
use App\Models\Permission;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPaymentMethodsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_with_permission_can_view_payment_methods(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(PaymentMethodSeeder::class);

        $admin = AdminUser::factory()->create();
        $permission = Permission::query()->where('name', 'payments.methods.manage')->firstOrFail();
        $admin->permissions()->sync([$permission->id]);

        Livewire::actingAs($admin, 'admin')
            ->test(PaymentMethodTable::class)
            ->assertSee('Manual Bank Deposit');
    }

    public function test_admin_can_toggle_payment_method_activation(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $method = PaymentMethod::query()->create([
            'code' => 'test-method',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Test Method',
            'name_ne' => 'परीक्षण विधि',
            'is_active' => true,
        ]);

        $admin = AdminUser::factory()->create();
        $permission = Permission::query()->where('name', 'payments.methods.manage')->firstOrFail();
        $admin->permissions()->sync([$permission->id]);

        Livewire::actingAs($admin, 'admin')
            ->test(PaymentMethodTable::class)
            ->call('toggleActive', $method->id);

        $this->assertFalse($method->fresh()->is_active);
    }
}
