<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Models\Domain;
use App\Models\Tenant;
use App\Models\TenantLegalDocument;
use App\Support\Legal\LegalTemplateRenderer;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Unit coverage for the legal-template renderer + seeder:
 *   - name/email/website/date substitution into the Blade templates,
 *   - Purifier richtext keeps the allow-listed tags and strips the rest,
 *   - email / website conditional lines render only when the value exists,
 *   - seedFor() fills empties, skips authored bodies, and --force overwrites.
 */
class LegalTemplateRendererTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        $this->tenant = $this->createTestTenant('renderco');
    }

    // -- render(): substitution -------------------------------------------------

    public function test_render_substitutes_org_name_into_privacy(): void
    {
        $this->tenant->name = 'Acme Cooperative';
        $this->tenant->save();

        $html = LegalTemplateRenderer::render(TenantLegalDocument::TYPE_PRIVACY, $this->tenant);

        $this->assertStringContainsString('Acme Cooperative', $html);
        $this->assertStringContainsString('Privacy Policy', $html);
    }

    public function test_render_substitutes_org_name_into_terms(): void
    {
        $this->tenant->name = 'Acme Cooperative';
        $this->tenant->save();

        $html = LegalTemplateRenderer::render(TenantLegalDocument::TYPE_TERMS, $this->tenant);

        $this->assertStringContainsString('Acme Cooperative', $html);
    }

    public function test_render_falls_back_to_generic_org_name_when_blank(): void
    {
        $this->tenant->name = '';
        $this->tenant->save();

        $html = LegalTemplateRenderer::render(TenantLegalDocument::TYPE_PRIVACY, $this->tenant);

        $this->assertStringContainsString('this organization', $html);
    }

    public function test_render_includes_last_updated_date(): void
    {
        $html = LegalTemplateRenderer::render(TenantLegalDocument::TYPE_PRIVACY, $this->tenant);

        $this->assertStringContainsString(now()->format('Y-m-d'), $html);
    }

    // -- render(): Purifier survival -------------------------------------------

    public function test_render_output_only_contains_allowed_tags(): void
    {
        $html = LegalTemplateRenderer::render(TenantLegalDocument::TYPE_PRIVACY, $this->tenant);

        // Allowed richtext tags appear …
        $this->assertMatchesRegularExpression('/<h2[\s>]/', $html);
        $this->assertMatchesRegularExpression('/<p[\s>]/', $html);
        $this->assertMatchesRegularExpression('/<ul[\s>]/', $html);
        $this->assertMatchesRegularExpression('/<li[\s>]/', $html);
        $this->assertMatchesRegularExpression('/<strong[\s>]/', $html);

        // … and no scripts/styles/iframes survive sanitization.
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<style', $html);
        $this->assertStringNotContainsString('<iframe', $html);
    }

    // -- render(): email / website conditional lines ----------------------------

    public function test_render_includes_email_when_admin_email_present(): void
    {
        $this->tenant->admin_email = 'contact@renderco.test';
        $this->tenant->save();

        $html = LegalTemplateRenderer::render(TenantLegalDocument::TYPE_PRIVACY, $this->tenant);

        $this->assertStringContainsString('contact@renderco.test', $html);
    }

    public function test_render_omits_email_line_when_admin_email_blank(): void
    {
        // admin_email is NOT NULL at the DB level; the renderer treats a blank
        // value as "no contact email", so set it in-memory to a blank string.
        $this->tenant->admin_email = '';

        $html = LegalTemplateRenderer::render(TenantLegalDocument::TYPE_PRIVACY, $this->tenant);

        $this->assertStringNotContainsString('by email at', $html);
        $this->assertStringNotContainsString('mailto:', $html);
    }

    public function test_render_includes_website_when_domain_present(): void
    {
        config(['app.domain' => 'fewaoms.com']);
        Domain::create([
            'tenant_id' => $this->tenant->getKey(),
            'domain' => 'renderco.example.org',
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);
        $this->tenant->load('domains');

        $html = LegalTemplateRenderer::render(TenantLegalDocument::TYPE_PRIVACY, $this->tenant);

        $this->assertStringContainsString('https://renderco.example.org', $html);
    }

    public function test_render_omits_website_clause_when_no_domain(): void
    {
        $html = LegalTemplateRenderer::render(TenantLegalDocument::TYPE_PRIVACY, $this->tenant);

        // No domain on record → no https:// website reference should appear.
        $this->assertStringNotContainsString('https://', $html);
        $this->assertStringNotContainsString('account-deletion', $html);
    }

    // -- seedFor(): write empties, skip authored, --force overwrites -----------

    public function test_seed_for_writes_both_documents_when_empty(): void
    {
        $written = LegalTemplateRenderer::seedFor($this->tenant);

        $this->assertEqualsCanonicalizing(TenantLegalDocument::TYPES, $written);

        foreach (TenantLegalDocument::TYPES as $type) {
            $body = TenantLegalDocument::bodyFor($this->tenant->getKey(), $type);
            $this->assertNotNull($body);
            $this->assertNotSame('', trim((string) $body));
        }

        $this->assertSame(2, TenantLegalDocument::query()
            ->where('tenant_id', $this->tenant->getKey())->count());
    }

    public function test_seed_for_substitutes_tenant_name_into_stored_body(): void
    {
        $this->tenant->name = 'Distinctive Org Name 7';
        $this->tenant->save();

        LegalTemplateRenderer::seedFor($this->tenant);

        $body = TenantLegalDocument::bodyFor($this->tenant->getKey(), TenantLegalDocument::TYPE_PRIVACY);
        $this->assertStringContainsString('Distinctive Org Name 7', (string) $body);
    }

    public function test_seed_for_skips_a_type_that_already_has_an_authored_body(): void
    {
        TenantLegalDocument::create([
            'tenant_id' => $this->tenant->getKey(),
            'type' => TenantLegalDocument::TYPE_PRIVACY,
            'body' => '<p>Hand-authored privacy body.</p>',
        ]);

        $written = LegalTemplateRenderer::seedFor($this->tenant);

        // Only terms gets written; privacy is left untouched.
        $this->assertSame([TenantLegalDocument::TYPE_TERMS], $written);
        $this->assertSame(
            '<p>Hand-authored privacy body.</p>',
            TenantLegalDocument::bodyFor($this->tenant->getKey(), TenantLegalDocument::TYPE_PRIVACY),
        );
    }

    public function test_seed_for_treats_blank_body_as_empty_and_overwrites_it(): void
    {
        TenantLegalDocument::create([
            'tenant_id' => $this->tenant->getKey(),
            'type' => TenantLegalDocument::TYPE_PRIVACY,
            'body' => '   ',
        ]);

        $written = LegalTemplateRenderer::seedFor($this->tenant);

        $this->assertContains(TenantLegalDocument::TYPE_PRIVACY, $written);
        $body = TenantLegalDocument::bodyFor($this->tenant->getKey(), TenantLegalDocument::TYPE_PRIVACY);
        $this->assertStringContainsString('Privacy Policy', (string) $body);
    }

    public function test_seed_for_is_idempotent_and_does_not_duplicate_rows(): void
    {
        LegalTemplateRenderer::seedFor($this->tenant);
        $written = LegalTemplateRenderer::seedFor($this->tenant);

        $this->assertSame([], $written);
        $this->assertSame(2, TenantLegalDocument::query()
            ->where('tenant_id', $this->tenant->getKey())->count());
    }

    public function test_seed_for_force_overwrites_authored_bodies(): void
    {
        TenantLegalDocument::create([
            'tenant_id' => $this->tenant->getKey(),
            'type' => TenantLegalDocument::TYPE_PRIVACY,
            'body' => '<p>Old authored privacy body.</p>',
        ]);

        $written = LegalTemplateRenderer::seedFor($this->tenant, force: true);

        $this->assertEqualsCanonicalizing(TenantLegalDocument::TYPES, $written);
        $body = TenantLegalDocument::bodyFor($this->tenant->getKey(), TenantLegalDocument::TYPE_PRIVACY);
        $this->assertStringNotContainsString('Old authored privacy body.', (string) $body);
        $this->assertStringContainsString('Privacy Policy', (string) $body);
    }

    public function test_seed_for_sets_updated_by_null(): void
    {
        LegalTemplateRenderer::seedFor($this->tenant);

        $this->assertDatabaseHas('tenant_legal_documents', [
            'tenant_id' => $this->tenant->getKey(),
            'type' => TenantLegalDocument::TYPE_PRIVACY,
            'updated_by' => null,
        ], 'central');
    }
}
