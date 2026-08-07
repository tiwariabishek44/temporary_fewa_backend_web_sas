<?php

namespace Tests\Feature\Availability;

use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\AvailabilityNetwork;
use App\Models\AvailabilityNetworkField;
use App\Models\AvailabilitySubmission;
use App\Models\District;
use App\Models\Permission;
use App\Models\Province;
use App\Support\Settings\Settings;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 5, Task 2: the CSV export of a network's APPROVED providers
 * (AvailabilityExport service + AvailabilityExportController + the
 * admin.availability.networks.reports.export route). Mirrors
 * Admin\Adr\ReportExportTest's HTTP-through-the-route recipe: skip the
 * tenancy domain guards (the test host isn't a real tenant domain) and
 * enable the module via the app_settings mirror CheckModuleEnabled/
 * Settings::isModuleEnabled reads.
 */
class AvailabilityExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.availability_networks'],
            ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null],
        );

        Settings::flushCache();
    }

    public function test_export_streams_approved_providers_as_csv_excluding_pending(): void
    {
        $network = $this->networkWithSubmissions();
        $this->adminWith(['availability.view']);

        $response = $this->get(route('admin.availability.networks.reports.export', $network->id));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));

        $content = $response->streamedContent();

        $this->assertStringContainsString('Batch No', $content);
        $this->assertStringContainsString('Alpha Pharmacy', $content);
        $this->assertStringContainsString('B1', $content);
        $this->assertStringContainsString('Kathmandu', $content);
        $this->assertStringContainsString('Yes', $content);
        $this->assertStringContainsString('No', $content);
        // Pending submissions never reach the export — only approved rows.
        $this->assertStringNotContainsString('Ghost Pharma', $content);
    }

    public function test_export_returns_403_without_availability_view_permission(): void
    {
        $network = $this->networkWithSubmissions();

        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $this->get(route('admin.availability.networks.reports.export', $network->id))
            ->assertForbidden();
    }

    public function test_export_neutralizes_formula_injection_in_business_name(): void
    {
        $network = AvailabilityNetwork::factory()->create(['status' => 'published']);
        AvailabilitySubmission::factory()->create([
            'network_id' => $network->id,
            'business_name' => '=SUM(A1)',
            'status' => 'approved',
            'is_available' => true,
        ]);
        $this->adminWith(['availability.view']);

        $content = $this->get(route('admin.availability.networks.reports.export', $network->id))
            ->streamedContent();

        $this->assertStringContainsString("\t=SUM(A1)", $content);
    }

    private function networkWithSubmissions(): AvailabilityNetwork
    {
        $network = AvailabilityNetwork::factory()->create(['status' => 'published']);

        AvailabilityNetworkField::factory()->create([
            'network_id' => $network->id,
            'key' => 'batch_no',
            'label_en' => 'Batch No',
            'sort_order' => 10,
        ]);

        $kathmandu = $this->makeDistrict('Kathmandu', 'KATHMANDU');
        $lalitpur = $this->makeDistrict('Lalitpur', 'LALITPUR');

        AvailabilitySubmission::factory()->create([
            'network_id' => $network->id,
            'district_id' => $kathmandu->id,
            'business_name' => 'Alpha Pharmacy',
            'is_available' => true,
            'custom_fields' => ['batch_no' => 'B1'],
            'status' => 'approved',
        ]);

        AvailabilitySubmission::factory()->create([
            'network_id' => $network->id,
            'district_id' => $lalitpur->id,
            'business_name' => 'Beta',
            'is_available' => false,
            'custom_fields' => ['batch_no' => 'B2'],
            'status' => 'approved',
        ]);

        // Pending — must be EXCLUDED from the export (only approved rows).
        AvailabilitySubmission::factory()->create([
            'network_id' => $network->id,
            'district_id' => $kathmandu->id,
            'business_name' => 'Ghost Pharma',
            'is_available' => true,
            'custom_fields' => ['batch_no' => 'B3'],
            'status' => 'pending',
        ]);

        return $network;
    }

    private function makeDistrict(string $nameEn, string $code): District
    {
        $province = Province::create(['name_en' => 'Test Province', 'is_active' => true]);

        return District::create([
            'province_id' => $province->id,
            'name_en' => $nameEn,
            'code' => $code,
            'is_active' => true,
        ]);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function adminWith(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $name],
                [
                    'display_name' => ucfirst(str_replace(['.', '_'], ' ', $name)),
                    'group' => 'availability',
                ],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
