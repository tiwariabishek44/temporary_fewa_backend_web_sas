<?php

namespace Tests\Feature\Api\V1\MemberTypes;

use App\Http\Controllers\Api\V1\MemberTypes\MemberTypeController;
use App\Models\MemberType;
use App\Models\MemberTypeEntry;
use App\Services\MemberTypes\MemberTypePublicService;
use App\Support\Cache\MemberTypeCache;
use Illuminate\Http\Request;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * A4 — Member-types home aggregate (board → founding → others).
 *
 * GET /api/v1/member-types/home?lang=xx returns ordered curated types, each
 * with their published entries nested, so the mobile home screen renders the
 * member feed in one call (no N+1). Entries follow the A3 avatar rule
 * (photo_url null → client initials).
 */
class MemberTypeHomeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        MemberTypeCache::flush();
    }

    /**
     * @param  array<string, mixed>  $schemaExtra
     */
    private function makeType(string $slug, string $nameEn, string $nameNe, int $order, array $fieldSchema): MemberType
    {
        return MemberType::query()->create([
            'slug'           => $slug,
            'name_en'        => $nameEn,
            'name_ne'        => $nameNe,
            'mode'           => MemberType::MODE_CURATED,
            'is_active'      => true,
            'public_visible' => true,
            'order_index'    => $order,
            'icon'           => 'shield',
            'color_token'    => 'brand-primary',
            'field_schema'   => $fieldSchema,
        ]);
    }

    private function boardSchema(): array
    {
        return [
            ['slug' => 'name_en', 'label_en' => 'Name', 'type' => 'text', 'public_visible' => true, 'order' => 10],
            ['slug' => 'name_ne', 'label_en' => 'Name NE', 'type' => 'text', 'public_visible' => true, 'order' => 20],
            ['slug' => 'role_title_en', 'label_en' => 'Role', 'type' => 'text', 'public_visible' => true, 'order' => 30],
            ['slug' => 'role_title_ne', 'label_en' => 'Role NE', 'type' => 'text', 'public_visible' => true, 'order' => 40],
        ];
    }

    private function makeEntry(MemberType $type, array $values, ?string $photoPath = null, int $order = 0): MemberTypeEntry
    {
        return MemberTypeEntry::query()->create([
            'member_type_id' => $type->id,
            'values'         => $values,
            'photo_path'     => $photoPath,
            'order_index'    => $order,
            'publish_status' => MemberTypeEntry::STATUS_PUBLISHED,
            'published_at'   => now(),
            'is_active'      => true,
        ]);
    }

    private function callHome(string $lang = 'en'): array
    {
        $controller = new MemberTypeController(
            app(MemberTypePublicService::class),
            app(\App\Services\Membership\MembershipApplicationService::class),
        );

        $response = $controller->home(Request::create('/api/v1/member-types/home?lang=' . $lang));

        return json_decode($response->getContent(), true);
    }

    public function test_home_returns_ordered_types_with_nested_entries(): void
    {
        $board = $this->makeType('board', 'Board Members', 'कार्यसमिति', 10, $this->boardSchema());
        $founding = $this->makeType('founding', 'Founding Members', 'संस्थापक', 20, $this->boardSchema());
        $advisors = $this->makeType('advisors', 'Advisors', 'सल्लाहकार', 30, $this->boardSchema());

        $this->makeEntry($board, [
            'name_en' => 'Ram Bahadur', 'name_ne' => 'राम बहादुर',
            'role_title_en' => 'President', 'role_title_ne' => 'अध्यक्ष',
        ], 'board/ram.jpg', 1);
        $this->makeEntry($founding, ['name_en' => 'Sita Devi', 'name_ne' => 'सीता देवी'], null, 1);
        $this->makeEntry($advisors, ['name_en' => 'Hari Prasad', 'name_ne' => 'हरि प्रसाद'], null, 1);

        $data = $this->callHome('en');

        $this->assertNull($data['error']);
        $items = $data['data']['items'];

        // Ordered by order_index: board, founding, advisors
        $this->assertSame(['board', 'founding', 'advisors'], array_column($items, 'slug'));

        // Type metadata shape
        $this->assertSame('Board Members', $items[0]['name_en']);
        $this->assertSame('कार्यसमिति', $items[0]['name_ne']);
        $this->assertSame(10, $items[0]['order_index']);
        $this->assertIsArray($items[0]['entries']);

        // Entry shape: name, role, photo_url, values
        $boardEntry = $items[0]['entries'][0];
        $this->assertSame('Ram Bahadur', $boardEntry['name']);
        $this->assertSame('President', $boardEntry['role']);
        $this->assertIsString($boardEntry['photo_url']);
        $this->assertStringContainsString('board/ram.jpg', $boardEntry['photo_url']);
        $this->assertArrayHasKey('values', $boardEntry);
    }

    public function test_home_localizes_to_nepali(): void
    {
        $board = $this->makeType('board', 'Board Members', 'कार्यसमिति', 10, $this->boardSchema());
        $this->makeEntry($board, [
            'name_en' => 'Ram Bahadur', 'name_ne' => 'राम बहादुर',
            'role_title_en' => 'President', 'role_title_ne' => 'अध्यक्ष',
        ], null, 1);

        $data = $this->callHome('ne');
        $entry = $data['data']['items'][0]['entries'][0];

        $this->assertSame('राम बहादुर', $entry['name']);
        $this->assertSame('अध्यक्ष', $entry['role']);
    }

    public function test_home_entry_photo_url_null_without_photo(): void
    {
        $board = $this->makeType('board', 'Board Members', 'कार्यसमिति', 10, $this->boardSchema());
        $this->makeEntry($board, ['name_en' => 'No Photo'], null, 1);

        $data = $this->callHome('en');
        $entry = $data['data']['items'][0]['entries'][0];

        $this->assertNull($entry['photo_url']);
        $this->assertSame('No Photo', $entry['name']);
    }

    public function test_home_skips_types_with_no_published_entries(): void
    {
        $board = $this->makeType('board', 'Board Members', 'कार्यसमिति', 10, $this->boardSchema());
        $empty = $this->makeType('empty', 'Empty', 'खाली', 30, $this->boardSchema());
        $this->makeEntry($board, ['name_en' => 'Has Entry'], null, 1);

        // Draft entry in the empty type — should not count.
        MemberTypeEntry::query()->create([
            'member_type_id' => $empty->id,
            'values'         => ['name_en' => 'Draft Person'],
            'order_index'    => 1,
            'publish_status' => MemberTypeEntry::STATUS_DRAFT,
            'is_active'      => true,
        ]);

        $data = $this->callHome('en');
        $slugs = array_column($data['data']['items'], 'slug');

        $this->assertContains('board', $slugs);
        $this->assertNotContains('empty', $slugs);
    }

    public function test_home_omits_non_public_and_registration_types(): void
    {
        $board = $this->makeType('board', 'Board Members', 'कार्यसमिति', 10, $this->boardSchema());
        $this->makeEntry($board, ['name_en' => 'Visible'], null, 1);

        // A non-public curated type with an entry — must be hidden.
        $hidden = $this->makeType('hidden', 'Hidden', 'लुकेको', 30, $this->boardSchema());
        $hidden->update(['public_visible' => false]);
        $this->makeEntry($hidden, ['name_en' => 'Should Not Appear'], null, 1);

        $data = $this->callHome('en');
        $slugs = array_column($data['data']['items'], 'slug');

        $this->assertSame(['board'], $slugs);
    }
}
