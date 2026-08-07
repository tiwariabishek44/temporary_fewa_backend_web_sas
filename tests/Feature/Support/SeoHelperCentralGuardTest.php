<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Support\Seo\SeoHelper;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Regression guard for the prod 500:
 *   Illuminate\Database\QueryException: Base table or view not found: 1146
 *   Table 'fewaoms_central.seo_meta' doesn't exist
 *
 * When a domain does NOT resolve to an active tenant (e.g. a deleted tenant's
 * stale domain), public pages render in central context. seo_meta is a TENANT
 * table — it does not exist in fewaoms_central — so the unguarded query in
 * SeoHelper::forRoute() / forModel() crashed with a 500.
 *
 * The fix mirrors Theme::all(): catch QueryException and return defaults().
 */
class SeoHelperCentralGuardTest extends TestCase
{
    use DatabaseTransactions;

    private bool $tableDropped = false;

    protected function tearDown(): void
    {
        // Recreate seo_meta so subsequent tests in this process don't break.
        if ($this->tableDropped && ! Schema::hasTable('seo_meta')) {
            Artisan::call('migrate', [
                '--path' => 'database/migrations/tenant/2025_10_14_184752_create_seo_meta_table.php',
                '--force' => true,
            ]);
        }

        parent::tearDown();
    }

    public function test_for_route_returns_defaults_when_seo_meta_table_is_missing(): void
    {
        // Simulate the central-context scenario: seo_meta does not exist.
        Schema::dropIfExists('seo_meta');
        $this->tableDropped = true;

        // Must NOT throw; must return the defaults array.
        $seo = SeoHelper::forRoute('public.home', 'en');

        $this->assertIsArray($seo);
        $this->assertArrayHasKey('meta_title', $seo);
        $this->assertArrayHasKey('og_title', $seo);
        $this->assertArrayHasKey('twitter_card', $seo);
        $this->assertArrayHasKey('no_index', $seo);
        $this->assertFalse($seo['no_index']);
    }

    public function test_for_route_nepali_locale_returns_defaults_when_table_missing(): void
    {
        Schema::dropIfExists('seo_meta');
        $this->tableDropped = true;

        $seo = SeoHelper::forRoute('public.about', 'ne');

        $this->assertIsArray($seo);
        $this->assertArrayHasKey('meta_title', $seo);
        $this->assertArrayHasKey('og_locale', $seo);
        $this->assertSame('ne_NP', $seo['og_locale']);
    }

    public function test_for_model_returns_defaults_when_seo_meta_table_is_missing(): void
    {
        Schema::dropIfExists('seo_meta');
        $this->tableDropped = true;

        // A stub model that has a seoMeta relation (so the code reaches the DB call).
        $model = new class {
            public function seoMeta(): never
            {
                // Accessing the relation property triggers the DB query.
                // This magic getter simulates the Eloquent relation access.
                throw new \Illuminate\Database\QueryException(
                    'mysql',
                    "select * from `seo_meta`",
                    [],
                    new \Exception("Base table or view not found: 1146 Table 'fewaoms_central.seo_meta' doesn't exist")
                );
            }

            public function __get(string $name): mixed
            {
                if ($name === 'seoMeta') {
                    $this->seoMeta();
                }
                return null;
            }
        };

        $seo = SeoHelper::forModel($model, 'en');

        $this->assertIsArray($seo);
        $this->assertArrayHasKey('meta_title', $seo);
        $this->assertArrayHasKey('og_title', $seo);
        $this->assertArrayHasKey('twitter_card', $seo);
    }
}
