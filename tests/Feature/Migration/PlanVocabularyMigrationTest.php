<?php

namespace Tests\Feature\Migration;

use App\Models\Plan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PlanVocabularyMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function createPlan(array $extra = []): Plan
    {
        return Plan::create(array_merge([
            'slug' => 'plan-' . uniqid(),
            'name' => 'Plan',
            'is_active' => true,
            'price_monthly' => 0,
            'price_yearly' => 0,
            'currency' => 'NPR',
            'included_modules' => [],
        ], $extra));
    }

    public function test_translates_old_keys_to_new_keys(): void
    {
        $plan = $this->createPlan(['included_modules' => ['membership', 'content', 'messaging']]);

        \App\Support\Modules\TranslatePlanVocabulary::run();

        $plan->refresh();
        // 'membership' → ['members', 'board_members', 'founding_members', 'emergency_contacts']
        // 'content' → ['cms_pages', 'app_slider', 'press_releases', 'community_alerts', 'business_directory', 'events']
        // 'messaging' → ['chats', 'admin_mailbox', 'bulk_sms']
        $this->assertContains('members', $plan->included_modules);
        $this->assertContains('cms_pages', $plan->included_modules);
        $this->assertContains('chats', $plan->included_modules);
        $this->assertNotContains('membership', $plan->included_modules);
    }

    public function test_creates_backup_row_per_plan(): void
    {
        $plan = $this->createPlan(['included_modules' => ['membership', 'content']]);

        \App\Support\Modules\TranslatePlanVocabulary::run();

        $backup = DB::connection('central')->table('plan_migration_backup')->where('plan_id', $plan->id)->first();
        $this->assertNotNull($backup);
        $this->assertSame(['membership', 'content'], json_decode($backup->original_included_modules, true));
    }

    public function test_idempotent_does_not_double_translate(): void
    {
        $plan = $this->createPlan(['included_modules' => ['members', 'cms_pages']]);
        \App\Support\Modules\TranslatePlanVocabulary::run();
        \App\Support\Modules\TranslatePlanVocabulary::run();

        $count = DB::connection('central')->table('plan_migration_backup')->where('plan_id', $plan->id)->count();
        // Plan started with new vocabulary, so NO backup should have been created.
        $this->assertSame(0, $count);
    }
}
