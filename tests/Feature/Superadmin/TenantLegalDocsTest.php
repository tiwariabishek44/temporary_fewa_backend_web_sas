<?php

declare(strict_types=1);

namespace Tests\Feature\Superadmin;

use App\Http\Controllers\Web\TenantLegalController;
use App\Livewire\Superadmin\Tenants\TenantDetail;
use App\Models\Domain;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use App\Models\TenantLegalDocument;
use App\Support\Legal\LegalDocumentLink;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Covers the per-tenant Legal Documents feature:
 *   1. Superadmin save persists sanitized HTML to the central table.
 *   2. Public controller renders the saved body for the correct tenant.
 *   3. Empty/missing doc → HTTP 200 placeholder (never 404).
 *   4. The public-link builder uses the tenant's primary domain.
 *
 * Tenant HTTP routes 404 in the local test harness (no per-tenant routing), so
 * the public-render assertions invoke the controller directly inside an
 * initialized tenant context — the same pattern as TenantSeoSurfaceTest.
 */
class TenantLegalDocsTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        URL::defaults(['centraldomain' => config('tenancy.central_domains')[0] ?? 'localhost']);
        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $this->tenant = $this->createTestTenant('legalco');

        $this->actingAs(SuperadminUser::create([
            'name' => 'Sup', 'email' => 'sup@b.c',
            'password' => bcrypt('x'), 'is_active' => true,
        ]), 'superadmin');
    }

    // -- 1. Save persists + sanitizes ---------------------------------------

    public function test_save_privacy_persists_and_strips_script_payload(): void
    {
        $payload = '<h2>Privacy</h2><p>We respect you.</p><script>alert(1)</script>';

        // The DB write is the contract here; session-flash assertions are
        // unreliable in this local test env (cf. DomainsPaneTest / ThemeTabTest).
        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->set('activeTab', 'legal')
            ->set('legalPrivacyBody', $payload)
            ->call('savePrivacy');

        $stored = TenantLegalDocument::bodyFor($this->tenant->getKey(), TenantLegalDocument::TYPE_PRIVACY);

        $this->assertNotNull($stored);
        $this->assertStringNotContainsString('<script', $stored);
        $this->assertStringNotContainsString('alert(1)', $stored);
        $this->assertStringContainsString('We respect you.', $stored);

        $this->assertDatabaseHas('tenant_legal_documents', [
            'tenant_id' => $this->tenant->getKey(),
            'type' => TenantLegalDocument::TYPE_PRIVACY,
        ], 'central');
    }

    public function test_save_terms_persists_and_strips_script_payload(): void
    {
        $payload = '<p>Terms apply.</p><script>steal()</script>';

        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->set('activeTab', 'legal')
            ->set('legalTermsBody', $payload)
            ->call('saveTerms');

        $stored = TenantLegalDocument::bodyFor($this->tenant->getKey(), TenantLegalDocument::TYPE_TERMS);

        $this->assertNotNull($stored);
        $this->assertStringNotContainsString('<script', $stored);
        $this->assertStringNotContainsString('steal()', $stored);
        $this->assertStringContainsString('Terms apply.', $stored);
    }

    public function test_save_rejects_oversize_body_with_validation_error(): void
    {
        $oversize = str_repeat('a', TenantDetail::LEGAL_BODY_MAX + 1);

        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->set('activeTab', 'legal')
            ->set('legalPrivacyBody', $oversize)
            ->call('savePrivacy')
            ->assertHasErrors(['legalPrivacyBody' => 'max']);

        // Nothing persisted — the validation failure short-circuits the save.
        $this->assertDatabaseMissing('tenant_legal_documents', [
            'tenant_id' => $this->tenant->getKey(),
            'type' => TenantLegalDocument::TYPE_PRIVACY,
        ], 'central');
    }

    public function test_save_terms_rejects_oversize_body(): void
    {
        $oversize = str_repeat('b', TenantDetail::LEGAL_BODY_MAX + 1);

        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->set('activeTab', 'legal')
            ->set('legalTermsBody', $oversize)
            ->call('saveTerms')
            ->assertHasErrors(['legalTermsBody' => 'max']);
    }

    public function test_save_is_idempotent_per_tenant_type(): void
    {
        $component = Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->set('activeTab', 'legal');

        $component->set('legalPrivacyBody', '<p>First</p>')->call('savePrivacy');
        $component->set('legalPrivacyBody', '<p>Second</p>')->call('savePrivacy');

        $count = TenantLegalDocument::query()
            ->where('tenant_id', $this->tenant->getKey())
            ->where('type', TenantLegalDocument::TYPE_PRIVACY)
            ->count();

        $this->assertSame(1, $count);
        $this->assertStringContainsString('Second', (string) TenantLegalDocument::bodyFor($this->tenant->getKey(), TenantLegalDocument::TYPE_PRIVACY));
    }

    // -- 2. Public route renders saved body ---------------------------------

    public function test_public_privacy_renders_saved_body_for_current_tenant(): void
    {
        TenantLegalDocument::create([
            'tenant_id' => $this->tenant->getKey(),
            'type' => TenantLegalDocument::TYPE_PRIVACY,
            'body' => '<h2>Our Privacy Policy</h2><p>Distinctive body text 42.</p>',
        ]);

        try {
            tenancy()->initialize($this->tenant);

            $response = (new TenantLegalController)->privacy();
            $html = $response->render();

            $this->assertStringContainsString('Distinctive body text 42.', $html);
            $this->assertStringContainsString('Our Privacy Policy', $html);
        } finally {
            tenancy()->end();
        }
    }

    public function test_public_terms_renders_saved_body_for_current_tenant(): void
    {
        TenantLegalDocument::create([
            'tenant_id' => $this->tenant->getKey(),
            'type' => TenantLegalDocument::TYPE_TERMS,
            'body' => '<p>Unique terms marker 99.</p>',
        ]);

        try {
            tenancy()->initialize($this->tenant);

            $html = (new TenantLegalController)->terms()->render();

            $this->assertStringContainsString('Unique terms marker 99.', $html);
        } finally {
            tenancy()->end();
        }
    }

    public function test_public_render_is_scoped_to_the_current_tenant(): void
    {
        // Author a doc for legalco, then render under a different tenant — the
        // other tenant must NOT see legalco's body.
        TenantLegalDocument::create([
            'tenant_id' => $this->tenant->getKey(),
            'type' => TenantLegalDocument::TYPE_PRIVACY,
            'body' => '<p>Secret legalco body.</p>',
        ]);

        $other = $this->createTestTenant('otherco');

        try {
            tenancy()->initialize($other);

            $html = (new TenantLegalController)->privacy()->render();

            $this->assertStringNotContainsString('Secret legalco body.', $html);
        } finally {
            tenancy()->end();
        }
    }

    // -- 3. Empty/missing → 200 placeholder ---------------------------------

    public function test_public_privacy_returns_placeholder_when_missing(): void
    {
        try {
            tenancy()->initialize($this->tenant);

            $response = (new TenantLegalController)->privacy();
            $html = $response->render();

            // A View (not a redirect/abort) is the success path; assert it
            // renders the placeholder rather than any saved body.
            $this->assertStringContainsString('not been published yet', $html);
        } finally {
            tenancy()->end();
        }
    }

    public function test_public_terms_returns_placeholder_when_body_is_blank(): void
    {
        TenantLegalDocument::create([
            'tenant_id' => $this->tenant->getKey(),
            'type' => TenantLegalDocument::TYPE_TERMS,
            'body' => '   ', // whitespace-only counts as not published
        ]);

        try {
            tenancy()->initialize($this->tenant);

            $html = (new TenantLegalController)->terms()->render();

            $this->assertStringContainsString('not been published yet', $html);
        } finally {
            tenancy()->end();
        }
    }

    // -- 4. Public-link builder uses primary domain -------------------------

    public function test_link_builder_uses_primary_domain(): void
    {
        Domain::create([
            'tenant_id' => $this->tenant->getKey(),
            'domain' => 'legalco.example.com',
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);

        $this->tenant->load('domains');

        $this->assertSame(
            'https://legalco.example.com/legal/privacy-policy',
            LegalDocumentLink::urlFor($this->tenant, TenantLegalDocument::TYPE_PRIVACY),
        );
        $this->assertSame(
            'https://legalco.example.com/legal/terms-and-conditions',
            LegalDocumentLink::urlFor($this->tenant, TenantLegalDocument::TYPE_TERMS),
        );
    }

    public function test_link_builder_prefers_primary_over_other_domains(): void
    {
        Domain::create([
            'tenant_id' => $this->tenant->getKey(),
            'domain' => 'secondary.example.com',
            'is_primary' => false,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);
        Domain::create([
            'tenant_id' => $this->tenant->getKey(),
            'domain' => 'primary.example.com',
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);

        $this->tenant->load('domains');

        $this->assertSame(
            'https://primary.example.com/legal/privacy-policy',
            LegalDocumentLink::urlFor($this->tenant, TenantLegalDocument::TYPE_PRIVACY),
        );
    }

    public function test_link_builder_returns_null_without_any_domain(): void
    {
        $this->assertNull(LegalDocumentLink::urlFor($this->tenant, TenantLegalDocument::TYPE_PRIVACY));
    }

    public function test_link_builder_expands_bare_subdomain_label_to_fqdn(): void
    {
        // Regression: a bare subdomain LABEL (no dot, e.g. "test") is the
        // standard primary-domain storage shape. It MUST be expanded to
        // "<label>.<app.domain>" — not emitted as the malformed "https://test/...".
        config(['app.domain' => 'fewaoms.com']);

        Domain::create([
            'tenant_id' => $this->tenant->getKey(),
            'domain' => 'test', // bare label, as stored for subdomains
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);

        $this->tenant->load('domains');

        $url = LegalDocumentLink::urlFor($this->tenant, TenantLegalDocument::TYPE_PRIVACY);

        $this->assertSame('https://test.fewaoms.com/legal/privacy-policy', $url);
        $this->assertStringNotContainsString('https://test/', (string) $url);
    }

    public function test_link_builder_prefers_verified_fqdn_over_bare_label(): void
    {
        // When both a bare-label subdomain row and a verified custom FQDN exist,
        // the canonical-eligible primary FQDN must win — and never collapse to a
        // bare-label URL.
        config(['app.domain' => 'fewaoms.com']);

        // Bare label, not primary.
        Domain::create([
            'tenant_id' => $this->tenant->getKey(),
            'domain' => 'test',
            'is_primary' => false,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);
        // Verified custom FQDN, primary + canonical-eligible.
        Domain::create([
            'tenant_id' => $this->tenant->getKey(),
            'domain' => 'legal.acme.org',
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);

        $this->tenant->load('domains');

        $this->assertSame(
            'https://legal.acme.org/legal/privacy-policy',
            LegalDocumentLink::urlFor($this->tenant, TenantLegalDocument::TYPE_PRIVACY),
        );
    }

    public function test_link_builder_is_always_a_valid_absolute_https_fqdn(): void
    {
        // The copied link must be a valid absolute HTTPS URL with a dotted host
        // on both real and test tenants (the whole point of the feature).
        config(['app.domain' => 'fewaoms.com']);

        Domain::create([
            'tenant_id' => $this->tenant->getKey(),
            'domain' => 'legalco', // bare label
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);

        $this->tenant->load('domains');

        $url = (string) LegalDocumentLink::urlFor($this->tenant, TenantLegalDocument::TYPE_TERMS);

        $this->assertMatchesRegularExpression('#^https://[a-z0-9.-]+\.[a-z]{2,}/legal/terms-and-conditions$#', $url);
    }

    // -- Tab wiring sanity --------------------------------------------------

    public function test_legal_tab_hydrates_bodies_on_switch(): void
    {
        TenantLegalDocument::create([
            'tenant_id' => $this->tenant->getKey(),
            'type' => TenantLegalDocument::TYPE_PRIVACY,
            'body' => '<p>Hydrated privacy.</p>',
        ]);

        Livewire::test(TenantDetail::class, ['tenant' => $this->tenant])
            ->call('switchTab', 'legal')
            ->assertSet('legalLoaded', true)
            ->assertSet('legalPrivacyBody', '<p>Hydrated privacy.</p>');
    }

    // -- Trix dark-theme delivery (root-cause lock-in) ----------------------

    /**
     * Locks in the root-cause fix for the invisible-icon bug: the dark-theme CSS
     * (icon invert + colors) MUST be served from the external trix-dark.css file
     * loaded via <link>, NOT an inline <style> in the @assets block — because
     * Livewire does not carry inline <style> across the wire:click tab-switch
     * AJAX morph, so an inline block silently disappears on the user's path.
     */
    public function test_trix_dark_theme_is_served_via_external_link_not_inline_style(): void
    {
        $cssPath = public_path('vendor/trix/trix-dark.css');

        $this->assertFileExists($cssPath, 'trix-dark.css must exist for the @assets <link> to load.');

        $css = (string) file_get_contents($cssPath);
        $this->assertStringContainsString('.legal-trix-scope', $css, 'Dark-theme rules must stay scoped to .legal-trix-scope.');
        $this->assertStringContainsString('filter: invert(1)', $css, 'The icon-invert rule must live in trix-dark.css.');

        $blade = (string) file_get_contents(
            base_path('resources/views/livewire/superadmin/tenants/tenant-detail.blade.php')
        );

        // The blade must reference the external stylesheet…
        $this->assertStringContainsString('vendor/trix/trix-dark.css', $blade, 'The blade must <link> to trix-dark.css.');

        // …and must NOT have reverted to an inline <style> carrying the icon
        // invert (which would vanish on the Livewire AJAX tab-switch path).
        $this->assertDoesNotMatchRegularExpression(
            '/<style\b[^>]*>(?:(?!<\/style>).)*filter:\s*invert\(1\)(?:(?!<\/style>).)*<\/style>/s',
            $blade,
            'Dark-theme CSS must not regress to an inline <style>; keep it in trix-dark.css loaded via <link>.'
        );
    }
}
