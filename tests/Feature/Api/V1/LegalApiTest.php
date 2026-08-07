<?php

namespace Tests\Feature\Api\V1;

use App\Models\AppSetting;
use App\Models\LegalCategory;
use App\Models\LegalDocument;
use App\Support\Settings\Settings;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class LegalApiTest extends TestCase
{
    use RefreshTwoDatabases;

    protected function setUp(): void
    {
        parent::setUp();

        // The test host (localhost) is in tenancy.central_domains, so skip the
        // tenancy guards — matching the pattern used by RecallNoticeIndexTest etc.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        // Ensure the legal_documents module is enabled by default for all tests.
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.legal_documents'],
            ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }

    public function test_categories_endpoint_returns_active_categories_with_published_counts(): void
    {
        $category = LegalCategory::factory()->create();

        LegalDocument::factory()->published()->create(['legal_category_id' => $category->id]);
        LegalDocument::factory()->draft()->create(['legal_category_id' => $category->id]);

        $response = $this->getJson('/api/v1/legal/categories');

        $response->assertOk()
            ->assertJsonPath('data.items.0.slug', $category->slug)
            ->assertJsonPath('data.items.0.published_document_count', 1);
    }

    public function test_documents_endpoint_lists_only_published_and_paginates(): void
    {
        $category = LegalCategory::factory()->create();

        LegalDocument::factory()->published()->create(['legal_category_id' => $category->id]);
        LegalDocument::factory()->draft()->create(['legal_category_id' => $category->id]);

        $response = $this->getJson('/api/v1/legal/categories/'.$category->slug.'/documents');

        $response->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonStructure(['meta' => ['next_cursor']]);
    }

    public function test_document_detail_returns_body_and_attachments(): void
    {
        $category = LegalCategory::factory()->create();
        $document = LegalDocument::factory()->published()->create([
            'legal_category_id' => $category->id,
            'body_en' => '<p>Hello</p>',
        ]);

        $response = $this->getJson('/api/v1/legal/documents/'.$document->slug);

        $response->assertOk()
            ->assertJsonPath('data.slug', $document->slug)
            ->assertJsonPath('data.body_en', '<p>Hello</p>')
            ->assertJsonStructure(['data' => ['attachments', 'category']]);
    }

    public function test_draft_document_detail_returns_404(): void
    {
        $category = LegalCategory::factory()->create();
        $document = LegalDocument::factory()->draft()->create(['legal_category_id' => $category->id]);

        $this->getJson('/api/v1/legal/documents/'.$document->slug)
            ->assertNotFound();
    }

    public function test_returns_403_when_module_disabled(): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.legal_documents'],
            ['value_bool' => false, 'value_string' => null, 'value_int' => null, 'value_json' => null]
        );
        Settings::flushCache();

        // CheckModuleEnabled returns 403 for JSON/API requests
        $this->getJson('/api/v1/legal/categories')->assertForbidden();
    }
}
