<?php

namespace Tests\Feature\Models;

use App\Models\Sector;
use Database\Seeders\SectorSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SectorTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_five_default_sectors(): void
    {
        $this->seed(SectorSeeder::class);

        $keys = Sector::orderBy('key')->pluck('key')->all();
        $this->assertSame(['cooperative', 'generic', 'ngo', 'tourism', 'trade'], $keys);

        $this->assertSame('Generic / All', Sector::where('key', 'generic')->first()->name);
        $this->assertTrue(Sector::where('key', 'cooperative')->first()->is_active);
    }

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(SectorSeeder::class);
        $this->seed(SectorSeeder::class);

        $this->assertSame(5, Sector::count());
    }

    public function test_sector_has_unique_key(): void
    {
        Sector::create(['key' => 'foo', 'name' => 'Foo']);
        $this->expectException(\Illuminate\Database\QueryException::class);
        Sector::create(['key' => 'foo', 'name' => 'Foo Dup']);
    }
}
