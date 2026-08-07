<?php

namespace Tests\Feature\Api\V1;

use App\Http\Controllers\Api\V1\Board\MemberController;
use App\Models\BoardMember;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Controller-level coverage for the board member detail endpoint.
 *
 * The HTTP-level assertions live in BoardApiTest (which mirrors the repo's
 * established tenant-API test pattern). Those tenant-API routes 404 when run in
 * local isolation without a tenant-for-localhost (documented behaviour — see
 * memory note feedback_tenant_api_tests_404_locally; the established
 * PressReleaseShowApiTest exhibits the identical 404 in isolation). This class
 * invokes MemberController::show() directly so the payload shape, locale
 * resolution, null handling, and the published+active 404 gate are verified
 * deterministically regardless of tenant routing context.
 */
class BoardMemberShowControllerTest extends TestCase
{
    use RefreshDatabase;

    private function show(BoardMember $member, array $query = []): array
    {
        $request = Request::create('/api/v1/board/members/'.$member->id, 'GET', $query);
        $this->app->instance('request', $request);

        $response = (new MemberController)->show($member);

        return json_decode($response->getContent(), true);
    }

    public function test_show_returns_full_english_payload(): void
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

        $payload = $this->show($member);

        // Envelope shape (ApiResponse::success → data/meta/error).
        $this->assertArrayHasKey('data', $payload);
        $this->assertArrayHasKey('meta', $payload);
        $this->assertArrayHasKey('error', $payload);
        $this->assertNull($payload['error']);

        $data = $payload['data'];
        $this->assertSame([
            'id', 'full_name', 'role_title', 'photo_url', 'bio', 'term',
            'email', 'phone', 'facebook_url', 'linkedin_url',
            'order_index', 'published_at',
        ], array_keys($data));

        $this->assertSame($member->id, $data['id']);
        $this->assertSame('Ram Bahadur Thapa', $data['full_name']);
        $this->assertSame('President', $data['role_title']);
        $this->assertSame('Long English bio.', $data['bio']);
        $this->assertSame('2024-2026', $data['term']);
        $this->assertSame('ram@ncda.org.np', $data['email']);
        $this->assertSame('+9779800000000', $data['phone']);
        $this->assertSame('https://facebook.com/ram', $data['facebook_url']);
        $this->assertSame('https://linkedin.com/in/ram', $data['linkedin_url']);
        $this->assertSame(1, $data['order_index']);
        $this->assertNotNull($data['published_at']);
    }

    public function test_show_resolves_nepali_fields_with_lang_ne(): void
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

        $data = $this->show($member, ['lang' => 'ne'])['data'];

        $this->assertSame('राम बहादुर थापा', $data['full_name']);
        $this->assertSame('अध्यक्ष', $data['role_title']);
        $this->assertSame('नेपाली परिचय।', $data['bio']);
        $this->assertSame('२०८१-२०८३', $data['term']);
    }

    public function test_show_falls_back_to_english_when_nepali_missing(): void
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

        $data = $this->show($member, ['lang' => 'ne'])['data'];

        $this->assertSame('English Only', $data['full_name']);
        $this->assertSame('Advisor', $data['role_title']);
        $this->assertSame('English bio.', $data['bio']);
        $this->assertSame('2024-2026', $data['term']);
    }

    public function test_show_returns_null_for_empty_optional_fields(): void
    {
        $member = BoardMember::factory()->create([
            'email' => null,
            'phone' => null,
            'facebook_url' => null,
            'linkedin_url' => null,
            'term_en' => null,
            'term_ne' => null,
            'photo_path' => null,
            'is_active' => true,
            'publish_status' => 'published',
            'published_at' => now()->subDay(),
        ]);

        $data = $this->show($member)['data'];

        $this->assertNull($data['email']);
        $this->assertNull($data['phone']);
        $this->assertNull($data['facebook_url']);
        $this->assertNull($data['linkedin_url']);
        $this->assertNull($data['term']);
        $this->assertNull($data['photo_url']);
    }

    public function test_show_aborts_404_for_unpublished_member(): void
    {
        $member = BoardMember::factory()->create([
            'is_active' => true,
            'publish_status' => 'draft',
        ]);

        $this->expectException(NotFoundHttpException::class);
        $this->show($member);
    }

    public function test_show_aborts_404_for_inactive_member(): void
    {
        $member = BoardMember::factory()->create([
            'is_active' => false,
            'publish_status' => 'published',
            'published_at' => now()->subDay(),
        ]);

        $this->expectException(NotFoundHttpException::class);
        $this->show($member);
    }
}
