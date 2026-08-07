<?php

namespace Tests\Feature\Modules\Professionals;

use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\ProfessionalCategory;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CategoryFieldCreateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([PreventAccessFromCentralDomains::class, InitializeTenancyByDomainOrSubdomain::class]);
        session()->start();
    }

    public function test_admin_can_add_a_field_definition_to_a_category(): void
    {
        $cat = ProfessionalCategory::factory()->create();
        $perm = Permission::firstOrCreate(['name' => 'professionals.manage'], ['display_name' => 'Manage professionals', 'group' => 'professionals']);
        $admin = AdminUser::factory()->create();
        $admin->permissions()->syncWithoutDetaching([$perm->id]);

        Livewire::actingAs($admin, 'admin')
            ->test(\App\Livewire\Admin\Professionals\ProfessionalFieldDefinitionManager::class, ['categoryId' => $cat->id])
            ->set('newKey', 'specialization')
            ->set('newLabelEn', 'Specialization')
            ->set('newType', 'text')
            ->call('addField')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('professional_field_definitions', [
            'professional_category_id' => $cat->id,
            'key' => 'specialization',
            'type' => 'text',
        ]);
    }
}
