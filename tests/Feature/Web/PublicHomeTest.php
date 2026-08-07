<?php

namespace Tests\Feature\Web;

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

class PublicHomeTest extends TestCase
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

        // Associates module tables (associate_types + associates) replace the
        // legacy home_page_associates table.
        if (! Schema::hasTable('associate_types')) {
            Artisan::call('migrate', [
                '--path' => 'database/migrations/tenant/2026_06_15_120000_create_associates_module_tables.php',
                '--force' => true,
            ]);
        }

        $migrated = true;
    }

    public function test_public_home_renders_published_sections(): void
    {
        $page = HomePage::factory()->create();

        HomePageBanner::factory()->for($page, 'homePage')->create([
            'title_en' => 'Compliance Progress',
            'image_path' => 'media/banner-1.jpg',
        ]);

        HomePageStat::factory()->for($page, 'homePage')->create([
            'stat_value' => '245+',
            'description_en' => 'Active retailers',
        ]);

        $associateType = AssociateType::factory()->create([
            'placement' => 'home_section',
            'is_active' => true,
        ]);

        Associate::factory()->for($associateType, 'associateType')->create([
            'name_en' => 'Valley Spirits',
            'logo_path' => 'logos/valley.png',
        ]);

        News::factory()->published()->create([
            'title_en' => 'License renewal updates',
            'summary_en' => 'Renewal window and automation details.',
        ]);

        $this->get('/')
            ->assertOk()
            ->assertSee('data-banner-track', false)
            ->assertSee('Who We Are', false)
            ->assertSee('245+', false)
            ->assertSee('Valley Spirits', false)
            ->assertSee('Download our mobile app', false)
            ->assertSee(__('home.sections.associates'), false)
            ->assertSee('License renewal updates', false)
            ->assertSee(__('home.actions.view_all_news'), false);
    }

    public function test_public_home_respects_locale_preference(): void
    {
        $page = HomePage::factory()->create([
            'who_title_ne' => 'हाम्रो बारे',
            'president_body_ne' => 'नेपाली सन्देश',
            'latest_news_cta_ne' => 'सबै समाचार हेर्नुहोस्',
            'mobile_app_title_ne' => 'मोबाइल एप डाउनलोड गर्नुहोस्',
            'mobile_app_cta_label_ne' => 'डाउनलोड गर्नुहोस्',
        ]);

        HomePageStat::factory()->for($page, 'homePage')->create([
            'stat_value' => '१००+',
            'description_ne' => 'नेपाली विवरण',
        ]);

        $this->withCookie('fewaoms_locale', 'ne')
            ->get('/')
            ->assertOk()
            ->assertSee('हाम्रो बारे', false)
            ->assertSee('नेपाली सन्देश', false)
            ->assertSee('सबै समाचार हेर्नुहोस्', false)
            ->assertSee('मोबाइल एप डाउनलोड गर्नुहोस्', false);
    }
}
