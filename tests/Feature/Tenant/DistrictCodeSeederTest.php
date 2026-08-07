<?php

namespace Tests\Feature\Tenant;

use App\Models\District;
use Database\Seeders\NepalAdministrativeDivisionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 6 cutover polish: an audit found districts.code NULL on 27/28 prod
 * tenants because DistrictCodeSeeder was never wired into provisioning, and
 * even when run manually it missed 6 districts whose tenant-DB spelling
 * (Dhanusha, Kavrepalanchok, Eastern/Western Rukum, Nawalpur, Parasi) is a
 * legacy/split variant of the canonical SVG-map keys. This exercises the
 * fix end-to-end: NepalAdministrativeDivisionsSeeder now calls
 * DistrictCodeSeeder internally, and DistrictCodeSeeder now aliases the 6
 * legacy names to their SVG path codes -- so every freshly provisioned
 * tenant gets a fully-coded districts table (choropleth + member-map both
 * key on districts.code).
 */
class DistrictCodeSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_districts_all_get_svg_codes_after_divisions_seeder(): void
    {
        $this->seed(NepalAdministrativeDivisionsSeeder::class);

        $this->assertSame(77, District::count());
        $this->assertSame(0, District::whereNull('code')->orWhere('code', '')->count());

        // Split districts / legacy-name aliases -- these spot-checks
        // directly exercise the 6 aliases added to DistrictCodeSeeder,
        // since the divisions seeder inserts these legacy spellings rather
        // than the canonical ones DistrictCodeSeeder originally keyed on.
        $this->assertSame('RUKUM_E', District::where('name_en', 'Eastern Rukum')->value('code'));
        $this->assertSame('RUKUM_W', District::where('name_en', 'Western Rukum')->value('code'));
        $this->assertSame('NAWALPARASI_E', District::where('name_en', 'Nawalpur')->value('code'));
        $this->assertSame('NAWALPARASI_W', District::where('name_en', 'Parasi')->value('code'));
        $this->assertSame('DHANUSA', District::where('name_en', 'Dhanusha')->value('code'));
        $this->assertSame('KAVREPALANCHOWK', District::where('name_en', 'Kavrepalanchok')->value('code'));
    }
}
