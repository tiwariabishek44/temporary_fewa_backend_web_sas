<?php

namespace Tests\Feature\Availability;

use App\Support\Availability\BusinessSourceResolver;
use App\Support\Availability\GenericBusinessSource;
use App\Support\Availability\NcdaBusinessSource;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class BusinessSourceResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_resolver_maps_keys_to_adapters(): void
    {
        $resolver = new BusinessSourceResolver;
        $this->assertInstanceOf(NcdaBusinessSource::class, $resolver->for('ncda_business_listings'));
        $this->assertInstanceOf(GenericBusinessSource::class, $resolver->for('business_listings'));
        $this->assertInstanceOf(GenericBusinessSource::class, $resolver->for('anything_else'));
    }

    public function test_generic_source_finds_active_listing_and_maps_fields(): void
    {
        // business_listings.user_id / district_id are FK-constrained, so the
        // referenced users/provinces/districts rows must exist first (fresh
        // migrate:fresh leaves these tables empty — no seeder runs).
        DB::table('users')->insert([
            'id' => 42,
            'name' => 'City Pharmacy Owner',
            'email' => 'city-pharmacy-owner@example.test',
            'password' => bcrypt('secret'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('provinces')->insert([
            'id' => 1,
            'name' => json_encode(['en' => 'Test Province']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('districts')->insert([
            'id' => 7,
            'province_id' => 1,
            'name' => json_encode(['en' => 'Test District']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // business_listings is a tenant migration, so it exists in the test DB.
        $id = DB::table('business_listings')->insertGetId([
            'user_id' => 42,
            'business_name' => 'City Pharmacy',
            'slug' => 'city-pharmacy',
            'phone_primary' => '9800000000',
            'district_id' => 7,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $source = new GenericBusinessSource;
        $this->assertTrue($source->tableExists());

        $ref = $source->find($id);
        $this->assertNotNull($ref);
        $this->assertSame('City Pharmacy', $ref->name);
        $this->assertSame(7, $ref->districtId);
        $this->assertSame(42, $ref->userId);
        $this->assertTrue($ref->isApproved());

        $byUser = $source->forUser(42);
        $this->assertNotNull($byUser);
        $this->assertSame($id, $byUser->id);
    }

    public function test_ncda_source_degrades_when_table_absent(): void
    {
        $source = new NcdaBusinessSource;
        // On main the ncda_business_listings table does not exist yet (fork unmerged).
        if (! $source->tableExists()) {
            $this->assertNull($source->find(1));
            $this->assertNull($source->forUser(1));
        } else {
            $this->assertTrue(true); // fork merged; nothing to assert here
        }
    }

    public function test_source_pointed_at_a_missing_table_degrades_to_null(): void
    {
        // Deterministic coverage for the degrade-to-null guarantee, independent
        // of whether ncda_business_listings happens to exist in the test DB:
        // point a source at a table name that can never exist.
        $source = new class extends GenericBusinessSource
        {
            protected string $table = 'definitely_missing_table_xyz';
        };

        $this->assertFalse($source->tableExists());
        $this->assertNull($source->find(1));
        $this->assertNull($source->forUser(1));
    }
}
