<?php

namespace Tests\Feature\Api\V1\Site;

use App\Models\HomePage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PresidentVoiceTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureHomePageTables();
    }

    public function test_president_voice_endpoint_returns_published_payload(): void
    {
        $page = HomePage::factory()->create([
            'president_title_en' => 'President Message',
            'president_name_en' => 'Example President',
        ]);

        $this->getJson('/api/v1/site/president-message')
            ->assertOk()
            ->assertJsonPath('data.title', $page->president_title_en)
            ->assertJsonPath('data.name', $page->president_name_en)
            ->assertJsonPath('meta.section', 'president')
            ->assertJsonPath('error', null);
    }

    public function test_president_voice_endpoint_returns_404_when_unpublished(): void
    {
        HomePage::factory()->unpublished()->create();

        $this->getJson('/api/v1/site/president-message')->assertStatus(404);
    }

    public function test_president_voice_endpoint_honors_locale_switching(): void
    {
        HomePage::factory()->create([
            'president_title_en' => 'President Message',
            'president_title_ne' => 'अध्यक्षको सन्देश',
        ]);

        $this->getJson('/api/v1/site/president-message?lang=ne')
            ->assertOk()
            ->assertJsonPath('data.title', 'अध्यक्षको सन्देश');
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

        $migrated = true;
    }
}
