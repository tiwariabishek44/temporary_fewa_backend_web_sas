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

class CustomFieldsPageCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_saving_date_field_with_both_calendars_persists_them(): void
    {
        $this->actingAsAdminWithPermission('services.fields.manage');

        Livewire::test(CustomFieldsPage::class)
            ->set('form.label_en', 'Date of Birth')
            ->set('form.type', 'date')
            ->set('form.allowed_calendars', ['ad', 'bs'])
            ->call('save');

        $def = ServiceFieldDefinition::firstWhere('label_en', 'Date of Birth');
        $this->assertNotNull($def);
        $this->assertSame(['ad', 'bs'], $def->allowed_calendars);
    }

    public function test_edit_loads_allowed_calendars_into_form(): void
    {
        $this->actingAsAdminWithPermission('services.fields.manage');

        $def = ServiceFieldDefinition::create([
            'key'               => 'appointment_date',
            'label_en'          => 'Appointment Date',
            'type'              => 'date',
            'allowed_calendars' => ['bs'],
            'sort_order'        => 10,
        ]);

        Livewire::test(CustomFieldsPage::class)
            ->call('edit', $def->id)
            ->assertSet('form.allowed_calendars', ['bs']);
    }

    public function test_non_date_field_saved_with_calendars_persists_null(): void
    {
        $this->actingAsAdminWithPermission('services.fields.manage');

        Livewire::test(CustomFieldsPage::class)
            ->set('form.label_en', 'Full Name')
            ->set('form.type', 'text')
            ->set('form.allowed_calendars', ['ad', 'bs'])
            ->call('save');

        $def = ServiceFieldDefinition::firstWhere('label_en', 'Full Name');
        $this->assertNotNull($def);
        $this->assertNull($def->allowed_calendars);
    }

    public function test_invalid_calendar_value_is_rejected(): void
    {
        $this->actingAsAdminWithPermission('services.fields.manage');

        Livewire::test(CustomFieldsPage::class)
            ->set('form.label_en', 'Event Date')
            ->set('form.type', 'date')
            ->set('form.allowed_calendars', ['invalid'])
            ->call('save')
            ->assertHasErrors(['form.allowed_calendars.*']);
    }

    private function actingAsAdminWithPermission(string $permissionName): AdminUser
    {
        $admin = AdminUser::factory()->create();

        $permission = Permission::query()->firstOrCreate(
            ['name' => $permissionName],
            [
                'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                'group'        => 'services',
            ],
        );

        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
