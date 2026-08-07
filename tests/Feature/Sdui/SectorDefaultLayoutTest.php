<?php

namespace Tests\Feature\Sdui;

use App\Models\Sector;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SectorDefaultLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_sector_stores_default_layout_key(): void
    {
        $sector = Sector::create(['key' => 'coop', 'name' => 'Cooperative', 'default_layout_key' => 'cooperative']);

        $this->assertSame('cooperative', $sector->fresh()->default_layout_key);
    }
}
