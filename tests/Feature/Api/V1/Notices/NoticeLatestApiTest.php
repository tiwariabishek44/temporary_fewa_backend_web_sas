<?php

namespace Tests\Feature\Api\V1\Notices;

use App\Models\Notice;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class NoticeLatestApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_limit_and_valid_only_filters_latest_notices(): void
    {
        $current = Notice::factory()->create([
            'publish_status' => 'published',
            'published_at' => now()->subHours(2),
            'valid_from' => now()->subDay(),
            'valid_to' => now()->addDays(2),
            'channel_mask' => 3,
        ]);

        $future = Notice::factory()->create([
            'publish_status' => 'published',
            'published_at' => now()->subHour(),
            'valid_from' => now()->addDay(),
            'valid_to' => now()->addDays(5),
            'channel_mask' => 1,
        ]);

        $expired = Notice::factory()->create([
            'publish_status' => 'published',
            'published_at' => now()->subHours(3),
            'valid_from' => now()->subDays(5),
            'valid_to' => now()->subDay(),
            'channel_mask' => 1,
        ]);

        $response = $this->getJson('/api/v1/notices/latest?limit=2');
        $response->assertOk()
            ->assertJsonPath('meta.limit', 2)
            ->assertJsonCount(1, 'data.items');

        $ids = collect($response->json('data.items'))->pluck('id');
        $this->assertTrue($ids->contains($current->id));
        $this->assertFalse($ids->contains($future->id));
        $this->assertFalse($ids->contains($expired->id));

        $allNotices = $this->getJson('/api/v1/notices/latest?limit=5&valid_only=0');
        $allNotices->assertOk()->assertJsonCount(3, 'data.items');
    }
}
