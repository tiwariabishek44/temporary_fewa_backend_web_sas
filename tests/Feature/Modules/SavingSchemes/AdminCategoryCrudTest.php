<?php

namespace Tests\Feature\Modules\SavingSchemes;

use App\Livewire\Admin\SavingSchemes\SavingSchemeCategoryForm;
use App\Livewire\Admin\SavingSchemes\SavingSchemeCategoryTable;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AdminCategoryCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_create_category(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view', 'saving_schemes.create']);

        Livewire::test(SavingSchemeCategoryForm::class)
            ->set('name_en', 'Fixed')
            ->set('name_ne', 'मुद्दती')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('saving_scheme_categories', ['name_en' => 'Fixed', 'name_ne' => 'मुद्दती']);
    }

    public function test_delete_category_with_schemes_is_blocked(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view', 'saving_schemes.delete']);
        $cat = SavingSchemeCategory::factory()->create();
        SavingScheme::factory()->for($cat, 'category')->create();

        Livewire::test(SavingSchemeCategoryTable::class)
            ->call('delete', $cat->id);

        $this->assertDatabaseHas('saving_scheme_categories', ['id' => $cat->id]); // not deleted
    }

    public function test_delete_category_with_soft_deleted_scheme_is_blocked(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view', 'saving_schemes.delete']);
        $cat = SavingSchemeCategory::factory()->create();
        $scheme = SavingScheme::factory()->for($cat, 'category')->create();
        $scheme->delete(); // soft delete

        Livewire::test(SavingSchemeCategoryTable::class)->call('delete', $cat->id);

        $this->assertDatabaseHas('saving_scheme_categories', ['id' => $cat->id]); // still there, no 500
    }

    public function test_delete_empty_category_succeeds(): void
    {
        $this->actingAsAdminWithPermissions(['saving_schemes.view', 'saving_schemes.delete']);
        $cat = SavingSchemeCategory::factory()->create();

        Livewire::test(SavingSchemeCategoryTable::class)
            ->call('delete', $cat->id);

        $this->assertDatabaseMissing('saving_scheme_categories', ['id' => $cat->id]);
    }

    /** @param list<string> $permissions */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();
        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $name],
                ['display_name' => ucfirst(str_replace(['.', '_'], ' ', $name)), 'group' => 'saving_schemes'],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }
        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
