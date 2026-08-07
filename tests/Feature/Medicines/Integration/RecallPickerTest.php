<?php

namespace Tests\Feature\Medicines\Integration;

use App\Livewire\Admin\Recall\Form;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Medicine;
use App\Models\Permission;
use App\Models\RecallNotice;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RecallPickerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.medicines'],
            ['value_bool' => true]
        );
    }

    private function adminWith(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        foreach ($permissions as $name) {
            $perm = Permission::firstOrCreate(['name' => $name]);
            $admin->permissions()->syncWithoutDetaching([$perm->id]);
        }
        return $admin;
    }

    private function validItem(array $overrides = []): array
    {
        return array_merge([
            'medicine_name'     => 'Paracetamol 500mg',
            'batch_number'      => 'PCT-001',
            'mfg_date'          => '2025-01-01',
            'exp_date'          => '2027-01-01',
            'manufacturer_name' => 'Acme Pharma',
            'item_reason'       => '',
        ], $overrides);
    }

    public function test_link_medicine_persists_medicine_id_to_recall_notice(): void
    {
        $admin = $this->adminWith(['recall.notices.manage']);
        $med = Medicine::factory()->create(['name' => 'RecallTarget']);

        Livewire::actingAs($admin, 'admin')
            ->test(Form::class)
            ->set('titleEn', 'Recall with Medicine')
            ->set('titleNe', 'रिकल औषधीसहित')
            ->set('items', [$this->validItem()])
            ->call('selectMedicine', $med->id, 'RecallTarget 500mg')
            ->call('saveDraft')
            ->assertHasNoErrors();

        $notice = RecallNotice::firstWhere('title_en', 'Recall with Medicine');
        $this->assertNotNull($notice, 'RecallNotice should have been created');
        $this->assertSame($med->id, $notice->medicine_id, 'medicine_id should be persisted');
        $this->assertSame($med->id, $notice->fresh()->medicine->id, 'medicine() relation resolves');
    }

    public function test_edit_mount_pre_fills_medicine_id_and_query(): void
    {
        $admin = $this->adminWith(['recall.notices.manage']);
        $med = Medicine::factory()->create(['name' => 'EditTarget', 'strength' => '250mg']);
        $notice = RecallNotice::factory()->create([
            'created_by_admin_id' => $admin->id,
            'medicine_id'         => $med->id,
        ]);
        // Attach at least one item so the form mounts without errors
        $notice->items()->create([
            'medicine_name'     => 'EditTarget 250mg',
            'batch_number'      => 'ET-001',
            'mfg_date'          => '2025-01-01',
            'exp_date'          => '2027-01-01',
            'manufacturer_name' => 'Test Labs',
            'order_index'       => 0,
        ]);

        $component = Livewire::actingAs($admin, 'admin')
            ->test(Form::class, ['recall' => $notice->id]);

        $component
            ->assertSet('medicine_id', $med->id)
            ->assertSet('medicineQuery', 'EditTarget 250mg');
    }

    public function test_notice_medicine_relation_resolves_to_null_when_unlinked(): void
    {
        $notice = RecallNotice::factory()->create(['medicine_id' => null]);

        $this->assertNull($notice->medicine_id);
        $this->assertNull($notice->medicine);
    }
}
