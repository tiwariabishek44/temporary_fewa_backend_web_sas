<?php

namespace Tests\Feature\Admin\Training;

use App\Livewire\Admin\Training\CategoryForm;
use App\Livewire\Admin\Training\TrainingForm;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\Training;
use App\Models\TrainingCategory;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The training program and category forms must return to the tabbed training
 * index (correct tab) after a successful save.
 */
class TrainingFormRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_training_save_redirects_to_programs_tab(): void
    {
        $this->actingAsAdminWithPermissions(['training.manage']);

        $category = TrainingCategory::factory()->create();

        Livewire::test(TrainingForm::class)
            ->set('training_category_id', $category->id)
            ->set('title_en', 'Pharmacology 101')
            ->set('access_tier', 'member')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.training.index', ['tab' => 'programs']));

        $this->assertDatabaseHas('trainings', ['title_en' => 'Pharmacology 101']);
    }

    public function test_category_save_redirects_to_categories_tab(): void
    {
        $this->actingAsAdminWithPermissions(['training.manage']);

        Livewire::test(CategoryForm::class)
            ->set('name_en', 'Clinical Skills')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.training.index', ['tab' => 'categories']));

        $this->assertDatabaseHas('training_categories', ['name_en' => 'Clinical Skills']);
    }

    /** @param list<string> $permissions */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $permissionName)),
                    'group' => 'training',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
