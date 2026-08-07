<?php

namespace Tests\Feature\Api\V1;

use App\Models\BoardMember;
use App\Models\VisionPage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class BoardApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_published_board_members(): void
    {
        BoardMember::factory()->create([
            'full_name_en' => 'Published Member',
            'role_title_en' => 'President',
            'is_active' => true,
            'publish_status' => 'published',
            'published_at' => now()->subDay(),
        ]);

        BoardMember::factory()->create([
            'full_name_en' => 'Draft Member',
            'role_title_en' => 'Secretary',
            'is_active' => true,
            'publish_status' => 'draft',
        ]);

        $response = $this->getJson('/api/v1/board/members');

        $response->assertOk()
            ->assertJsonPath('data.items.0.full_name', 'Published Member');
        $this->assertCount(1, $response->json('data.items'));
    }

    public function test_it_returns_board_member_detail_with_full_payload(): void
    {
        $member = BoardMember::factory()->create([
            'full_name_en' => 'Ram Bahadur Thapa',
            'full_name_ne' => 'राम बहादुर थापा',
            'role_title_en' => 'President',
            'role_title_ne' => 'अध्यक्ष',
            'bio_en' => 'Long English bio.',
            'bio_ne' => 'नेपाली परिचय।',
            'term_en' => '2024-2026',
            'term_ne' => '२०८१-२०८३',
            'email' => 'ram@ncda.org.np',
            'phone' => '+9779800000000',
            'facebook_url' => 'https://facebook.com/ram',
            'linkedin_url' => 'https://linkedin.com/in/ram',
            'order_index' => 1,
            'is_active' => true,
            'publish_status' => 'published',
            'published_at' => now()->subDay(),
        ]);

        $response = $this->getJson("/api/v1/board/members/{$member->id}");

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'id', 'full_name', 'role_title', 'photo_url', 'bio', 'term',
                    'email', 'phone', 'facebook_url', 'linkedin_url',
                    'order_index', 'published_at',
                ],
                'meta',
                'error',
            ])
            ->assertJsonPath('data.id', $member->id)
            ->assertJsonPath('data.full_name', 'Ram Bahadur Thapa')
            ->assertJsonPath('data.role_title', 'President')
            ->assertJsonPath('data.bio', 'Long English bio.')
            ->assertJsonPath('data.term', '2024-2026')
            ->assertJsonPath('data.email', 'ram@ncda.org.np')
            ->assertJsonPath('data.phone', '+9779800000000')
            ->assertJsonPath('data.facebook_url', 'https://facebook.com/ram')
            ->assertJsonPath('data.linkedin_url', 'https://linkedin.com/in/ram')
            ->assertJsonPath('data.order_index', 1);
    }

    public function test_board_member_detail_resolves_nepali_fields_with_lang_ne(): void
    {
        $member = BoardMember::factory()->create([
            'full_name_en' => 'Ram Bahadur Thapa',
            'full_name_ne' => 'राम बहादुर थापा',
            'role_title_en' => 'President',
            'role_title_ne' => 'अध्यक्ष',
            'bio_en' => 'English bio.',
            'bio_ne' => 'नेपाली परिचय।',
            'term_en' => '2024-2026',
            'term_ne' => '२०८१-२०८३',
            'is_active' => true,
            'publish_status' => 'published',
            'published_at' => now()->subDay(),
        ]);

        $response = $this->getJson("/api/v1/board/members/{$member->id}?lang=ne");

        $response->assertOk()
            ->assertJsonPath('data.full_name', 'राम बहादुर थापा')
            ->assertJsonPath('data.role_title', 'अध्यक्ष')
            ->assertJsonPath('data.bio', 'नेपाली परिचय।')
            ->assertJsonPath('data.term', '२०८१-२०८३');
    }

    public function test_board_member_detail_falls_back_to_english_when_nepali_missing(): void
    {
        $member = BoardMember::factory()->create([
            'full_name_en' => 'English Only',
            'full_name_ne' => null,
            'role_title_en' => 'Advisor',
            'role_title_ne' => null,
            'bio_en' => 'English bio.',
            'bio_ne' => null,
            'term_en' => '2024-2026',
            'term_ne' => null,
            'is_active' => true,
            'publish_status' => 'published',
            'published_at' => now()->subDay(),
        ]);

        $this->getJson("/api/v1/board/members/{$member->id}?lang=ne")
            ->assertOk()
            ->assertJsonPath('data.full_name', 'English Only')
            ->assertJsonPath('data.role_title', 'Advisor')
            ->assertJsonPath('data.bio', 'English bio.')
            ->assertJsonPath('data.term', '2024-2026');
    }

    public function test_board_member_detail_returns_null_for_empty_optional_fields(): void
    {
        $member = BoardMember::factory()->create([
            'is_active' => true,
            'publish_status' => 'published',
            'published_at' => now()->subDay(),
            'email' => null,
            'phone' => null,
            'facebook_url' => null,
            'linkedin_url' => null,
            'term_en' => null,
            'term_ne' => null,
            'photo_path' => null,
        ]);

        $this->getJson("/api/v1/board/members/{$member->id}")
            ->assertOk()
            ->assertJsonPath('data.email', null)
            ->assertJsonPath('data.phone', null)
            ->assertJsonPath('data.facebook_url', null)
            ->assertJsonPath('data.linkedin_url', null)
            ->assertJsonPath('data.term', null)
            ->assertJsonPath('data.photo_url', null);
    }

    public function test_board_member_detail_returns_404_when_not_published(): void
    {
        $member = BoardMember::factory()->create([
            'is_active' => true,
            'publish_status' => 'draft',
        ]);

        $this->getJson("/api/v1/board/members/{$member->id}")->assertNotFound();
    }

    public function test_board_member_detail_returns_404_when_inactive(): void
    {
        $member = BoardMember::factory()->create([
            'is_active' => false,
            'publish_status' => 'published',
            'published_at' => now()->subDay(),
        ]);

        $this->getJson("/api/v1/board/members/{$member->id}")->assertNotFound();
    }

    public function test_it_returns_published_vision_page(): void
    {
        VisionPage::query()->create([
            'slug' => 'about',
            'title_en' => 'About the Association',
            'body_en' => '<p>Body</p>',
            'publish_status' => 'published',
            'published_at' => now(),
        ]);

        $response = $this->getJson('/api/v1/vision/about');

        $response->assertOk()
            ->assertJsonPath('data.slug', 'about');
    }

    public function test_vision_page_returns_404_when_not_published(): void
    {
        VisionPage::query()->create([
            'slug' => 'draft',
            'title_en' => 'Draft page',
            'body_en' => 'Body',
            'publish_status' => 'draft',
        ]);

        $response = $this->getJson('/api/v1/vision/draft');

        $response->assertNotFound();
    }
}
