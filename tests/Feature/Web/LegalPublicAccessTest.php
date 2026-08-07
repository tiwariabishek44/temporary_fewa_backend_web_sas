<?php

namespace Tests\Feature\Web;

use App\Models\AppSetting;
use App\Models\File;
use App\Models\LegalCategory;
use App\Models\LegalDocument;
use App\Models\LegalDocumentAttachment;
use App\Support\Settings\Settings;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class LegalPublicAccessTest extends TestCase
{
    use RefreshTwoDatabases;

    protected function setUp(): void
    {
        parent::setUp();

        // The test host (localhost) is in tenancy.central_domains, so skip the
        // tenancy guards — matching the pattern used by LegalApiTest etc.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    private function setModuleEnabled(bool $enabled): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.legal_documents'],
            ['value_bool' => $enabled, 'value_string' => null, 'value_int' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }

    public function test_index_returns_200_when_module_enabled(): void
    {
        $this->setModuleEnabled(true);

        $this->get('/legal')->assertOk();
    }

    public function test_index_returns_404_when_module_disabled(): void
    {
        $this->setModuleEnabled(false);

        // CheckModuleEnabled aborts 404 (not 403) for web/non-JSON requests.
        $this->get('/legal')->assertNotFound();
    }

    public function test_published_document_is_viewable_and_draft_is_404(): void
    {
        $this->setModuleEnabled(true);

        $category = LegalCategory::factory()->create();

        $published = LegalDocument::factory()->published()->create([
            'legal_category_id' => $category->id,
            'title_en' => 'Anti-Money Laundering Policy',
        ]);

        $draft = LegalDocument::factory()->draft()->create([
            'legal_category_id' => $category->id,
            'title_en' => 'Unpublished Draft Policy',
        ]);

        $this->get('/legal/'.$published->slug)
            ->assertOk()
            ->assertSee('Anti-Money Laundering Policy', false);

        $this->get('/legal/'.$draft->slug)->assertNotFound();
    }

    public function test_document_with_attachment_renders_book_reader(): void
    {
        $this->setModuleEnabled(true);

        $category = LegalCategory::factory()->create();

        $document = LegalDocument::factory()->published()->create([
            'legal_category_id' => $category->id,
            'title_en' => 'Reader Policy',
        ]);

        $file = File::factory()->create([
            'mime_type' => 'application/pdf',
            'collection' => 'legal-attachments',
        ]);

        LegalDocumentAttachment::query()->create([
            'legal_document_id' => $document->id,
            'file_id' => $file->id,
            'order_index' => 0,
        ]);

        $this->get('/legal/'.$document->slug)
            ->assertOk()
            ->assertSee('data-book-reader', false)
            ->assertSee('data-reader-type="pdf"', false);
    }

    public function test_page_title_ampersand_is_single_escaped(): void
    {
        $this->setModuleEnabled(true);

        $response = $this->get('/legal')->assertOk();

        // The module title "Compliance & Regulation" must render with exactly
        // one HTML escape of the ampersand — never the double-escaped form.
        $response->assertSee('Compliance &amp; Regulation', false);
        $response->assertDontSee('&amp;amp;', false);
    }
}
