<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Medicines\MedicineForm;
use App\Models\AdminUser;
use App\Models\Company;
use App\Models\Generic;
use App\Models\Medicine;
use App\Models\Permission;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Completing a draft on the MedicineForm: all fields are required, and once
 * filled the medicine can be activated and saved. Save redirects to the list.
 */
class MedicineFormCompleteDraftTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_completing_a_draft_activates_the_medicine(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $company = Company::factory()->create();
        $draft = Medicine::query()->create([
            'name' => 'Draftol',
            'slug' => 'draftol',
            'company_id' => $company->id,
            'is_active' => false,
        ]);

        $generic = Generic::factory()->create();

        Livewire::test(MedicineForm::class, ['id' => $draft->id])
            ->assertSet('is_active', false)
            ->set('strength', '500mg')
            ->set('generic_id', $generic->id)
            ->set('is_active', true)
            ->call('save')
            ->assertHasNoErrors();

        $fresh = $draft->fresh();
        $this->assertTrue($fresh->is_active);
        $this->assertTrue($fresh->isComplete());
        $this->assertSame('500mg', $fresh->strength);

        // Ticking Active must actually PUBLISH it. Without this, scopePublished()
        // would keep the brand off the public site and the API, and the admin
        // would have "activated" nothing.
        $this->assertSame(Medicine::STATUS_PUBLISHED, $fresh->status);
        $this->assertSame(Medicine::SOURCE_ADMIN, $fresh->source);
    }

    public function test_cannot_save_a_draft_with_missing_required_fields(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $company = Company::factory()->create();
        $draft = Medicine::query()->create([
            'name' => 'Draftol',
            'slug' => 'draftol',
            'company_id' => $company->id,
            'is_active' => false,
        ]);

        Livewire::test(MedicineForm::class, ['id' => $draft->id])
            ->set('is_active', true)
            ->call('save')
            ->assertHasErrors(['strength', 'generic_id']);

        $this->assertFalse($draft->fresh()->is_active);
    }

    public function test_save_redirects_to_the_medicines_list(): void
    {
        $this->actingAsAdminWithPermissions(['medicines.manage']);

        $company = Company::factory()->create();
        $generic = Generic::factory()->create();

        Livewire::test(MedicineForm::class)
            ->set('name', 'Newone')
            ->set('strength', '500mg')
            ->set('company_id', $company->id)
            ->set('generic_id', $generic->id)
            ->call('save')
            ->assertRedirect(route('admin.medicines.index', ['tab' => 'medicines']));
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
                    'group' => 'medicines',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
