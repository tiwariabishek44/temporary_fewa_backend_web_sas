<?php

namespace Tests\Feature\I18n;

use App\Models\Language;
use App\Models\Translation;
use App\Support\Settings\Settings;
use Database\Seeders\LanguageSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * i18n:import-master (P2): seeds master Translation rows from the bundled lang
 * files, idempotently.
 */
class ImportMasterCommandTest extends TestCase
{
    use RefreshDatabase;
    use RequiresIsolatedI18nDatabase;

    protected function setUp(): void
    {
        $this->guardIsolatedI18nDatabase();
        parent::setUp();

        Language::query()->delete();
        Translation::query()->delete();
        (new LanguageSeeder)->run();
        Settings::flushCache();
    }

    public function test_default_skips_values_identical_to_file(): void
    {
        // FIX 4: a pure file import must NOT pin identical rows (they'd shadow a
        // later lang/* edit when the flag is ON). Default run writes nothing.
        $this->artisan('i18n:import-master', ['--locale' => 'en', '--group' => 'common'])
            ->assertExitCode(0);

        $this->assertSame(0, Translation::query()->where('group', 'common')->count());
    }

    public function test_include_identical_materializes_master_rows(): void
    {
        $this->artisan('i18n:import-master', ['--locale' => 'en', '--group' => 'common', '--include-identical' => true])
            ->assertExitCode(0);

        // common.save exists in lang/en/common.php → a master row must be created.
        $this->assertDatabaseHas('translations', [
            'scope' => Translation::SCOPE_MASTER,
            'locale' => 'en',
            'group' => 'common',
            'key' => 'save',
            'value' => 'Save',
        ], 'central');

        $this->assertGreaterThan(0, Translation::query()->where('group', 'common')->count());
    }

    public function test_import_is_idempotent(): void
    {
        $args = ['--locale' => 'en', '--group' => 'common', '--include-identical' => true];

        $this->artisan('i18n:import-master', $args)->assertExitCode(0);
        $firstCount = Translation::query()->where('group', 'common')->count();

        // Re-run: updateOrCreate must not duplicate rows.
        $this->artisan('i18n:import-master', $args)->assertExitCode(0);
        $secondCount = Translation::query()->where('group', 'common')->count();

        $this->assertSame($firstCount, $secondCount);
    }

    public function test_import_all_active_locales_and_groups(): void
    {
        $this->artisan('i18n:import-master', ['--include-identical' => true])->assertExitCode(0);

        // Active registry locales are en, ne, ko — en and ne have files.
        $this->assertGreaterThan(0, Translation::query()->where('locale', 'en')->count());
        $this->assertGreaterThan(0, Translation::query()->where('locale', 'ne')->count());

        // The JSON bag ('*') is imported too (lang/ne.json).
        $this->assertDatabaseHas('translations', [
            'scope' => Translation::SCOPE_MASTER,
            'locale' => 'ne',
            'group' => '*',
            'key' => 'Vision',
            'value' => 'दृष्टिकोण',
        ], 'central');
    }
}
