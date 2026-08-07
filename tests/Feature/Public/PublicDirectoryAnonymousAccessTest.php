<?php

namespace Tests\Feature\Public;

use App\Http\Middleware\EnsureTenantNotSuspended;
use App\Http\Middleware\InitializeTenancyForWebRequests;
use App\Models\AppSetting;
use App\Support\Settings\Settings;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Regression guard: the public `/businesses` and `/recalls` pages must be
 * browsable by anonymous (logged-out) visitors. A prior commit applied an
 * `AudienceScope` gate to these pages — `AudienceScope::userCanSee()` has no
 * anonymous tier, so it 403'd every logged-out visitor, breaking the public
 * directory. The public web pages are gated only by their publish / kill
 * switch; audience scope governs the in-app/API surface, not these pages.
 */
class PublicDirectoryAnonymousAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::flushCache();

        // tenant-web.php routes are domain-restricted (the test host is a
        // central domain). Skip the tenancy guards so route + component logic
        // runs in isolation — same pattern as PublicBusinessShowTest. With no
        // tenant bound, CheckModuleEnabled treats the modules as enabled.
        $this->withoutMiddleware([
            InitializeTenancyForWebRequests::class,
            EnsureTenantNotSuspended::class,
            InitializeTenancyByDomainOrSubdomain::class,
            PreventAccessFromCentralDomains::class,
        ]);
    }

    public function test_anonymous_visitor_can_view_the_public_business_directory(): void
    {
        $this->get('/businesses')->assertOk();
    }

    public function test_anonymous_visitor_can_view_the_public_recalls_page(): void
    {
        $this->get('/recalls')->assertOk();
    }

    public function test_business_directory_public_enabled_kill_switch_still_returns_404(): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'business_directory'],
            ['value_json' => ['public_enabled' => false]],
        );
        Settings::flushCache();

        $this->get('/businesses')->assertNotFound();
    }
}
