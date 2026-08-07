<?php

namespace Tests\Feature\Forms;

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 7 — admin route registration + per-route gating contract.
 *
 * Live HTTP dispatch of these routes 404s in the worktree test environment
 * because the tenant-web group is wrapped in InitializeTenancyByDomain… and no
 * tenant domain is bound in tests (see memory feedback_tenant_api_tests_404_locally;
 * the platform's own AdminSidebarTest 404s here for the same reason). So the
 * gating contract is asserted against the registered route collection instead:
 * each route exists with the module middleware + the matching admin permission.
 * Component-level permission enforcement is covered by FormsTableTest /
 * FormBuilderTest (direct mount/method 403 assertions).
 */
class AdminRoutesTest extends TestCase
{
    use RefreshDatabase;

    private function route(string $name): RoutingRoute
    {
        $route = Route::getRoutes()->getByName($name);
        $this->assertNotNull($route, "Route [{$name}] should be registered.");

        return $route;
    }

    public function test_index_route_is_gated_by_module_and_view_permission(): void
    {
        $route = $this->route('admin.forms.index');
        $mw = $route->gatherMiddleware();

        $this->assertSame('admin/forms', $route->uri());
        $this->assertContains('auth:admin', $mw);
        $this->assertContains('module:form_generator', $mw);
        $this->assertContains('admin.permission:form_generator.view', $mw);
    }

    public function test_create_route_is_gated_by_module_and_create_permission(): void
    {
        $route = $this->route('admin.forms.create');
        $mw = $route->gatherMiddleware();

        $this->assertSame('admin/forms/create', $route->uri());
        $this->assertContains('auth:admin', $mw);
        $this->assertContains('module:form_generator', $mw);
        $this->assertContains('admin.permission:form_generator.create', $mw);
    }

    public function test_edit_route_is_gated_by_module_and_update_permission(): void
    {
        $route = $this->route('admin.forms.edit');
        $mw = $route->gatherMiddleware();

        $this->assertSame('admin/forms/{form}/edit', $route->uri());
        $this->assertContains('auth:admin', $mw);
        $this->assertContains('module:form_generator', $mw);
        $this->assertContains('admin.permission:form_generator.update', $mw);
    }

    public function test_all_form_admin_routes_initialise_tenancy_and_block_central_domain(): void
    {
        // The whole group rides the tenant-web auth:admin block, so each route
        // initialises tenancy and is barred from central domains.
        //
        // Sub-Orgs Phase D (task D2) swapped routes/tenant.php's tenancy-init
        // middleware from stancl's raw InitializeTenancyByDomainOrSubdomain to
        // App\Http\Middleware\InitializeTenancyByNestedHost (an additive
        // wrapper that tries an exact full-host match first, then falls back
        // to the unchanged stancl matcher) -- this route-collection assertion
        // must track that swap.
        foreach (['admin.forms.index', 'admin.forms.create', 'admin.forms.edit'] as $name) {
            $mw = $this->route($name)->gatherMiddleware();
            $this->assertContains(
                \App\Http\Middleware\InitializeTenancyByNestedHost::class,
                $mw,
                "[{$name}] should initialise tenancy."
            );
            $this->assertContains(
                \Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains::class,
                $mw,
                "[{$name}] should be blocked on central domains."
            );
        }
    }

    public function test_submissions_route_is_gated_by_module_and_submissions_view_permission(): void
    {
        // Phase 4 registered these (previously deferred + guarded with Route::has).
        $route = $this->route('admin.forms.submissions');
        $mw = $route->gatherMiddleware();

        $this->assertSame('admin/forms/{form}/submissions', $route->uri());
        $this->assertContains('auth:admin', $mw);
        $this->assertContains('module:form_generator', $mw);
        $this->assertContains('admin.permission:form_generator.submissions.view', $mw);
    }

    public function test_export_route_is_gated_by_module_and_submissions_export_permission(): void
    {
        $route = $this->route('admin.forms.submissions.export');
        $mw = $route->gatherMiddleware();

        $this->assertSame('admin/forms/{form}/submissions/export', $route->uri());
        $this->assertContains('auth:admin', $mw);
        $this->assertContains('module:form_generator', $mw);
        $this->assertContains('admin.permission:form_generator.submissions.export', $mw);
    }

    public function test_export_route_is_registered_before_the_bare_submissions_route(): void
    {
        // The more-specific /submissions/export must win over /{form}/submissions
        // so the export GET never resolves to the SubmissionsTable component.
        $names = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($r) => $r->getName())
            ->filter()
            ->values();

        $exportPos = $names->search('admin.forms.submissions.export');
        $tablePos = $names->search('admin.forms.submissions');

        $this->assertNotFalse($exportPos);
        $this->assertNotFalse($tablePos);
        $this->assertLessThan($tablePos, $exportPos);
    }
}
