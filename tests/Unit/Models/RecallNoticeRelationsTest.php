<?php

namespace Tests\Unit\Models;

use App\Models\RecallItem;
use App\Models\RecallNotice;
use App\Models\RecallReport;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class RecallNoticeRelationsTest extends TestCase
{
    use RefreshTwoDatabases;

    public function test_has_many_items(): void
    {
        $notice = RecallNotice::factory()->hasItems(3)->create();
        $this->assertCount(3, $notice->items);
    }

    public function test_has_many_reports(): void
    {
        $notice = RecallNotice::factory()->create();
        RecallReport::factory()
            ->for($notice, 'recallNotice')
            ->for(User::factory(), 'user')
            ->count(2)
            ->create();
        $this->assertCount(2, $notice->reports);
    }

    public function test_item_belongs_to_notice(): void
    {
        $item = RecallItem::factory()->create();
        $this->assertNotNull($item->recallNotice);
    }

    public function test_publish_status_helpers(): void
    {
        $draft = RecallNotice::factory()->create(['status' => 'draft']);
        $pub   = RecallNotice::factory()->create(['status' => 'published']);

        $this->assertTrue($draft->isDraft());
        $this->assertFalse($draft->isPublished());
        $this->assertTrue($pub->isPublished());
    }
}
