<?php

namespace Tests\Feature\Admin\Services;

use App\Livewire\Admin\Services\CustomFieldsPage;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\ServiceFieldDefinition;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class CustomFieldsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_creating_a_field_generates_a_stable_snake_case_key(): void
    {
        $this->actingAsAdminWithPermission('services.fields.manage');

        Livewire::test(CustomFieldsPage::class)
            ->set('form.label_en', 'Office Phone')
            ->set('form.type', 'text')
            ->call('save');

        $def = ServiceFieldDefinition::firstWhere('label_en', 'Office Phone');
        $this->assertNotNull($def);
        $this->assertSame('office_phone', $def->key);
    }

    public function test_renaming_label_does_not_change_key(): void
    {
        $this->actingAsAdminWithPermission('services.fields.manage');
        $def = ServiceFieldDefinition::create(['key' => 'office_phone', 'label_en' => 'Office Phone', 'type' => 'text', 'sort_order' => 10]);

        Livewire::test(CustomFieldsPage::class)
            ->call('edit', $def->id)
            ->set('form.label_en', 'Contact Number')
            ->call('save');

        $this->assertSame('office_phone', $def->fresh()->key); // key immutable
        $this->assertSame('Contact Number', $def->fresh()->label_en);
    }

    private function actingAsAdminWithPermission(string $permissionName): AdminUser
    {
        $admin = AdminUser::factory()->create();

        $permission = Permission::query()->firstOrCreate(
            ['name' => $permissionName],
            [
                'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                'group' => 'services',
            ],
        );

        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
