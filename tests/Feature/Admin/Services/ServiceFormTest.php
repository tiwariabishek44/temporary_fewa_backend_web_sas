<?php

namespace Tests\Feature\Admin\Services;

use App\Livewire\Admin\Services\ServiceForm;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\Service;
use App\Models\ServiceFieldDefinition;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ServiceFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_required_field_is_enforced_server_side(): void
    {
        $this->actingAsAdminWithPermission('services.manage');
        ServiceFieldDefinition::create([
            'key' => 'title_en',
            'label_en' => 'Title',
            'type' => 'text',
            'required' => true,
            'sort_order' => 10,
        ]);

        Livewire::test(ServiceForm::class)
            ->set('custom_fields.title_en', '')
            ->call('save')
            ->assertHasErrors('custom_fields.title_en');

        $this->assertSame(0, Service::count());
    }

    public function test_select_value_outside_options_is_rejected(): void
    {
        $this->actingAsAdminWithPermission('services.manage');
        ServiceFieldDefinition::create([
            'key' => 'title_en',
            'label_en' => 'Title',
            'type' => 'text',
            'required' => true,
            'sort_order' => 10,
        ]);
        ServiceFieldDefinition::create([
            'key' => 'pri',
            'label_en' => 'Priority',
            'type' => 'select',
            'required' => true,
            'options' => [['value' => 'high', 'label_en' => 'High']],
            'sort_order' => 20,
        ]);

        Livewire::test(ServiceForm::class)
            ->set('custom_fields.title_en', 'X')
            ->set('custom_fields.pri', 'bogus')
            ->call('save')
            ->assertHasErrors('custom_fields.pri');
    }

    public function test_valid_service_saves(): void
    {
        $this->actingAsAdminWithPermission('services.manage');
        ServiceFieldDefinition::create([
            'key' => 'title_en',
            'label_en' => 'Title',
            'type' => 'text',
            'required' => true,
            'sort_order' => 10,
        ]);

        Livewire::test(ServiceForm::class)
            ->set('custom_fields.title_en', 'Passport Assistance')
            ->call('save')
            ->assertHasNoErrors()
            // After the hub reorg the form returns to the LIST (manage), not the
            // hub landing (index). Guards against re-pointing at the wrong route.
            ->assertRedirect(route('admin.services.manage'));

        $this->assertSame('Passport Assistance', Service::first()->custom_fields['title_en']);
    }

    public function test_empty_category_id_saves_as_null(): void
    {
        $this->actingAsAdminWithPermission('services.manage');
        ServiceFieldDefinition::create([
            'key' => 'title_en',
            'label_en' => 'Title',
            'type' => 'text',
            'required' => true,
            'sort_order' => 10,
        ]);

        Livewire::test(ServiceForm::class)
            ->set('custom_fields.title_en', 'Uncategorised Service')
            ->set('service_category_id', '')
            ->call('save')
            ->assertHasNoErrors();

        $service = Service::first();
        $this->assertNotNull($service);
        $this->assertNull($service->service_category_id);
    }

    public function test_edit_mode_hydrates_existing_service_via_int_mount(): void
    {
        // Locks the /create-404 fix: mount takes ?int (not ?Service) to avoid
        // Livewire's ImplicitlyBoundMethod resolving a null model, and loads
        // the record manually. This verifies the edit path still hydrates.
        $this->actingAsAdminWithPermission('services.manage');
        ServiceFieldDefinition::create([
            'key' => 'title_en',
            'label_en' => 'Title',
            'type' => 'text',
            'required' => true,
            'sort_order' => 10,
        ]);
        $category = \App\Models\ServiceCategory::create([
            'name_en' => 'General',
            'sort_order' => 10,
            'is_active' => true,
        ]);
        $service = Service::create([
            'service_category_id' => $category->id,
            'custom_fields' => ['title_en' => 'Existing Service'],
            'is_active' => true,
        ]);

        Livewire::test(ServiceForm::class, ['serviceId' => $service->id])
            ->assertSet('serviceId', $service->id)
            ->assertSet('service_category_id', $category->id)
            ->assertSet('custom_fields.title_en', 'Existing Service');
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
