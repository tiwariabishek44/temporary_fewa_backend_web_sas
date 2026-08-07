<?php

namespace Tests\Feature\Api\V1;

use App\Models\FoundingMember;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class FoundingMembersApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_only_published_active_founding_members(): void
    {
        FoundingMember::factory()->create([
            'full_name_en' => 'Visible Founder',
            'is_active' => true,
            'publish_status' => 'published',
            'published_at' => now()->subDay(),
        ]);

        FoundingMember::factory()->create([
            'full_name_en' => 'Draft Founder',
            'is_active' => true,
            'publish_status' => 'draft',
        ]);

        FoundingMember::factory()->create([
            'full_name_en' => 'Inactive Founder',
            'is_active' => false,
            'publish_status' => 'published',
            'published_at' => now()->subDay(),
        ]);

        $response = $this->getJson('/api/v1/founding-members');

        $response->assertOk()
            ->assertJsonPath('data.items.0.full_name', 'Visible Founder');

        $this->assertCount(1, $response->json('data.items'));
    }

    public function test_it_uses_nepali_locale_when_requested(): void
    {
        FoundingMember::factory()->create([
            'full_name_en' => 'English Name',
            'full_name_ne' => 'नेपाली नाम',
            'bio_en' => 'English bio',
            'bio_ne' => 'नेपाली परिचय',
            'is_active' => true,
            'publish_status' => 'published',
            'published_at' => now(),
        ]);

        $response = $this->getJson('/api/v1/founding-members?lang=ne');

        $response->assertOk()
            ->assertJsonPath('data.items.0.full_name', 'नेपाली नाम')
            ->assertJsonPath('data.items.0.bio', 'नेपाली परिचय');
    }
}
