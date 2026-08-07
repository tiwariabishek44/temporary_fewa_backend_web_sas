<?php

namespace Tests\Feature\Loans;

use App\Livewire\Admin\Loans\Settings\NotificationRuleManager;
use App\Models\AdminUser;
use App\Models\LoanNotificationRule;
use App\Models\Permission;
use Database\Seeders\LoanNotificationRuleSeeder;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class LoanNotificationRuleManagerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $perm = Permission::query()->firstOrCreate(
            ['name' => 'loans.settings.manage'],
            ['display_name' => 'Manage loan settings', 'group' => 'loans'],
        );
        $admin->permissions()->syncWithoutDetaching([$perm->id]);

        return $admin;
    }

    private function rule(bool $active): LoanNotificationRule
    {
        return LoanNotificationRule::query()->create([
            'stage_key' => 'custom_'.($active ? 'active' : 'inactive'),
            'label_en' => 'X',
            'label_ne' => 'X',
            'offset_days' => 2,
            'recurring_every_days' => null,
            'is_active' => $active,
            'sort_order' => 99,
        ]);
    }

    public function test_active_rule_cannot_be_deleted(): void
    {
        $rule = $this->rule(active: true);

        Livewire::actingAs($this->admin(), 'admin')
            ->test(NotificationRuleManager::class)
            ->call('delete', $rule->id);

        $this->assertDatabaseHas('loan_notification_rules', ['id' => $rule->id]);
    }

    public function test_inactive_rule_can_be_deleted(): void
    {
        $rule = $this->rule(active: false);

        Livewire::actingAs($this->admin(), 'admin')
            ->test(NotificationRuleManager::class)
            ->call('delete', $rule->id);

        $this->assertDatabaseMissing('loan_notification_rules', ['id' => $rule->id]);
    }

    public function test_seeder_preserves_admin_edited_label_on_rerun(): void
    {
        $this->seed(LoanNotificationRuleSeeder::class);
        // `label_en` is now a read-only STORED generated column (hybrid JSON i18n);
        // a builder mass-update bypasses the model trait and would hit the generated
        // column directly. Edit via a model instance so the trait routes the write
        // into the canonical `label` JSON base (preserving the untouched `ne`).
        $rule = LoanNotificationRule::query()->where('stage_key', 'due_today')->first();
        $rule->label_en = 'CUSTOM LABEL';
        $rule->save();

        // Re-running the seeder must NOT clobber the admin's edit.
        $this->seed(LoanNotificationRuleSeeder::class);

        $this->assertSame(
            'CUSTOM LABEL',
            LoanNotificationRule::query()->where('stage_key', 'due_today')->value('label_en'),
        );
    }
}
