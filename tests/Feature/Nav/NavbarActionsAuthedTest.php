<?php

namespace Tests\Feature\Nav;

use App\Models\Tenant;
use App\Models\User;
use App\View\Components\Public\NavbarActions;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class NavbarActionsAuthedTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        $this->tenant = $this->createTestTenant('younav');
    }

    public function test_signed_in_member_gets_authed_mode_and_first_name(): void
    {
        $this->tenant->run(function () {
            $user = User::factory()->create(['name' => 'Roshan Adhikari']);
            $this->actingAs($user, 'web');

            $component = new NavbarActions('classic');

            $this->assertSame('authed', $component->mode);
            $this->assertSame('Roshan', $component->userName);
        });
    }

    public function test_guest_gets_cta_mode(): void
    {
        $this->tenant->run(function () {
            $this->assertSame('cta', (new NavbarActions('classic'))->mode);
        });
    }

    public function test_preview_path_is_never_authed(): void
    {
        $this->tenant->run(function () {
            $this->actingAs(User::factory()->create(), 'web');

            // Pre-resolved (superadmin preview) state is used verbatim — the
            // authed override only applies on the live path ($resolved === null).
            $component = new NavbarActions('classic', [
                'mode' => 'cta',
                'hoursLabel' => '',
                'daysLabel' => '',
            ]);

            $this->assertSame('cta', $component->mode);
        });
    }

    public function test_topbar_variant_is_not_authed_when_signed_in(): void
    {
        $this->tenant->run(function () {
            $this->actingAs(User::factory()->create(), 'web');

            // The 'topbar' instance is the business-hours slot; a signed-in
            // member must NOT flip it into the profile-dropdown mode (that
            // would blank the tenant's business hours for every member).
            $this->assertNotSame('authed', (new NavbarActions('topbar'))->mode);
        });
    }
}
