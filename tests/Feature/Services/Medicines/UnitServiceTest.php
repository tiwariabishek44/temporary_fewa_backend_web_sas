<?php

namespace Tests\Feature\Services\Medicines;

use App\Models\Unit;
use App\Services\Medicines\UnitService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Replaces LookupServicesTest's MedicineFormService + PackSizeService cases,
 * which retired with their tables (`units` absorbed both on 2026-07-14).
 */
class UnitServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_slugifies_the_name(): void
    {
        $unit = app(UnitService::class)->create(['name' => 'Blister Strip', 'is_active' => true]);

        $this->assertSame('blister-strip', $unit->slug);
        $this->assertTrue($unit->is_active);
    }

    public function test_create_generates_a_unique_slug_on_collision(): void
    {
        $svc = app(UnitService::class);

        $first = $svc->create(['name' => 'Strip']);
        $second = $svc->create(['name' => 'Strip']);

        $this->assertSame('strip', $first->slug);
        $this->assertNotSame($first->slug, $second->slug);
    }

    /**
     * `units` soft-deletes, and `slug` is UNIQUE at the DB level — a unique index
     * does NOT ignore soft-deleted rows. Re-creating a unit whose name matches a
     * trashed one must therefore not collide, or the insert raises a raw 23000.
     */
    public function test_slug_generation_accounts_for_soft_deleted_units(): void
    {
        $svc = app(UnitService::class);

        $trashed = $svc->create(['name' => 'Sachet']);
        $svc->delete($trashed);
        $this->assertSoftDeleted('units', ['id' => $trashed->id]);

        $fresh = $svc->create(['name' => 'Sachet']);

        $this->assertNotSame('sachet', $fresh->slug);
        $this->assertTrue($fresh->exists);
    }

    public function test_update_reslugs_only_when_the_name_changes(): void
    {
        $svc = app(UnitService::class);

        $unit = $svc->create(['name' => 'Bottle']);
        $svc->update($unit, ['sort_order' => 9]);

        $this->assertSame('bottle', $unit->fresh()->slug);

        $svc->update($unit, ['name' => 'Glass Bottle']);
        $this->assertSame('glass-bottle', $unit->fresh()->slug);
    }

    public function test_find_or_create_by_name_is_case_insensitive(): void
    {
        $svc = app(UnitService::class);

        $created = $svc->create(['name' => 'Tablet']);
        $found = $svc->findOrCreateByName('tablet');

        $this->assertSame($created->id, $found->id);
        $this->assertSame(1, Unit::query()->count());
    }

    public function test_find_or_create_by_name_creates_a_missing_unit(): void
    {
        $unit = app(UnitService::class)->findOrCreateByName('Ampoule');

        $this->assertTrue($unit->exists);
        $this->assertSame('ampoule', $unit->slug);
        $this->assertTrue($unit->is_active);
    }
}
