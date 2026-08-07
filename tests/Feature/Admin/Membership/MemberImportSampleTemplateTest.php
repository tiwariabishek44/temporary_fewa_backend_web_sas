<?php

namespace Tests\Feature\Admin\Membership;

use App\Livewire\Admin\Membership\MemberImport;
use App\Models\AdminUser;
use App\Models\Permission;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The bulk-import CSV/Excel template must not offer a term_end column: since
 * AdminOnboardService derives term_end (and grace_expires_at) from
 * term_start via MembershipTermResolver, a template column an admin could
 * fill in would silently go nowhere (see MemberImportServiceTest for the
 * companion assertion that an uploaded term_end column has no effect).
 *
 * Calls downloadSample() directly on the component instance (bypassing the
 * HTTP route) so this test isn't coupled to route/module middleware.
 */
class MemberImportSampleTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_sample_csv_template_does_not_offer_a_term_end_column(): void
    {
        $admin = $this->actingAsAdminWithPermissions(['membership.members.manage']);

        $component = Livewire::actingAs($admin, 'admin')->test(MemberImport::class);
        $instance = $component->instance();

        $response = $instance->downloadSample('csv');
        $this->assertInstanceOf(\Symfony\Component\HttpFoundation\StreamedResponse::class, $response);

        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        $headerLine = strtok($content, "\n");
        $headers = str_getcsv(trim($headerLine));

        $this->assertNotContains('term_end', $headers, 'The sample template must not offer a term_end column — it has no effect on the created membership.');
        $this->assertContains('term_start', $headers, 'term_start must remain the only term-date column on the template.');
        $this->assertContains('name', $headers);
        $this->assertContains('membership_type_code', $headers);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace('.', ' ', $permissionName)),
                    'group' => 'membership',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();

        return $admin;
    }
}
