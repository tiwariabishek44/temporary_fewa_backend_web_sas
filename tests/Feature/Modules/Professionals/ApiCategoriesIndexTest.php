<?php

namespace Tests\Feature\Modules\Professionals;

use App\Models\AppSetting;
use App\Models\ProfessionalCategory;
use App\Models\ProfessionalFieldDefinition;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ApiCategoriesIndexTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([PreventAccessFromCentralDomains::class, InitializeTenancyByDomainOrSubdomain::class]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.professionals'],
            ['value_bool' => true]
        );
    }

    public function test_returns_only_public_visible_field_definitions(): void
    {
        $cat = ProfessionalCategory::factory()->create();
        ProfessionalFieldDefinition::factory()->create(['professional_category_id' => $cat->id, 'key' => 'pub',     'public_visible' => true]);
        ProfessionalFieldDefinition::factory()->create(['professional_category_id' => $cat->id, 'key' => 'private', 'public_visible' => false]);

        $resp = $this->getJson('/api/v1/professional-categories')->assertOk();

        $keys = collect($resp->json('data.items.0.fields'))->pluck('key')->all();
        $this->assertContains('pub', $keys);
        $this->assertNotContains('private', $keys);
    }
}
