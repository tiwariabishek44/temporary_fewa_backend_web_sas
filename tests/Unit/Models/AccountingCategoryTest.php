<?php

namespace Tests\Unit\Models;

use App\Models\AccountingCategory;
use App\Models\AccountingTransaction;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AccountingCategoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_type_constants_are_defined(): void
    {
        $this->assertSame('income', AccountingCategory::TYPE_INCOME);
        $this->assertSame('expense', AccountingCategory::TYPE_EXPENSE);
        $this->assertSame('membership-income', AccountingCategory::SLUG_MEMBERSHIP_INCOME);
    }

    public function test_factory_persists_with_defaults(): void
    {
        $cat = AccountingCategory::factory()->create();

        $this->assertNotNull($cat->id);
        $this->assertContains($cat->type, ['income', 'expense']);
        $this->assertTrue($cat->is_active);
        $this->assertFalse($cat->is_system);
    }

    public function test_parent_and_children_relationships(): void
    {
        $parent = AccountingCategory::factory()->income()->create();
        $child = AccountingCategory::factory()->income()->create(['parent_id' => $parent->id]);

        $this->assertSame($parent->id, $child->parent->id);
        $this->assertTrue($parent->children->pluck('id')->contains($child->id));
    }

    public function test_transactions_relationship(): void
    {
        $cat = AccountingCategory::factory()->income()->create();
        $tx = AccountingTransaction::factory()->income()->create(['category_id' => $cat->id]);

        $this->assertTrue($cat->transactions->pluck('id')->contains($tx->id));
    }

    public function test_active_scope_filters_inactive(): void
    {
        AccountingCategory::factory()->create(['is_active' => true]);
        AccountingCategory::factory()->inactive()->create();

        $this->assertSame(1, AccountingCategory::query()->active()->count());
    }

    public function test_of_type_scope_filters_by_type(): void
    {
        AccountingCategory::factory()->income()->create();
        AccountingCategory::factory()->expense()->create();

        $this->assertSame(1, AccountingCategory::query()->ofType('income')->count());
        $this->assertSame(1, AccountingCategory::query()->ofType('expense')->count());
    }

    public function test_ordered_scope_sorts_by_order_index(): void
    {
        $b = AccountingCategory::factory()->create(['order_index' => 200]);
        $a = AccountingCategory::factory()->create(['order_index' => 100]);

        $ids = AccountingCategory::query()->ordered()->pluck('id')->all();

        $this->assertSame($a->id, $ids[0]);
        $this->assertSame($b->id, $ids[1]);
    }

    public function test_not_system_scope_excludes_system_rows(): void
    {
        AccountingCategory::factory()->create();
        AccountingCategory::factory()->system()->create();

        $this->assertSame(1, AccountingCategory::query()->notSystem()->count());
    }

    public function test_slug_uniqueness_is_enforced(): void
    {
        AccountingCategory::factory()->create(['slug' => 'unique-test-slug']);

        $this->expectException(\Illuminate\Database\QueryException::class);
        AccountingCategory::factory()->create(['slug' => 'unique-test-slug']);
    }
}
