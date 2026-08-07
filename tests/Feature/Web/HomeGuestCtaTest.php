<?php

namespace Tests\Feature\Web;

use App\Http\Controllers\Web\PublicHomeController;
use App\Http\Controllers\Web\PublicMembersController;
use App\Models\AppSetting;
use App\Models\HomePage;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Home\GuestCtaDefault;
use App\Support\Settings\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * The guest CTA box on the public home page, exercised through the REAL home
 * controller + full Blade render (layouts.public + the sections loop the box
 * sits above), inside an initialized tenant context.
 *
 * Tenant HTTP routes do not resolve in the local harness (see
 * CustomDomain/TenantSeoSurfaceTest — no per-tenant routing), so — like that
 * suite — we bind the tenant and invoke the controller directly instead of
 * $this->get('http://host/'). Rendering the returned view runs the whole
 * layout + partial, which is exactly what a layout-level assertion needs
 * (CLAUDE.md rules #10/#11); `data-home-guest-cta` is the box-only marker
 * pinned per rule #11. Tenancy is bound with an EMPTY bootstrapper set so the
 * DB connection is not switched out of the test transaction (the
 * InitializesNcdaTenant technique).
 */
class HomeGuestCtaTest extends TestCase
{
    use CreatesTenant;
    use DatabaseTransactions;

    private Tenant $tenant;

    /** Roll back BOTH the tenant DB and central (createTestTenant writes there). */
    protected function connectionsToTransact(): array
    {
        return [null, 'central'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        // Bind tenant() without switching the DB connection (keeps us inside the
        // per-test transaction). createTestTenant pins the tenant DB name to the
        // current test DB, so tenant-scoped reads/writes land there.
        config(['tenancy.bootstrappers' => []]);

        $this->tenant = $this->createTestTenant('ctahome');
        tenancy()->initialize($this->tenant);

        AppSetting::query()->where('key', GuestCtaDefault::SETTING_KEY)->delete();
        Settings::flushCache();
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        parent::tearDown();
    }

    private function setCta(bool $enabled): void
    {
        AppSetting::updateValue(GuestCtaDefault::SETTING_KEY, ['value_bool' => $enabled]);
        Settings::flushCache();
    }

    private function renderHome(): string
    {
        return app(PublicHomeController::class)->__invoke()->render();
    }

    private function renderMembers(): string
    {
        return app(PublicMembersController::class)->__invoke()->render();
    }

    public function test_box_shows_to_guest_when_setting_on(): void
    {
        HomePage::factory()->create();
        $this->setCta(true);

        $html = $this->renderHome();

        $this->assertStringContainsString('data-home-guest-cta', $html);
        $this->assertStringContainsString(__('home.guest_cta.title'), $html);
        $this->assertStringContainsString('href="'.route('login').'"', $html);
        $this->assertStringContainsString('href="'.route('register.show').'"', $html);

        // Mobile-only: `lg:hidden` must live ON the box's own opening tag. We
        // isolate the single tag carrying the marker and assert the class is in
        // THAT tag — so this fails loudly if someone drops lg:hidden and the box
        // starts showing on desktop (a bare "marker present" check would not).
        $this->assertSame(
            1,
            preg_match('/<[^>]*\bdata-home-guest-cta\b[^>]*>/', $html, $tag),
            'guest CTA box opening tag not found',
        );
        $this->assertStringContainsString('lg:hidden', $tag[0]);
    }

    public function test_box_hidden_from_guest_when_setting_off(): void
    {
        HomePage::factory()->create();
        $this->setCta(false);

        $this->assertStringNotContainsString('data-home-guest-cta', $this->renderHome());
    }

    public function test_box_hidden_from_authenticated_user_even_when_setting_on(): void
    {
        HomePage::factory()->create();
        $this->setCta(true);

        $this->actingAs(User::factory()->create(), 'web');

        $this->assertStringNotContainsString('data-home-guest-cta', $this->renderHome());
    }

    public function test_box_is_home_scoped_and_absent_on_other_public_pages(): void
    {
        HomePage::factory()->create();
        $this->setCta(true);

        // Present on home…
        $this->assertStringContainsString('data-home-guest-cta', $this->renderHome());

        // …but NOT on another public page rendered through the same
        // layouts.public — proving the box is home-VIEW-scoped, not layout-wide.
        $this->assertStringNotContainsString('data-home-guest-cta', $this->renderMembers());
    }
}
