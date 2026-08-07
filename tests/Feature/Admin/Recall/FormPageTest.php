<?php

namespace Tests\Feature\Admin\Recall;

use App\Livewire\Admin\Recall\Form;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\RecallNotice;
use App\Services\Recalls\RecallPublishService;
use Livewire\Livewire;
use Mockery;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class FormPageTest extends TestCase
{
    use RefreshTwoDatabases;

    private function adminWith(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();
        foreach ($permissions as $name) {
            $perm = Permission::firstOrCreate(['name' => $name]);
            $admin->permissions()->syncWithoutDetaching([$perm->id]);
        }

        return $admin;
    }

    private function validItem(array $overrides = []): array
    {
        return array_merge([
            'medicine_name' => 'Paracetamol 500mg',
            'batch_number' => 'PCT-001',
            'mfg_date' => '2025-01-01',
            'exp_date' => '2027-01-01',
            'manufacturer_name' => 'Acme Pharma',
            'item_reason' => '',
        ], $overrides);
    }

    public function test_save_draft_creates_notice_with_items(): void
    {
        $admin = $this->adminWith(['recall.notices.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(Form::class)
            ->set('titleEn', 'Recall ABC')
            ->set('titleNe', 'रिकल एबीसी')
            ->set('descriptionEn', 'desc')
            ->set('items', [
                $this->validItem(['medicine_name' => 'Paracetamol 500mg', 'batch_number' => 'PCT-001']),
                $this->validItem(['medicine_name' => 'Amoxicillin 250mg', 'batch_number' => 'AMX-007', 'manufacturer_name' => 'Beta Labs']),
            ])
            ->call('saveDraft')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.recalls.index', ['tab' => 'notices']));

        $notice = RecallNotice::firstWhere('title_en', 'Recall ABC');
        $this->assertNotNull($notice);
        $this->assertSame('draft', $notice->status);
        $this->assertCount(2, $notice->items);
    }

    public function test_publish_calls_publish_service(): void
    {
        $admin = $this->adminWith(['recall.notices.manage']);

        $mock = Mockery::mock(RecallPublishService::class);
        $mock->shouldReceive('publish')->once();
        $this->app->instance(RecallPublishService::class, $mock);

        Livewire::actingAs($admin, 'admin')
            ->test(Form::class)
            ->set('titleEn', 'X')
            ->set('titleNe', 'X')
            ->set('items', [$this->validItem()])
            ->call('publishNow')
            ->assertRedirect(route('admin.recalls.index', ['tab' => 'notices']));
    }

    public function test_validation_requires_at_least_one_item(): void
    {
        $admin = $this->adminWith(['recall.notices.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(Form::class)
            ->set('titleEn', 'X')
            ->set('titleNe', 'X')
            ->set('items', [])
            ->call('saveDraft')
            ->assertHasErrors('items');
    }

    public function test_add_and_remove_item_rows(): void
    {
        $admin = $this->adminWith(['recall.notices.manage']);

        Livewire::actingAs($admin, 'admin')
            ->test(Form::class)
            ->assertCount('items', 1)
            ->call('addItem')
            ->assertCount('items', 2)
            ->call('removeItem', 0)
            ->assertCount('items', 1);
    }

    public function test_admin_without_manage_permission_cannot_save_draft(): void
    {
        $admin = AdminUser::factory()->create();   // no permissions

        Livewire::actingAs($admin, 'admin')
            ->test(Form::class)
            ->set('titleEn', 'X')
            ->set('titleNe', 'X')
            ->set('items', [$this->validItem()])
            ->call('saveDraft')
            ->assertForbidden();
    }
}
