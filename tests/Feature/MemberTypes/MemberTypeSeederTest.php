<?php

namespace Tests\Feature\MemberTypes;

use App\Models\MemberType;
use Database\Seeders\MemberTypeSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberTypeSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_exactly_two_member_types(): void
    {
        (new MemberTypeSeeder())->run();

        $this->assertSame(2, MemberType::count());

        $slugs = MemberType::orderBy('order_index')->pluck('slug')->toArray();
        $this->assertSame(['board', 'founding'], $slugs);
    }

    public function test_both_types_are_curated_and_public(): void
    {
        (new MemberTypeSeeder())->run();

        $board = MemberType::where('slug', 'board')->firstOrFail();
        $founding = MemberType::where('slug', 'founding')->firstOrFail();

        foreach ([$board, $founding] as $type) {
            $this->assertSame(MemberType::MODE_CURATED, $type->mode);
            $this->assertTrue($type->public_visible);
            $this->assertTrue($type->is_active);
        }
    }

    public function test_board_field_schema_contains_role_title_en(): void
    {
        (new MemberTypeSeeder())->run();

        $board = MemberType::where('slug', 'board')->firstOrFail();

        $this->assertIsArray($board->field_schema);

        $slugs = array_column($board->field_schema, 'slug');
        $this->assertContains('role_title_en', $slugs);
        $this->assertContains('name_en', $slugs);
        $this->assertContains('bio_en', $slugs);
    }

    public function test_founding_field_schema_has_no_role_title_but_has_name_and_bio(): void
    {
        (new MemberTypeSeeder())->run();

        $founding = MemberType::where('slug', 'founding')->firstOrFail();

        $this->assertIsArray($founding->field_schema);

        $slugs = array_column($founding->field_schema, 'slug');
        $this->assertNotContains('role_title_en', $slugs);
        $this->assertNotContains('role_title_ne', $slugs);
        $this->assertContains('name_en', $slugs);
        $this->assertContains('bio_en', $slugs);
    }

    public function test_seeder_is_idempotent(): void
    {
        (new MemberTypeSeeder())->run();
        (new MemberTypeSeeder())->run();

        $this->assertSame(2, MemberType::count());

        $board = MemberType::where('slug', 'board')->firstOrFail();
        $this->assertSame('Board Members', $board->name_en);
    }
}
