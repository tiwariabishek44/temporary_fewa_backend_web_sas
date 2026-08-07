<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Professionals\ProfessionalCategoryCreate;
use App\Livewire\Admin\Professionals\ProfessionalCategoryEdit;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\ProfessionalCategory;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Covers the ProfessionalCategory create flow (happy path + duplicate-key
 * validation) and the ProfessionalCategoryEdit uniqueness-rule fix.
 */
class ProfessionalCategoryCreateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_create_persists_category_and_redirects_to_categories_tab(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        Livewire::test(ProfessionalCategoryCreate::class)
            ->set('key', 'pharmacist')
            ->set('name_en', 'Pharmacist')
            ->set('name_ne', 'फार्मासिस्ट')
            ->set('description_en', 'Licensed pharmacist')
            ->set('description_ne', 'इजाजतपत्र प्राप्त फार्मासिस्ट')
            ->set('position', 3)
            ->set('is_active', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('notify', type: 'success', message: __('professionals.category_created'))
            ->assertRedirect(route('admin.professionals.index', ['tab' => 'categories']));

        $this->assertDatabaseHas('professional_categories', [
            'key' => 'pharmacist',
            'name_en' => 'Pharmacist',
            'name_ne' => 'फार्मासिस्ट',
            'description_en' => 'Licensed pharmacist',
            'description_ne' => 'इजाजतपत्र प्राप्त फार्मासिस्ट',
            'position' => 3,
            'is_active' => 1,
        ]);
    }

    public function test_create_rejects_duplicate_key(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        ProfessionalCategory::factory()->create(['key' => 'doctor']);

        Livewire::test(ProfessionalCategoryCreate::class)
            ->set('key', 'doctor')
            ->set('name_en', 'Doctor')
            ->call('save')
            ->assertHasErrors(['key' => 'unique']);

        $this->assertSame(1, ProfessionalCategory::query()->where('key', 'doctor')->count());
    }

    public function test_create_requires_key_and_name_en(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        Livewire::test(ProfessionalCategoryCreate::class)
            ->set('key', '')
            ->set('name_en', '')
            ->call('save')
            ->assertHasErrors([
                'key' => 'required',
                'name_en' => 'required',
            ]);
    }

    public function test_edit_rejects_duplicate_key_of_another_category(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        $taken = ProfessionalCategory::factory()->create(['key' => 'nurse']);
        $editing = ProfessionalCategory::factory()->create(['key' => 'lab_tech']);

        Livewire::test(ProfessionalCategoryEdit::class, ['id' => $editing->id])
            ->set('key', $taken->key)
            ->call('save')
            ->assertHasErrors(['key' => 'unique']);

        $this->assertSame('lab_tech', $editing->fresh()->key);
    }

    public function test_edit_allows_saving_same_record_with_unchanged_key(): void
    {
        $this->actingAsAdminWithPermissions(['professionals.view', 'professionals.manage']);

        $category = ProfessionalCategory::factory()->create([
            'key' => 'surgeon',
            'name_en' => 'Surgeon',
        ]);

        Livewire::test(ProfessionalCategoryEdit::class, ['id' => $category->id])
            ->set('name_en', 'Senior Surgeon')
            ->set('description_ne', 'वरिष्ठ शल्यचिकित्सक')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('notify', type: 'success', message: __('professionals.category_updated'))
            ->assertRedirect(route('admin.professionals.index', ['tab' => 'categories']));

        $fresh = $category->fresh();
        $this->assertSame('Senior Surgeon', $fresh->name_en);
        $this->assertSame('वरिष्ठ शल्यचिकित्सक', $fresh->description_ne);
        $this->assertSame('surgeon', $fresh->key);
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
