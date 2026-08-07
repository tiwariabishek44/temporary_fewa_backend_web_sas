<?php

namespace Tests\Feature\Modules\SavingSchemes;

use App\Http\Controllers\Api\V1\SavingSchemes\ApiSavingSchemeCategoryController;
use App\Http\Controllers\Api\V1\SavingSchemes\ApiSavingSchemeController;
use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ApiSavingSchemeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_index_returns_only_public_visible_with_envelope(): void
    {
        $cat = SavingSchemeCategory::factory()->create();
        $visible = SavingScheme::factory()->for($cat, 'category')->create(['is_published' => true, 'status' => 'active', 'name_en' => 'Public One']);
        SavingScheme::factory()->for($cat, 'category')->create(['is_published' => false, 'status' => 'active']);
        SavingScheme::factory()->for($cat, 'category')->create(['is_published' => true, 'status' => 'draft']);

        $response = (new ApiSavingSchemeController)->index(new Request);
        $payload = $response->getData(true);

        $this->assertArrayHasKey('data', $payload);
        $this->assertArrayHasKey('items', $payload['data']);
        $this->assertArrayHasKey('meta', $payload);
        $this->assertNull($payload['error']);
        $this->assertCount(1, $payload['data']['items']);
        $this->assertSame($visible->id, $payload['data']['items'][0]['id']);
        $this->assertSame('Public One', $payload['data']['items'][0]['name_en']);
        $this->assertArrayHasKey('next_cursor', $payload['meta']);
    }

    public function test_index_filters_by_category_and_q(): void
    {
        $catA = SavingSchemeCategory::factory()->create();
        $catB = SavingSchemeCategory::factory()->create();
        $a = SavingScheme::factory()->for($catA, 'category')->create(['is_published' => true, 'status' => 'active', 'name_en' => 'Alpha']);
        SavingScheme::factory()->for($catB, 'category')->create(['is_published' => true, 'status' => 'active', 'name_en' => 'Beta']);

        $byCat = (new ApiSavingSchemeController)->index(Request::create('/', 'GET', ['category' => $catA->id]))->getData(true);
        $this->assertSame([$a->id], array_column($byCat['data']['items'], 'id'));

        $byQ = (new ApiSavingSchemeController)->index(Request::create('/', 'GET', ['q' => 'Alpha']))->getData(true);
        $this->assertSame([$a->id], array_column($byQ['data']['items'], 'id'));
    }

    public function test_show_returns_scheme_with_category(): void
    {
        $cat = SavingSchemeCategory::factory()->create(['name_en' => 'Fixed']);
        $scheme = SavingScheme::factory()->for($cat, 'category')->create(['is_published' => true, 'status' => 'active']);

        $payload = (new ApiSavingSchemeController)->show($scheme->id)->getData(true);

        $this->assertSame($scheme->id, $payload['data']['id']);
        $this->assertSame('Fixed', $payload['data']['category']['name_en']);
    }

    public function test_show_404_when_not_public(): void
    {
        $scheme = SavingScheme::factory()->for(SavingSchemeCategory::factory(), 'category')->create(['is_published' => false]);

        $this->expectException(NotFoundHttpException::class);
        (new ApiSavingSchemeController)->show($scheme->id);
    }

    public function test_categories_index_returns_active_only(): void
    {
        $active = SavingSchemeCategory::factory()->create(['is_active' => true, 'name_en' => 'Active Cat']);
        SavingSchemeCategory::factory()->create(['is_active' => false]);

        $payload = (new ApiSavingSchemeCategoryController)->index()->getData(true);

        $this->assertCount(1, $payload['data']['items']);
        $this->assertSame($active->id, $payload['data']['items'][0]['id']);
    }
}
