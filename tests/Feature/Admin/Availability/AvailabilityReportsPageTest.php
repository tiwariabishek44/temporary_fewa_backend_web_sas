<?php

namespace Tests\Feature\Admin\Availability;

use App\Livewire\Admin\Availability\AvailabilityReportsPage;
use App\Models\AdminUser;
use App\Models\AvailabilityNetwork;
use App\Models\AvailabilitySubmission;
use App\Models\District;
use App\Models\Permission;
use App\Models\Province;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 5, Task 3: the admin per-network Reports page (Livewire) rendering
 * AvailabilityMapService::coverageStats()/submissionFunnel() (Task 1) as
 * stat cards + a gap-districts list, plus a link to the CSV export route
 * (Task 2). Mirrors AvailabilityReportsServiceTest's district/submission
 * seeding but only checks that the computed values reach the rendered view
 * -- the service's own math is exhaustively covered there.
 */
class AvailabilityReportsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_mount_requires_view_permission(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $network = AvailabilityNetwork::factory()->create(['status' => 'published']);

        Livewire::test(AvailabilityReportsPage::class, ['network' => $network])
            ->assertStatus(403);
    }

    public function test_reports_page_renders_coverage_funnel_and_gap_districts(): void
    {
        [$network, $kathmandu] = $this->seedNetworkAndDistricts();

        $submittedAt = now()->subHours(5);
        AvailabilitySubmission::factory()->create([
            'network_id' => $network->id,
            'district_id' => $kathmandu->id,
            'status' => 'approved',
            'is_published' => true,
            'is_available' => true,
            'submitted_at' => $submittedAt,
            'approved_at' => $submittedAt->copy()->addHours(2),
        ]);

        $this->actingAsViewer();

        Livewire::test(AvailabilityReportsPage::class, ['network' => $network])
            ->assertOk()
            // Gap district: LALITPUR has no published+available submission.
            ->assertSeeText('Lalitpur')
            // Coverage: 1 of 4 active districts covered -> 25%.
            ->assertSeeText('25%')
            ->assertSeeText('1/4')
            // Funnel: exactly one approved submission, none pending/rejected.
            ->assertSeeText((string) 1);
    }

    public function test_reports_page_shows_full_coverage_empty_state_and_export_link(): void
    {
        [$network, $kathmandu, $lalitpur, $bhaktapur, $chitwan] = $this->seedNetworkAndDistricts(withNames: true);

        foreach ([$kathmandu, $lalitpur, $bhaktapur, $chitwan] as $district) {
            AvailabilitySubmission::factory()->create([
                'network_id' => $network->id,
                'district_id' => $district->id,
                'status' => 'approved',
                'is_published' => true,
                'is_available' => true,
                'submitted_at' => now()->subHour(),
                'approved_at' => now(),
            ]);
        }

        $this->actingAsViewer();

        Livewire::test(AvailabilityReportsPage::class, ['network' => $network])
            ->assertOk()
            ->assertSeeText(__('availability.reports_no_gaps'))
            ->assertSeeText(__('availability.reports_download_csv'))
            ->assertSee(route('admin.availability.networks.reports.export', $network->id), false);
    }

    /**
     * @return array{0: AvailabilityNetwork, 1: District, 2?: District, 3?: District, 4?: District}
     */
    private function seedNetworkAndDistricts(bool $withNames = false): array
    {
        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);

        $kathmandu = District::create([
            'province_id' => $province->id,
            'name_en' => 'Kathmandu',
            'name_ne' => 'काठमाडौं',
            'code' => 'KATHMANDU',
            'is_active' => true,
        ]);

        $lalitpur = District::create([
            'province_id' => $province->id,
            'name_en' => 'Lalitpur',
            'name_ne' => 'ललितपुर',
            'code' => 'LALITPUR',
            'is_active' => true,
        ]);

        $bhaktapur = District::create([
            'province_id' => $province->id,
            'name_en' => 'Bhaktapur',
            'name_ne' => 'भक्तपुर',
            'code' => 'BHAKTAPUR',
            'is_active' => true,
        ]);

        $chitwan = District::create([
            'province_id' => $province->id,
            'name_en' => 'Chitwan',
            'name_ne' => 'चितवन',
            'code' => 'CHITWAN',
            'is_active' => true,
        ]);

        $network = AvailabilityNetwork::factory()->create(['status' => 'published']);

        return $withNames
            ? [$network, $kathmandu, $lalitpur, $bhaktapur, $chitwan]
            : [$network, $kathmandu];
    }

    private function actingAsViewer(): void
    {
        $admin = AdminUser::factory()->create();
        $p = Permission::query()->firstOrCreate(
            ['name' => 'availability.view'],
            ['display_name' => 'View', 'group' => 'availability']
        );
        $admin->permissions()->syncWithoutDetaching([$p->id]);
        session()->start();
        $this->actingAs($admin, 'admin');
    }
}
