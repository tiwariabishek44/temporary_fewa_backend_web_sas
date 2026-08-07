<?php

namespace Tests\Feature\PublicSite;

use App\Models\MembershipType;
use App\Models\MemberType;
use App\Models\MemberTypeEntry;
use App\Services\MemberTypes\MemberTypePublicService;
use App\Services\PublicSite\MembersDirectory;
use App\Support\Cache\MemberTypeCache;
use Illuminate\Support\Facades\Cache;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Public /members page — dynamic curated member-type sections.
 *
 * The board + founding hardcoded sections are replaced by a dynamic render of
 * all PUBLIC CURATED member types (each with its published entries). The
 * registered-members membership groups are KEPT untouched.
 *
 * Public web routes 404 without tenant context locally (see memory
 * feedback_tenant_api_tests_404_locally), so these tests exercise the
 * service/controller data path + render the Blade view directly, mirroring the
 * NewsTicker component-render approach.
 */
class PublicMembersMemberTypesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        MemberTypeCache::flush();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function curatedSchema(): array
    {
        return [
            [
                'slug' => 'full_name',
                'label_en' => 'Full Name',
                'label_ne' => 'पूरा नाम',
                'type' => 'text',
                'required' => true,
                'public_visible' => true,
                'order' => 0,
                'options' => null,
            ],
            [
                'slug' => 'designation',
                'label_en' => 'Designation',
                'label_ne' => 'पद',
                'type' => 'text',
                'required' => false,
                'public_visible' => true,
                'order' => 1,
                'options' => null,
            ],
            [
                'slug' => 'secret_note',
                'label_en' => 'Secret Note',
                'label_ne' => 'गोप्य टिप्पणी',
                'type' => 'text',
                'required' => false,
                'public_visible' => false,
                'order' => 2,
                'options' => null,
            ],
        ];
    }

    private function makeCuratedType(string $slug = 'leadership', bool $public = true): MemberType
    {
        return MemberType::create([
            'slug' => $slug,
            'name_en' => 'Leadership',
            'name_ne' => 'नेतृत्व',
            'mode' => MemberType::MODE_CURATED,
            'icon' => 'star',
            'color_token' => 'brand-primary',
            'order_index' => 1,
            'is_active' => true,
            'public_visible' => $public,
            'field_schema' => $this->curatedSchema(),
        ]);
    }

    private function makeEntry(MemberType $type, array $values, string $status, int $order = 0): MemberTypeEntry
    {
        return MemberTypeEntry::create([
            'member_type_id' => $type->id,
            'values' => $values,
            'order_index' => $order,
            'publish_status' => $status,
            'is_active' => true,
        ]);
    }

    // ------------------------------------------------------------------
    // Data path — service curatedSections()
    // ------------------------------------------------------------------

    public function test_curated_sections_include_only_published_entries_with_public_fields(): void
    {
        $type = $this->makeCuratedType();

        $alice = $this->makeEntry($type, [
            'full_name' => ['en' => 'Alice Sharma', 'ne' => 'एलिस शर्मा'],
            'designation' => ['en' => 'President', 'ne' => 'अध्यक्ष'],
            'secret_note' => 'hush hush',
        ], 'published', 0);

        $bob = $this->makeEntry($type, [
            'full_name' => ['en' => 'Bob Thapa', 'ne' => 'बब थापा'],
            'designation' => ['en' => 'Secretary', 'ne' => 'सचिव'],
        ], 'published', 1);

        // Draft — must be excluded.
        $this->makeEntry($type, [
            'full_name' => ['en' => 'Draft Person', 'ne' => 'ड्राफ्ट'],
        ], 'draft', 2);

        $sections = app(MemberTypePublicService::class)->curatedSections('en');

        $this->assertCount(1, $sections);
        $section = $sections[0];

        $this->assertSame($type->id, $section['id']);
        $this->assertSame('leadership', $section['slug']);
        $this->assertSame('Leadership', $section['name']);

        // Only the two public_visible fields are exposed (secret_note is absent).
        $fieldSlugs = array_column($section['fields'], 'slug');
        $this->assertSame(['full_name', 'designation'], $fieldSlugs);
        $this->assertSame('Full Name', $section['fields'][0]['label']);

        // Only the 2 published entries, in order.
        $this->assertCount(2, $section['entries']);
        $this->assertSame($alice->id, $section['entries'][0]['id']);
        $this->assertSame($bob->id, $section['entries'][1]['id']);

        // public values present, non-public stripped.
        $this->assertSame('Alice Sharma', $section['entries'][0]['values']['full_name']);
        $this->assertSame('President', $section['entries'][0]['values']['designation']);
        $this->assertArrayNotHasKey('secret_note', $section['entries'][0]['values']);
    }

    public function test_non_public_curated_type_is_absent(): void
    {
        $hidden = $this->makeCuratedType('hidden', public: false);
        $this->makeEntry($hidden, ['full_name' => ['en' => 'Ghost', 'ne' => 'भूत']], 'published');

        $sections = app(MemberTypePublicService::class)->curatedSections('en');

        $this->assertSame([], array_column($sections, 'slug'));
    }

    public function test_curated_type_with_no_published_entries_is_skipped(): void
    {
        $type = $this->makeCuratedType();
        $this->makeEntry($type, ['full_name' => ['en' => 'Draft Only', 'ne' => 'ड्राफ्ट']], 'draft');

        $sections = app(MemberTypePublicService::class)->curatedSections('en');

        $this->assertSame([], array_column($sections, 'slug'));
    }

    public function test_curated_sections_localize_to_nepali(): void
    {
        $type = $this->makeCuratedType();
        $this->makeEntry($type, [
            'full_name' => ['en' => 'Alice Sharma', 'ne' => 'एलिस शर्मा'],
            'designation' => ['en' => 'President', 'ne' => 'अध्यक्ष'],
        ], 'published');

        $sections = app(MemberTypePublicService::class)->curatedSections('ne');

        $this->assertCount(1, $sections);
        $this->assertSame('नेतृत्व', $sections[0]['name']);
        $this->assertSame('पूरा नाम', $sections[0]['fields'][0]['label']);
        $this->assertSame('एलिस शर्मा', $sections[0]['entries'][0]['values']['full_name']);
    }

    // ------------------------------------------------------------------
    // MembersDirectory delegation + no-regression on membership groups
    // ------------------------------------------------------------------

    public function test_members_directory_exposes_curated_sections_and_keeps_membership_groups(): void
    {
        $type = $this->makeCuratedType();
        $this->makeEntry($type, ['full_name' => ['en' => 'Alice Sharma', 'ne' => 'एलिस शर्मा']], 'published');

        // A registered-member membership type must still surface in groups.
        MembershipType::factory()->create([
            'name_en' => 'Regular Members',
            'is_active' => true,
        ]);

        $directory = app(MembersDirectory::class);

        $curated = $directory->curatedSections('en');
        $this->assertCount(1, $curated);
        $this->assertSame('leadership', $curated[0]['slug']);

        // membership_groups still produced (no regression).
        $full = $directory->fullDirectory('en');
        $this->assertArrayHasKey('membership_groups', $full);
        $groupNames = array_column($full['membership_groups'], 'type_name');
        $this->assertContains('Regular Members', $groupNames);
    }

    // ------------------------------------------------------------------
    // Rendered view — anchors, no Alpine, localization
    // ------------------------------------------------------------------

    public function test_rendered_view_has_section_anchor_per_type_and_no_alpine(): void
    {
        $type = $this->makeCuratedType();
        $this->makeEntry($type, [
            'full_name' => ['en' => 'Alice Sharma', 'ne' => 'एलिस शर्मा'],
            'designation' => ['en' => 'President', 'ne' => 'अध्यक्ष'],
        ], 'published');

        $directory = app(MembersDirectory::class);

        $html = view('public.members', [
            'curatedSections' => $directory->curatedSections('en'),
            'membershipGroups' => $directory->fullDirectory('en')['membership_groups'],
        ])->render();

        // Section anchor per curated type.
        $this->assertStringContainsString('id="type-leadership"', $html);
        // Nav anchor link to it.
        $this->assertStringContainsString('href="#type-leadership"', $html);
        // Entry values render.
        $this->assertStringContainsString('Alice Sharma', $html);
        $this->assertStringContainsString('President', $html);

        // No Alpine on the public page.
        $this->assertStringNotContainsString('x-data', $html);
    }

    public function test_rendered_view_localizes_to_nepali(): void
    {
        $type = $this->makeCuratedType();
        $this->makeEntry($type, [
            'full_name' => ['en' => 'Alice Sharma', 'ne' => 'एलिस शर्मा'],
        ], 'published');

        $directory = app(MembersDirectory::class);

        $html = view('public.members', [
            'curatedSections' => $directory->curatedSections('ne'),
            'membershipGroups' => $directory->fullDirectory('ne')['membership_groups'],
        ])->render();

        $this->assertStringContainsString('नेतृत्व', $html);
        $this->assertStringContainsString('एलिस शर्मा', $html);
    }
}
