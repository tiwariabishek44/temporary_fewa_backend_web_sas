<?php

namespace Tests\Feature\MemberTypes;

use App\Models\MemberType;
use App\Models\MembershipType;
use App\Support\Cache\MemberTypeCache;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberTypeModelTest extends TestCase
{
    use RefreshDatabase;

    private function makeMembershipType(): MembershipType
    {
        return MembershipType::factory()->create();
    }

    private function makeCuratedType(array $overrides = []): MemberType
    {
        return MemberType::create(array_merge([
            'slug' => 'board-members',
            'name_en' => 'Board Members',
            'mode' => MemberType::MODE_CURATED,
            'field_schema' => [
                [
                    'slug' => 'role_title',
                    'label_en' => 'Role',
                    'type' => 'text',
                    'required' => false,
                    'public_visible' => true,
                    'order' => 10,
                ],
            ],
        ], $overrides));
    }

    // -------------------------------------------------------------------------
    // Constants
    // -------------------------------------------------------------------------

    public function test_mode_constants_are_correct(): void
    {
        $this->assertSame('curated', MemberType::MODE_CURATED);
        $this->assertSame('registration', MemberType::MODE_REGISTRATION);
    }

    public function test_icons_constant_is_a_non_empty_array(): void
    {
        $this->assertIsArray(MemberType::ICONS);
        $this->assertNotEmpty(MemberType::ICONS);
        $this->assertContains('users', MemberType::ICONS);
    }

    public function test_colors_constant_is_a_non_empty_array(): void
    {
        $this->assertIsArray(MemberType::COLORS);
        $this->assertNotEmpty(MemberType::COLORS);
        $this->assertContains('brand-primary', MemberType::COLORS);
    }

    // -------------------------------------------------------------------------
    // JSON cast + defaults
    // -------------------------------------------------------------------------

    public function test_field_schema_casts_to_array_on_reload(): void
    {
        $type = $this->makeCuratedType();

        $reloaded = MemberType::find($type->id);

        $this->assertIsArray($reloaded->field_schema);
        $this->assertCount(1, $reloaded->field_schema);
        $this->assertSame('role_title', $reloaded->field_schema[0]['slug']);
    }

    public function test_null_field_schema_casts_to_null(): void
    {
        $type = MemberType::create([
            'slug' => 'exec',
            'name_en' => 'Executive',
            'mode' => MemberType::MODE_CURATED,
        ]);

        $reloaded = MemberType::find($type->id);

        $this->assertNull($reloaded->field_schema);
    }

    public function test_column_defaults_are_applied(): void
    {
        $type = $this->makeCuratedType();
        $reloaded = MemberType::find($type->id);

        $this->assertTrue($reloaded->is_active);
        $this->assertTrue($reloaded->public_visible);
        $this->assertFalse($reloaded->registration_open);
        $this->assertSame(0, $reloaded->order_index);
    }

    public function test_boolean_casts_are_applied(): void
    {
        $type = $this->makeCuratedType([
            'slug' => 'casted',
            'is_active' => true,
            'public_visible' => false,
            'registration_open' => false,
        ]);

        $reloaded = MemberType::find($type->id);

        $this->assertIsBool($reloaded->is_active);
        $this->assertIsBool($reloaded->public_visible);
        $this->assertIsBool($reloaded->registration_open);
        $this->assertIsInt($reloaded->order_index);
    }

    // -------------------------------------------------------------------------
    // Relations
    // -------------------------------------------------------------------------

    public function test_membership_type_relation_resolves(): void
    {
        $mt = $this->makeMembershipType();

        $type = MemberType::create([
            'slug' => 'reg-type',
            'name_en' => 'Registration Type',
            'mode' => MemberType::MODE_REGISTRATION,
            'membership_type_id' => $mt->id,
        ]);

        $this->assertNotNull($type->membershipType);
        $this->assertSame($mt->id, $type->membershipType->id);
    }

    public function test_entries_relation_returns_has_many(): void
    {
        $type = $this->makeCuratedType();

        // Relation should resolve even with zero entries
        $this->assertCount(0, $type->entries);
    }

    // -------------------------------------------------------------------------
    // Scopes
    // -------------------------------------------------------------------------

    public function test_scope_active_filters_by_is_active(): void
    {
        $this->makeCuratedType(['slug' => 'active-one', 'is_active' => true]);
        MemberType::create([
            'slug' => 'inactive-one',
            'name_en' => 'Inactive',
            'mode' => MemberType::MODE_CURATED,
            'is_active' => false,
        ]);

        $results = MemberType::query()->active()->get();

        $this->assertCount(1, $results);
        $this->assertSame('active-one', $results->first()->slug);
    }

    public function test_scope_public_requires_is_active_and_public_visible(): void
    {
        // active + public_visible → included
        $this->makeCuratedType(['slug' => 'pub-1', 'is_active' => true, 'public_visible' => true]);

        // active + NOT public_visible → excluded
        MemberType::create([
            'slug' => 'hidden',
            'name_en' => 'Hidden',
            'mode' => MemberType::MODE_CURATED,
            'is_active' => true,
            'public_visible' => false,
        ]);

        // NOT active + public_visible → excluded
        MemberType::create([
            'slug' => 'inactive-pub',
            'name_en' => 'Inactive Public',
            'mode' => MemberType::MODE_CURATED,
            'is_active' => false,
            'public_visible' => true,
        ]);

        $results = MemberType::query()->public()->get();

        $this->assertCount(1, $results);
        $this->assertSame('pub-1', $results->first()->slug);
    }

    public function test_scope_ordered_sorts_by_order_index_then_id(): void
    {
        $b = MemberType::create(['slug' => 'b', 'name_en' => 'B', 'mode' => MemberType::MODE_CURATED, 'order_index' => 2]);
        $a = MemberType::create(['slug' => 'a', 'name_en' => 'A', 'mode' => MemberType::MODE_CURATED, 'order_index' => 1]);

        $results = MemberType::query()->ordered()->pluck('slug')->toArray();

        $this->assertSame(['a', 'b'], $results);
    }

    public function test_scope_curated_filters_by_mode(): void
    {
        $this->makeCuratedType(['slug' => 'curated-one']);
        MemberType::create([
            'slug' => 'reg-one',
            'name_en' => 'Reg',
            'mode' => MemberType::MODE_REGISTRATION,
        ]);

        $results = MemberType::query()->curated()->get();

        $this->assertCount(1, $results);
        $this->assertSame(MemberType::MODE_CURATED, $results->first()->mode);
    }

    public function test_scope_registration_filters_by_mode(): void
    {
        $this->makeCuratedType(['slug' => 'curated-two']);
        MemberType::create([
            'slug' => 'reg-two',
            'name_en' => 'Reg Two',
            'mode' => MemberType::MODE_REGISTRATION,
        ]);

        $results = MemberType::query()->registration()->get();

        $this->assertCount(1, $results);
        $this->assertSame(MemberType::MODE_REGISTRATION, $results->first()->mode);
    }

    // -------------------------------------------------------------------------
    // Cache flush via booted()
    // -------------------------------------------------------------------------

    public function test_saving_flushes_member_type_cache_version(): void
    {
        // Prime a version
        MemberTypeCache::flush(); // bumps to 2 (starting from 1)
        $versionBefore = MemberTypeCache::version();

        // Creating a new MemberType triggers saved → flush
        $this->makeCuratedType(['slug' => 'cache-test']);

        $this->assertGreaterThan($versionBefore, MemberTypeCache::version());
    }

    public function test_deleting_flushes_member_type_cache_version(): void
    {
        $type = $this->makeCuratedType(['slug' => 'delete-flush']);
        $versionBefore = MemberTypeCache::version();

        $type->delete();

        $this->assertGreaterThan($versionBefore, MemberTypeCache::version());
    }
}
