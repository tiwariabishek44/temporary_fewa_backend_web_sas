<?php

namespace Tests\Unit\Services\Membership;

use App\Models\MembershipType;
use App\Services\Membership\CatalogService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class CatalogServiceCacheTest extends TestCase
{
    use RefreshDatabase;

    protected CatalogService $catalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->catalog = app(CatalogService::class);
        CatalogService::flushCache();
    }

    public function test_creating_a_membership_type_invalidates_active_types_cache(): void
    {
        MembershipType::factory()->create(['is_active' => true, 'name_en' => 'Alpha', 'code_numeric' => '1']);

        $first = $this->catalog->activeTypes();
        $this->assertCount(1, $first);

        MembershipType::factory()->create(['is_active' => true, 'name_en' => 'Beta', 'code_numeric' => '2']);

        $second = $this->catalog->activeTypes();
        $this->assertCount(2, $second, 'Cache should be invalidated when a MembershipType is created');
        $this->assertEqualsCanonicalizing(['Alpha', 'Beta'], $second->pluck('name_en')->all());
    }

    public function test_updating_a_membership_type_invalidates_active_types_cache(): void
    {
        $type = MembershipType::factory()->create(['is_active' => true, 'name_en' => 'OldName', 'code_numeric' => '1']);

        $first = $this->catalog->activeTypes();
        $this->assertSame('OldName', $first->first()->name_en);

        $type->update(['name_en' => 'NewName']);

        $second = $this->catalog->activeTypes();
        $this->assertSame('NewName', $second->first()->name_en, 'Cache should reflect updated name');
    }

    public function test_deleting_a_membership_type_invalidates_active_types_cache(): void
    {
        $type = MembershipType::factory()->create(['is_active' => true, 'code_numeric' => '1']);

        $this->assertCount(1, $this->catalog->activeTypes());

        $type->delete();

        $this->assertCount(0, $this->catalog->activeTypes(), 'Deleted type should disappear from catalog');
    }

    public function test_deactivating_a_membership_type_invalidates_active_types_cache(): void
    {
        $type = MembershipType::factory()->create(['is_active' => true, 'code_numeric' => '1']);

        $this->assertCount(1, $this->catalog->activeTypes());

        $type->update(['is_active' => false]);

        $this->assertCount(0, $this->catalog->activeTypes(), 'Deactivated type should disappear from catalog');
    }
}
