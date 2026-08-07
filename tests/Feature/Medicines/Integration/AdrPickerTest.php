<?php

namespace Tests\Feature\Medicines\Integration;

use App\Livewire\Admin\Adr\ReportDetailPage;
use App\Models\AdrReport;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Medicine;
use App\Models\Permission;
use App\Models\Role;
use App\Services\Medicines\MedicineSearchService;
use Database\Seeders\AdrPermissionsSeeder;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AdrPickerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.medicines'],
            ['value_bool' => true]
        );

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.adr_reporting'],
            ['value_bool' => true]
        );
    }

    public function test_medicine_search_service_returns_expected_ranking_for_picker(): void
    {
        Medicine::factory()->create(['name' => 'Crocin']);
        Medicine::factory()->create(['name' => 'Macrocin']);

        $svc = app(MedicineSearchService::class);
        $first = $svc->search('crocin')->first();

        $this->assertSame('Crocin', $first->name);
    }

    public function test_adr_report_can_store_medicine_id_alongside_free_text_drug_name(): void
    {
        $med = Medicine::factory()->create(['name' => 'TestMed']);

        $report = AdrReport::query()->create([
            'medicine_id' => $med->id,
            'drug_name'   => 'TestMed (free-text typed by user)',
            ...AdrReport::factory()->make(['medicine_id' => $med->id, 'drug_name' => 'TestMed (free-text typed by user)'])->toArray(),
        ]);

        $this->assertSame($med->id, $report->fresh()->medicine_id);
        $this->assertSame($med->id, $report->fresh()->medicine->id);
    }

    public function test_link_medicine_persists_medicine_id_to_adr_report(): void
    {
        // Set up an admin with view + transition permissions (view is required for mount).
        $this->seed(AdrPermissionsSeeder::class);

        $perms = Permission::query()
            ->whereIn('name', ['adr.reports.view', 'adr.reports.transition'])
            ->pluck('id');
        $role = Role::query()->updateOrCreate(
            ['name' => 'test_adr_linker'],
            ['display_name' => 'Test ADR Linker']
        );
        $role->permissions()->sync($perms);

        $admin = AdminUser::factory()->create(['is_active' => true]);
        $admin->roles()->attach($role);

        // Create an ADR report and a medicine to link.
        $report = AdrReport::factory()->create(['medicine_id' => null]);
        $med = Medicine::factory()->create(['name' => 'LinkTarget']);

        Livewire::actingAs($admin, 'admin')
            ->test(ReportDetailPage::class, ['trackingId' => $report->tracking_id])
            ->call('linkMedicine', $med->id)
            ->assertHasNoErrors();

        $this->assertSame($med->id, $report->fresh()->medicine_id);
    }
}
