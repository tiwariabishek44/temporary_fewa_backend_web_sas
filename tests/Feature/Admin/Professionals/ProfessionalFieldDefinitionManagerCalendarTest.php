<?php

namespace Tests\Feature\Admin\Professionals;

use App\Livewire\Admin\Professionals\ProfessionalFieldDefinitionManager;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\ProfessionalCategory;
use App\Models\ProfessionalFieldDefinition;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Verifies that the ProfessionalFieldDefinitionManager Livewire component
 * correctly handles the `allowed_calendars` multi-select for date fields.
 */
class ProfessionalFieldDefinitionManagerCalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_date_field_persists_allowed_calendars(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        $category = ProfessionalCategory::factory()->create();

        Livewire::test(ProfessionalFieldDefinitionManager::class, ['categoryId' => $category->id])
            ->set('newKey', 'dob')
            ->set('newLabelEn', 'Date of Birth')
            ->set('newType', 'date')
            ->set('newAllowedCalendars', ['ad', 'bs'])
            ->call('addField')
            ->assertHasNoErrors();

        $field = ProfessionalFieldDefinition::query()
            ->where('professional_category_id', $category->id)
            ->where('key', 'dob')
            ->first();

        $this->assertNotNull($field);
        $this->assertSame(['ad', 'bs'], $field->allowed_calendars);
    }

    public function test_non_date_field_persists_null_allowed_calendars(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        $category = ProfessionalCategory::factory()->create();

        Livewire::test(ProfessionalFieldDefinitionManager::class, ['categoryId' => $category->id])
            ->set('newKey', 'bio')
            ->set('newLabelEn', 'Biography')
            ->set('newType', 'text')
            ->set('newAllowedCalendars', ['ad', 'bs'])
            ->call('addField')
            ->assertHasNoErrors();

        $field = ProfessionalFieldDefinition::query()
            ->where('professional_category_id', $category->id)
            ->where('key', 'bio')
            ->first();

        $this->assertNotNull($field);
        $this->assertNull($field->allowed_calendars);
    }

    public function test_date_field_with_no_calendars_selected_persists_null(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        $category = ProfessionalCategory::factory()->create();

        Livewire::test(ProfessionalFieldDefinitionManager::class, ['categoryId' => $category->id])
            ->set('newKey', 'issued_date')
            ->set('newLabelEn', 'Issued Date')
            ->set('newType', 'date')
            ->set('newAllowedCalendars', [])
            ->call('addField')
            ->assertHasNoErrors();

        $field = ProfessionalFieldDefinition::query()
            ->where('professional_category_id', $category->id)
            ->where('key', 'issued_date')
            ->first();

        $this->assertNotNull($field);
        $this->assertNull($field->allowed_calendars);
    }

    public function test_invalid_calendar_value_is_rejected(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        $category = ProfessionalCategory::factory()->create();

        Livewire::test(ProfessionalFieldDefinitionManager::class, ['categoryId' => $category->id])
            ->set('newKey', 'dob')
            ->set('newLabelEn', 'Date of Birth')
            ->set('newType', 'date')
            ->set('newAllowedCalendars', ['ad', 'invalid'])
            ->call('addField')
            ->assertHasErrors(['newAllowedCalendars.*']);
    }

    public function test_new_allowed_calendars_reset_to_empty_after_add(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        $category = ProfessionalCategory::factory()->create();

        $component = Livewire::test(ProfessionalFieldDefinitionManager::class, ['categoryId' => $category->id])
            ->set('newKey', 'dob')
            ->set('newLabelEn', 'Date of Birth')
            ->set('newType', 'date')
            ->set('newAllowedCalendars', ['ad'])
            ->call('addField')
            ->assertHasNoErrors();

        $component->assertSet('newAllowedCalendars', []);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group' => 'professionals',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
