<?php

namespace Tests\Unit\Modules\SavingSchemes;

use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SavingSchemeScopeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    public function test_public_visible_returns_only_published_active(): void
    {
        $cat = SavingSchemeCategory::factory()->create();

        $visible = SavingScheme::factory()->for($cat, 'category')->create(['is_published' => true, 'status' => 'active']);
        SavingScheme::factory()->for($cat, 'category')->create(['is_published' => false, 'status' => 'active']); // unpublished
        SavingScheme::factory()->for($cat, 'category')->create(['is_published' => true, 'status' => 'draft']);    // draft
        SavingScheme::factory()->for($cat, 'category')->create(['is_published' => true, 'status' => 'closed']);   // closed

        $ids = SavingScheme::query()->publicVisible()->pluck('id');

        $this->assertEquals([$visible->id], $ids->all());
    }

    public function test_search_matches_en_and_ne(): void
    {
        $cat = SavingSchemeCategory::factory()->create();
        $a = SavingScheme::factory()->for($cat, 'category')->create(['name_en' => 'Daily Saving', 'name_ne' => 'दैनिक बचत']);
        $b = SavingScheme::factory()->for($cat, 'category')->create(['name_en' => 'Fixed Deposit', 'name_ne' => 'मुद्दती बचत']);

        $this->assertEquals([$a->id], SavingScheme::query()->search('Daily')->pluck('id')->all());
        $this->assertEquals([$b->id], SavingScheme::query()->search('मुद्दती')->pluck('id')->all());
    }

    public function test_ordered_honours_sort_order(): void
    {
        $cat = SavingSchemeCategory::factory()->create();
        $second = SavingScheme::factory()->for($cat, 'category')->create(['sort_order' => 20]);
        $first = SavingScheme::factory()->for($cat, 'category')->create(['sort_order' => 10]);

        $this->assertEquals([$first->id, $second->id], SavingScheme::query()->ordered()->pluck('id')->all());
    }
}
