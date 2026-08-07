<?php

namespace Tests\Feature\Api\V1\Site;

use App\Models\Associate;
use App\Models\AssociateType;
use App\Models\HomePage;
use App\Models\HomePageBanner;
use App\Models\HomePageStat;
use App\Models\News;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureHomePageTables();
    }

    protected function ensureHomePageTables(): void
    {
        static $migrated = false;

        if ($migrated) {
            return;
        }

        if (! Schema::hasTable('files')) {
            Artisan::call('migrate', [
                '--path' => 'database/migrations/2025_10_12_180700_create_files_table.php',
                '--force' => true,
            ]);
        }

        if (! Schema::hasTable('news')) {
            Artisan::call('migrate', [
                '--path' => 'database/migrations/2025_10_12_140838_create_news_table.php',
                '--force' => true,
            ]);
        }

        $homeMigrations = [
            'home_pages' => '2025_10_12_170056_create_home_pages_table.php',
            'home_page_banners' => '2025_10_12_170101_create_home_page_banners_table.php',
            'home_page_stats' => '2025_10_12_170104_create_home_page_stats_table.php',
        ];

        foreach ($homeMigrations as $table => $file) {
            if (! Schema::hasTable($table)) {
                Artisan::call('migrate', [
                    '--path' => "database/migrations/{$file}",
                    '--force' => true,
                ]);
            }
        }

        // Associates moved out of home_pages into their own module tables. The
        // tenant migration creates associate_types + associates (and would drop
        // the legacy home_page_associates table, which we never create here).
        if (! Schema::hasTable('associate_types')) {
            Artisan::call('migrate', [
                '--path' => 'database/migrations/tenant/2026_06_15_120000_create_associates_module_tables.php',
                '--force' => true,
            ]);
        }

        $migrated = true;
    }

    public function test_home_page_api_returns_published_payload(): void
    {
        $page = HomePage::factory()->create();
        $banner = HomePageBanner::factory()->for($page, 'homePage')->create();
        $stat = HomePageStat::factory()->for($page, 'homePage')->create();
        $associateType = AssociateType::factory()->create(['placement' => 'home_section', 'is_active' => true]);
        Associate::factory()->for($associateType, 'associateType')->create();
        $news = News::factory()->published()->create();

        $this->getJson('/api/v1/site/home')
            ->assertOk()
            ->assertJsonPath('data.banners.0.title', $banner->title_en)
            ->assertJsonPath('data.who_we_are.stats.0.value', $stat->stat_value)
            ->assertJsonPath('data.latest_news.items.0.title', $news->title_en)
            ->assertJsonPath('error', null);
    }

    public function test_home_page_api_returns_404_when_unpublished(): void
    {
        HomePage::factory()->unpublished()->create();

        $this->getJson('/api/v1/site/home')->assertStatus(404);
    }
}
