<?php

namespace Tests\Feature\Modules\Professionals;

use App\Models\AppSetting;
use App\Models\District;
use App\Models\File;
use App\Models\LocalLevel;
use App\Models\Professional;
use App\Models\ProfessionalCategory;
use App\Models\Province;
use Illuminate\Support\Facades\DB;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ApiPublicListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([PreventAccessFromCentralDomains::class, InitializeTenancyByDomainOrSubdomain::class]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.professionals'],
            ['value_bool' => true]
        );
    }

    public function test_only_approved_appear(): void
    {
        $cat = ProfessionalCategory::factory()->create();
        Professional::factory()->approved()->create(['professional_category_id' => $cat->id, 'full_name' => 'Approved A']);
        Professional::factory()->create(['professional_category_id' => $cat->id, 'full_name' => 'Pending B']);

        $this->getJson('/api/v1/professionals')
            ->assertOk()
            ->assertJsonPath('data.items.0.full_name', 'Approved A')
            ->assertJsonCount(1, 'data.items');
    }

    public function test_list_eager_loads_location_without_n_plus_one(): void
    {
        $cat = ProfessionalCategory::factory()->create();

        // Each professional gets its OWN province → district → local-level tree
        // AND its own distinct public photo + cover File, so a per-row lazy-load
        // would scale the query count with the row count. With eager-loading the
        // relations are batched into a fixed number of queries regardless of rows.
        for ($i = 0; $i < 6; $i++) {
            $province = Province::create(['name_en' => "Province {$i}", 'name_ne' => "प्रदेश {$i}", 'is_active' => true]);
            $district = District::create(['province_id' => $province->id, 'name_en' => "District {$i}", 'name_ne' => "जिल्ला {$i}", 'code' => "D{$i}", 'is_active' => true]);
            $localLevel = LocalLevel::create(['district_id' => $district->id, 'name_en' => "Palika {$i}", 'name_ne' => "पालिका {$i}", 'type' => 'municipality', 'is_active' => true]);

            // Distinct photo + cover Files per row — mirrors apply() auto-fill,
            // which gives nearly every applicant images. photoUrl()/coverUrl()
            // lazy-load these when the FK is set, so they must be eager-loaded too.
            $photo = File::factory()->create(['scope' => 'public', 'collection' => 'professional_photo', 'path' => "uploads/professional_photo/p{$i}.jpg"]);
            $cover = File::factory()->create(['scope' => 'public', 'collection' => 'professional_cover', 'path' => "uploads/professional_cover/c{$i}.jpg"]);

            Professional::factory()->approved()->create([
                'professional_category_id' => $cat->id,
                'province_id' => $province->id,
                'district_id' => $district->id,
                'local_level_id' => $localLevel->id,
                'photo_file_id' => $photo->id,
                'cover_file_id' => $cover->id,
            ]);
        }

        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });

        $this->getJson('/api/v1/professionals?limit=50')
            ->assertOk()
            ->assertJsonCount(6, 'data.items')
            // Every row's location object is fully resolved despite distinct trees.
            ->assertJsonPath('data.items.0.location.province.name_en', 'Province 5')
            ->assertJsonPath('data.items.0.location.local_level.name_en', 'Palika 5')
            // ...and every row's photo/cover URL resolves from the eager-loaded
            // File relations (proves they don't trigger per-row lazy loads).
            ->assertJsonPath('data.items.0.photo_url', fn ($url) => is_string($url) && str_contains($url, 'p5.jpg'))
            ->assertJsonPath('data.items.0.cover_url', fn ($url) => is_string($url) && str_contains($url, 'c5.jpg'));

        // Bounded: base list query + 6 eager-load batches (category, province,
        // district, local_level, photo_file, cover_file) + a little headroom for
        // cursor/tenant plumbing. A per-row N+1 over 6 rows (3 location + 2 image
        // = 5 each) would be ~30+ extra queries; this stays flat regardless.
        $this->assertLessThanOrEqual(12, $queries, "Expected a bounded query count, got {$queries} (possible N+1).");
    }
}
