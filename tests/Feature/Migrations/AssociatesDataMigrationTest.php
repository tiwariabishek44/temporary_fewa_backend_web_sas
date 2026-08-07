<?php

namespace Tests\Feature\Migrations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Verifies the associates data migration: existing home_page_associates rows
 * are copied into `associates` under a default "Partners" type, and the legacy
 * table is dropped. RefreshTwoDatabases has already migrated everything (so the
 * new tables exist and the legacy table is gone); we recreate the legacy table,
 * seed it, clear the new tables, then re-run the migration's up().
 */
class AssociatesDataMigrationTest extends TestCase
{
    use RefreshDatabase;

    private string $migrationPath = 'database/migrations/tenant/2026_06_15_120000_create_associates_module_tables.php';

    public function test_existing_home_page_associates_land_under_default_partners_type(): void
    {
        // Start from a clean associates module state.
        Schema::dropIfExists('associates');
        Schema::dropIfExists('associate_types');

        // Recreate the legacy table in its original shape and seed it.
        // Layer B (dynamic i18n): the `{base}_en/_ne` columns on home_pages are now
        // read-only STORED generated columns — a raw DB::table insert must target
        // the canonical JSON base column (`who_title` etc.), never the suffixes.
        $homePageId = DB::table('home_pages')->insertGetId([
            'who_title' => json_encode(['en' => 'Home']),
            'president_body' => json_encode(['en' => 'x']),
            'president_name' => json_encode(['en' => 'x']),
            'latest_news_title' => json_encode(['en' => 'News']),
            'latest_news_cta' => json_encode(['en' => 'More']),
            'latest_news_limit' => 3,
            'is_published' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('home_page_associates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('home_page_id')->constrained('home_pages')->cascadeOnDelete();
            $table->string('name_en');
            $table->string('name_ne')->nullable();
            $table->string('logo_path');
            $table->string('logo_alt_en')->nullable();
            $table->string('logo_alt_ne')->nullable();
            $table->string('link_url')->nullable();
            $table->unsignedInteger('order_index')->default(100)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('home_page_associates')->insert([
            [
                'home_page_id' => $homePageId,
                'name_en' => 'Alpha Partner',
                'name_ne' => 'अल्फा',
                'logo_path' => 'logos/alpha.png',
                'logo_alt_en' => 'Alpha logo',
                'link_url' => 'https://alpha.example',
                'order_index' => 10,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'home_page_id' => $homePageId,
                'name_en' => 'Beta Partner',
                'name_ne' => null,
                'logo_path' => 'logos/beta.png',
                'logo_alt_en' => null,
                'link_url' => null,
                'order_index' => 20,
                'is_active' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // Run the migration up().
        $migration = require base_path($this->migrationPath);
        $migration->up();

        // Legacy table is gone, new tables exist.
        $this->assertFalse(Schema::hasTable('home_page_associates'));
        $this->assertTrue(Schema::hasTable('associate_types'));
        $this->assertTrue(Schema::hasTable('associates'));

        // Default "Partners" type created, placed on the home section.
        $type = DB::table('associate_types')->where('name_en', 'Partners')->first();
        $this->assertNotNull($type);
        $this->assertSame('home_section', $type->placement);
        $this->assertSame(1, (int) $type->is_active);

        // Both rows copied under it, preserving fields incl. inactive state.
        $this->assertSame(2, DB::table('associates')->where('associate_type_id', $type->id)->count());

        $alpha = DB::table('associates')->where('name_en', 'Alpha Partner')->first();
        $this->assertNotNull($alpha);
        $this->assertSame($type->id, $alpha->associate_type_id);
        $this->assertSame('logos/alpha.png', $alpha->logo_path);
        $this->assertSame('अल्फा', $alpha->name_ne);
        $this->assertSame('https://alpha.example', $alpha->link_url);
        $this->assertSame(10, (int) $alpha->order_index);
        $this->assertSame(1, (int) $alpha->is_active);

        $beta = DB::table('associates')->where('name_en', 'Beta Partner')->first();
        $this->assertNotNull($beta);
        $this->assertSame(0, (int) $beta->is_active);
    }
}
