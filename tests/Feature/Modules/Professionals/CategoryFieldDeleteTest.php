<?php

namespace Tests\Feature\Modules\Professionals;

use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\Professional;
use App\Models\ProfessionalCategory;
use App\Models\ProfessionalFieldDefinition;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CategoryFieldDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([PreventAccessFromCentralDomains::class, InitializeTenancyByDomainOrSubdomain::class]);
        session()->start();
    }

    public function test_delete_field_reports_affected_count_and_erases_values(): void
    {
        $cat = ProfessionalCategory::factory()->create();
        $field = ProfessionalFieldDefinition::factory()->create([
            'professional_category_id' => $cat->id,
            'key' => 'specialization',
        ]);
        Professional::factory()->count(3)->create([
            'professional_category_id' => $cat->id,
            'custom_fields' => ['specialization' => 'Pediatrics'],
        ]);

        $perm = Permission::firstOrCreate(['name' => 'professionals.manage'], ['display_name' => 'Manage professionals', 'group' => 'professionals']);
        $admin = AdminUser::factory()->create();
        $admin->permissions()->syncWithoutDetaching([$perm->id]);

        $component = Livewire::actingAs($admin, 'admin')
            ->test(\App\Livewire\Admin\Professionals\ProfessionalFieldDefinitionManager::class, ['categoryId' => $cat->id])
            ->call('confirmDelete', $field->id)
            ->assertSet('deleteAffectedCount', 3)
            ->call('deleteField');

        $this->assertDatabaseMissing('professional_field_definitions', ['id' => $field->id]);

        foreach (Professional::all() as $p) {
            $this->assertArrayNotHasKey('specialization', $p->custom_fields ?? []);
        }
    }
}
