<?php

namespace Tests\Feature\MemberTypes;

use App\Models\Member;
use App\Models\MemberType;
use App\Models\MemberTypeEntry;
use App\Support\Cache\MemberTypeCache;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberTypeEntryModelTest extends TestCase
{
    use RefreshDatabase;

    private function makeCuratedType(): MemberType
    {
        return MemberType::create([
            'slug' => 'board-members',
            'name_en' => 'Board Members',
            'mode' => MemberType::MODE_CURATED,
        ]);
    }

    private function makeEntry(MemberType $type, array $overrides = []): MemberTypeEntry
    {
        return MemberTypeEntry::create(array_merge([
            'member_type_id' => $type->id,
            'values' => ['name' => ['en' => 'Asha', 'ne' => 'आशा']],
            'publish_status' => MemberTypeEntry::STATUS_PUBLISHED,
        ], $overrides));
    }

    // -------------------------------------------------------------------------
    // Constants
    // -------------------------------------------------------------------------

    public function test_status_constants_are_correct(): void
    {
        $this->assertSame('draft', MemberTypeEntry::STATUS_DRAFT);
        $this->assertSame('published', MemberTypeEntry::STATUS_PUBLISHED);
        $this->assertSame('archived', MemberTypeEntry::STATUS_ARCHIVED);
    }

    // -------------------------------------------------------------------------
    // JSON cast
    // -------------------------------------------------------------------------

    public function test_values_casts_to_array_on_reload(): void
    {
        $type = $this->makeCuratedType();
        $entry = $this->makeEntry($type);

        $reloaded = MemberTypeEntry::find($entry->id);

        $this->assertIsArray($reloaded->values);
        $this->assertArrayHasKey('name', $reloaded->values);
    }

    public function test_published_at_casts_to_carbon(): void
    {
        $type = $this->makeCuratedType();
        $entry = MemberTypeEntry::create([
            'member_type_id' => $type->id,
            'publish_status' => MemberTypeEntry::STATUS_PUBLISHED,
            'published_at' => '2026-06-12 10:00:00',
        ]);

        $reloaded = MemberTypeEntry::find($entry->id);

        $this->assertInstanceOf(\Illuminate\Support\Carbon::class, $reloaded->published_at);
    }

    public function test_boolean_and_int_casts_are_applied(): void
    {
        $type = $this->makeCuratedType();
        $entry = $this->makeEntry($type, ['is_active' => true, 'order_index' => 5]);

        $reloaded = MemberTypeEntry::find($entry->id);

        $this->assertIsBool($reloaded->is_active);
        $this->assertIsInt($reloaded->order_index);
        $this->assertSame(5, $reloaded->order_index);
    }

    // -------------------------------------------------------------------------
    // valueFor helper
    // -------------------------------------------------------------------------

    public function test_value_for_returns_locale_specific_value(): void
    {
        $type = $this->makeCuratedType();
        $entry = $this->makeEntry($type);

        $reloaded = MemberTypeEntry::find($entry->id);

        $this->assertSame('आशा', $reloaded->valueFor('name', 'ne'));
        $this->assertSame('Asha', $reloaded->valueFor('name', 'en'));
    }

    public function test_value_for_falls_back_to_en_when_locale_missing(): void
    {
        $type = $this->makeCuratedType();
        $entry = MemberTypeEntry::create([
            'member_type_id' => $type->id,
            'values' => ['name' => ['en' => 'Ram']],
            'publish_status' => MemberTypeEntry::STATUS_DRAFT,
        ]);

        $reloaded = MemberTypeEntry::find($entry->id);

        // 'ne' key absent → should fall back to 'en'
        $this->assertSame('Ram', $reloaded->valueFor('name', 'ne'));
    }

    public function test_value_for_returns_scalar_value_without_locale(): void
    {
        $type = $this->makeCuratedType();
        $entry = MemberTypeEntry::create([
            'member_type_id' => $type->id,
            'values' => ['title' => 'Chairman'],
            'publish_status' => MemberTypeEntry::STATUS_DRAFT,
        ]);

        $reloaded = MemberTypeEntry::find($entry->id);

        $this->assertSame('Chairman', $reloaded->valueFor('title'));
        $this->assertSame('Chairman', $reloaded->valueFor('title', 'ne')); // scalar, no locale split
    }

    public function test_value_for_returns_null_for_missing_slug(): void
    {
        $type = $this->makeCuratedType();
        $entry = $this->makeEntry($type);

        $this->assertNull($entry->valueFor('nonexistent_slug'));
    }

    // -------------------------------------------------------------------------
    // Scopes
    // -------------------------------------------------------------------------

    public function test_scope_published_filters_by_publish_status(): void
    {
        $type = $this->makeCuratedType();

        $this->makeEntry($type, ['publish_status' => MemberTypeEntry::STATUS_PUBLISHED]);

        MemberTypeEntry::create([
            'member_type_id' => $type->id,
            'publish_status' => MemberTypeEntry::STATUS_DRAFT,
        ]);

        MemberTypeEntry::create([
            'member_type_id' => $type->id,
            'publish_status' => MemberTypeEntry::STATUS_ARCHIVED,
        ]);

        $results = MemberTypeEntry::query()->published()->get();

        $this->assertCount(1, $results);
        $this->assertSame(MemberTypeEntry::STATUS_PUBLISHED, $results->first()->publish_status);
    }

    // -------------------------------------------------------------------------
    // Relations
    // -------------------------------------------------------------------------

    public function test_member_type_relation_resolves(): void
    {
        $type = $this->makeCuratedType();
        $entry = $this->makeEntry($type);

        $this->assertNotNull($entry->memberType);
        $this->assertSame($type->id, $entry->memberType->id);
    }

    public function test_member_relation_resolves_when_linked(): void
    {
        $type = $this->makeCuratedType();
        $member = Member::factory()->create();

        $entry = MemberTypeEntry::create([
            'member_type_id' => $type->id,
            'member_id' => $member->id,
            'publish_status' => MemberTypeEntry::STATUS_DRAFT,
        ]);

        $this->assertNotNull($entry->member);
        $this->assertSame($member->id, $entry->member->id);
    }

    public function test_member_relation_is_null_when_not_linked(): void
    {
        $type = $this->makeCuratedType();
        $entry = $this->makeEntry($type);

        $this->assertNull($entry->member);
    }

    // -------------------------------------------------------------------------
    // Cache flush via booted()
    // -------------------------------------------------------------------------

    public function test_saving_entry_flushes_member_type_cache(): void
    {
        $type = $this->makeCuratedType();
        $versionBefore = MemberTypeCache::version();

        $this->makeEntry($type);

        $this->assertGreaterThan($versionBefore, MemberTypeCache::version());
    }

    public function test_deleting_entry_flushes_member_type_cache(): void
    {
        $type = $this->makeCuratedType();
        $entry = $this->makeEntry($type);

        $versionBefore = MemberTypeCache::version();
        $entry->delete();

        $this->assertGreaterThan($versionBefore, MemberTypeCache::version());
    }

    // -------------------------------------------------------------------------
    // MemberTypeCache version counter
    // -------------------------------------------------------------------------

    public function test_member_type_cache_flush_increments_version(): void
    {
        $v1 = MemberTypeCache::version();
        MemberTypeCache::flush();
        $v2 = MemberTypeCache::version();

        $this->assertSame($v1 + 1, $v2);
    }

    public function test_member_type_cache_remember_public_uses_version_in_key(): void
    {
        $locale = 'en';
        $callCount = 0;

        // First call — populates cache
        MemberTypeCache::rememberPublic($locale, function () use (&$callCount) {
            $callCount++;

            return ['item' => 'a'];
        });

        // Second call — should hit cache, callback NOT called
        MemberTypeCache::rememberPublic($locale, function () use (&$callCount) {
            $callCount++;

            return ['item' => 'b'];
        });

        $this->assertSame(1, $callCount, 'Callback should only be called once (second call from cache)');

        // After flush, version increments, old key unreachable → callback called again
        MemberTypeCache::flush();

        $callCount = 0;
        MemberTypeCache::rememberPublic($locale, function () use (&$callCount) {
            $callCount++;

            return ['item' => 'c'];
        });

        $this->assertSame(1, $callCount, 'After flush, cache miss expected — callback should execute');
    }
}
