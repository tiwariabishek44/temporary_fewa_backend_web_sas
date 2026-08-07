<?php

namespace Tests\Feature\I18n;

use App\Livewire\Superadmin\I18n\MasterTranslations;
use App\Models\Language;
use App\Models\SuperadminUser;
use App\Models\Translation;
use App\Support\I18n\TranslationCatalog;
use App\Support\I18n\TranslationOverlay;
use App\Support\Settings\Settings;
use Database\Seeders\LanguageSeeder;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Superadmin master terminology editor (P2): a saved value persists a
 * master-scope Translation row and, with the dynamic_i18n flag ON, overlays the
 * bundled file value. Also covers the review fixes: superadmin mount guard
 * (FIX 5) and cross-page/cross-group persistence (FIX 2).
 */
class MasterTranslationEditorTest extends TestCase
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

        config(['i18n.enabled' => false]);
        Settings::flushCache();
        TranslationOverlay::flush();

        $admin = SuperadminUser::create([
            'name' => 'Root', 'email' => 'root@i18n.test', 'password' => bcrypt('secret'), 'is_active' => true,
        ]);
        $this->actingAs($admin, 'superadmin');
    }

    private function freshTranslator(): void
    {
        $this->app->forgetInstance('translator');
    }

    /** Row index of $key within $group for the active locales (en, ne, ko). */
    private function keyIndex(string $group, string $key): int
    {
        $keys = TranslationCatalog::keysFor($group, ['en', 'ne', 'ko']);
        $i = array_search($key, $keys, true);
        $this->assertNotFalse($i, "Key '{$key}' not found in group '{$group}'.");

        return (int) $i;
    }

    public function test_requires_superadmin(): void
    {
        auth('superadmin')->logout();

        try {
            Livewire::test(MasterTranslations::class)->assertForbidden();
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_saving_a_master_value_persists_a_master_row(): void
    {
        $i = $this->keyIndex('common', 'save');

        Livewire::test(MasterTranslations::class)
            ->call('switchGroup', 'common')
            ->set("values.{$i}.en", 'Master Save')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('translations', [
            'scope' => Translation::SCOPE_MASTER,
            'locale' => 'en',
            'group' => 'common',
            'key' => 'save',
            'value' => 'Master Save',
        ], 'central');
    }

    public function test_saved_master_value_overlays_file_when_flag_on(): void
    {
        $this->freshTranslator();
        $this->assertSame('Save', __('common.save'));

        $i = $this->keyIndex('common', 'save');

        Livewire::test(MasterTranslations::class)
            ->call('switchGroup', 'common')
            ->set("values.{$i}.en", 'Master Save')
            ->call('save');

        config(['i18n.enabled' => true]);
        Settings::flushCache();
        TranslationOverlay::flush();

        $this->freshTranslator();
        $this->assertSame('Master Save', __('common.save'));
    }

    public function test_clearing_a_value_deletes_the_master_row(): void
    {
        Translation::create([
            'scope' => Translation::SCOPE_MASTER,
            'locale' => 'en', 'group' => 'common', 'key' => 'save', 'value' => 'Master Save',
        ]);

        $i = $this->keyIndex('common', 'save');

        Livewire::test(MasterTranslations::class)
            ->call('switchGroup', 'common')
            ->set("values.{$i}.en", '')
            ->call('save');

        $this->assertDatabaseMissing('translations', [
            'scope' => Translation::SCOPE_MASTER, 'locale' => 'en', 'group' => 'common', 'key' => 'save',
        ], 'central');
    }

    public function test_edits_persist_across_pagination(): void
    {
        // FIX 2: nav has >50 keys (2 pages). A page-1 edit must survive paginating.
        $i = $this->keyIndex('nav', 'admin.dashboard'); // first key → page 1

        Livewire::test(MasterTranslations::class)
            ->call('switchGroup', 'nav')
            ->set("values.{$i}.en", 'Control Panel')
            ->call('nextPage');

        $this->assertDatabaseHas('translations', [
            'scope' => Translation::SCOPE_MASTER, 'locale' => 'en', 'group' => 'nav',
            'key' => 'admin.dashboard', 'value' => 'Control Panel',
        ], 'central');
    }

    public function test_edits_persist_when_switching_group(): void
    {
        // FIX 2: leaving a group auto-saves its edits (dotted keys handled too).
        $i = $this->keyIndex('common', 'save');

        Livewire::test(MasterTranslations::class)
            ->call('switchGroup', 'common')
            ->set("values.{$i}.en", 'Master Save')
            ->call('switchGroup', 'nav');

        $this->assertDatabaseHas('translations', [
            'scope' => Translation::SCOPE_MASTER, 'locale' => 'en', 'group' => 'common',
            'key' => 'save', 'value' => 'Master Save',
        ], 'central');
    }

    public function test_dotted_key_binding_persists_correctly(): void
    {
        // Regression: a key containing dots (nav.admin.dashboard) must persist to
        // the exact dotted key, not a nested array path.
        $i = $this->keyIndex('nav', 'admin.dashboard');

        Livewire::test(MasterTranslations::class)
            ->call('switchGroup', 'nav')
            ->set("values.{$i}.en", 'Dashboard X')
            ->call('save');

        $this->assertDatabaseHas('translations', [
            'scope' => Translation::SCOPE_MASTER, 'locale' => 'en', 'group' => 'nav',
            'key' => 'admin.dashboard', 'value' => 'Dashboard X',
        ], 'central');
    }
}
