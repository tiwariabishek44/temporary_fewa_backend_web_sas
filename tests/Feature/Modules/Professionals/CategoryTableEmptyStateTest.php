<?php

namespace Tests\Feature\Modules\Professionals;

use App\Livewire\Admin\Professionals\ProfessionalCategoryTable;
use App\Models\ProfessionalCategory;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class CategoryTableEmptyStateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    public function test_renders_empty_state_when_no_categories(): void
    {
        Livewire::test(ProfessionalCategoryTable::class)
            ->assertOk()
            ->assertSee(__('professionals.no_categories_found'));
    }

    public function test_renders_categories_when_present(): void
    {
        ProfessionalCategory::factory()->create(['name_en' => 'Cardiology']);

        Livewire::test(ProfessionalCategoryTable::class)
            ->assertOk()
            ->assertSee('Cardiology')
            ->assertDontSee(__('professionals.no_categories_found'));
    }
}
