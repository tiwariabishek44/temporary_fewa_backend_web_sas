<?php

namespace Tests\Feature\I18n;

use App\Livewire\Superadmin\I18n\LanguageRegistry;
use App\Models\Language;
use App\Models\SuperadminUser;
use App\Models\Translation;
use App\Support\Settings\Settings;
use Database\Seeders\LanguageSeeder;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Superadmin language registry management UI (P2).
 *
 * Covers add / activate, the single-default invariant on default-switch, and
 * the config('i18n.max_active_languages') active cap.
 */
class LanguageManagementTest extends TestCase
{
    use RefreshDatabase;
    use RequiresIsolatedI18nDatabase;

    protected function setUp(): void
    {
        $this->guardIsolatedI18nDatabase();
        parent::setUp();

        Language::query()->delete();
        Settings::flushCache();

        $admin = SuperadminUser::create([
            'name' => 'Root', 'email' => 'root@i18n.test', 'password' => bcrypt('secret'), 'is_active' => true,
        ]);
        $this->actingAs($admin, 'superadmin');
    }

    public function test_add_language_creates_inactive_row(): void
    {
        Livewire::test(LanguageRegistry::class)
            ->set('newCode', 'HI')
            ->set('newName', 'Hindi')
            ->set('newNativeName', 'हिन्दी')
            ->call('addLanguage')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('languages', [
            'code' => 'hi', 'name' => 'Hindi', 'is_active' => false, 'is_default' => false,
        ], 'central');
    }

    public function test_add_language_rejects_duplicate_code(): void
    {
        (new LanguageSeeder)->run();

        Livewire::test(LanguageRegistry::class)
            ->set('newCode', 'en')
            ->set('newName', 'English Dup')
            ->set('newNativeName', 'English')
            ->call('addLanguage')
            ->assertHasErrors(['newCode']);
    }

    public function test_toggle_active_activates_a_reserved_slot(): void
    {
        (new LanguageSeeder)->run();
        // ko active by default (3 active), deactivate it so res1 can activate.
        $res1 = Language::query()->where('code', 'res1')->first();

        Livewire::test(LanguageRegistry::class)
            ->call('toggleActive', $res1->id);

        $this->assertTrue(Language::query()->where('code', 'res1')->value('is_active') == true);
    }

    public function test_active_cap_blocks_a_sixth_active_language(): void
    {
        // Seed 5 active languages so the cap (5) is already reached.
        foreach (['en', 'ne', 'ko', 'aa', 'bb'] as $i => $code) {
            Language::create([
                'code' => $code, 'name' => strtoupper($code), 'native_name' => strtoupper($code),
                'is_active' => true, 'is_default' => $code === 'en', 'sort' => $i + 1,
            ]);
        }
        $inactive = Language::create([
            'code' => 'cc', 'name' => 'CC', 'native_name' => 'CC', 'is_active' => false, 'is_default' => false, 'sort' => 6,
        ]);

        $this->assertSame(5, Language::query()->where('is_active', true)->count());

        Livewire::test(LanguageRegistry::class)
            ->call('toggleActive', $inactive->id);

        // Still inactive — the cap blocked activation.
        $this->assertFalse((bool) Language::query()->where('code', 'cc')->value('is_active'));
        $this->assertSame(5, Language::query()->where('is_active', true)->count());
    }

    public function test_set_default_keeps_exactly_one_default(): void
    {
        (new LanguageSeeder)->run();
        $this->assertSame('en', Language::defaultCode());

        $ne = Language::query()->where('code', 'ne')->first();

        Livewire::test(LanguageRegistry::class)
            ->call('setDefault', $ne->id);

        $this->assertSame('ne', Language::defaultCode());
        $this->assertSame(1, Language::query()->where('is_default', true)->count());
    }

    public function test_cannot_make_an_inactive_language_default(): void
    {
        (new LanguageSeeder)->run();
        $res1 = Language::query()->where('code', 'res1')->first(); // inactive

        Livewire::test(LanguageRegistry::class)
            ->call('setDefault', $res1->id);

        // Default unchanged.
        $this->assertSame('en', Language::defaultCode());
    }

    public function test_cannot_deactivate_the_default_language(): void
    {
        (new LanguageSeeder)->run();
        $en = Language::query()->where('code', 'en')->first();

        Livewire::test(LanguageRegistry::class)
            ->call('toggleActive', $en->id);

        $this->assertTrue((bool) Language::query()->where('code', 'en')->value('is_active'));
    }

    public function test_invariants_hold_after_a_toggle_sequence(): void
    {
        // FIX 1: exercise the guarded paths and assert the two invariants that
        // the locked transactions protect — exactly one default, and the default
        // is always active — plus the cap never being exceeded.
        (new LanguageSeeder)->run(); // en(default), ne, ko active; res1/res2 inactive

        $test = Livewire::test(LanguageRegistry::class);
        $ne = Language::query()->where('code', 'ne')->first();
        $ko = Language::query()->where('code', 'ko')->first();
        $en = Language::query()->where('code', 'en')->first();

        // Switch default to ne, then try to deactivate ne (must be blocked), then
        // deactivate ko (allowed), then try to deactivate the new default again.
        $test->call('setDefault', $ne->id)
            ->call('toggleActive', $ne->id)   // blocked: ne is now default
            ->call('toggleActive', $ko->id)   // allowed
            ->call('toggleActive', $en->id);  // allowed: en no longer default

        // Exactly one default, and it is active.
        $default = Language::query()->where('is_default', true)->get();
        $this->assertCount(1, $default);
        $this->assertTrue((bool) $default->first()->is_active);
        $this->assertSame('ne', $default->first()->code);

        // Cap never exceeded.
        $this->assertLessThanOrEqual(
            (int) config('i18n.max_active_languages', 5),
            Language::query()->where('is_active', true)->count(),
        );
    }

    public function test_cannot_change_code_of_default_language(): void
    {
        // FIX 6: renaming the default code would desync app.fallback_locale.
        (new LanguageSeeder)->run();
        $en = Language::query()->where('code', 'en')->first();

        Livewire::test(LanguageRegistry::class)
            ->call('startEdit', $en->id)
            ->set('editCode', 'eng')
            ->set('editName', 'English')
            ->set('editNativeName', 'English')
            ->call('saveEdit')
            ->assertHasErrors(['editCode']);

        $this->assertTrue(Language::query()->where('code', 'en')->exists());
        $this->assertFalse(Language::query()->where('code', 'eng')->exists());
    }

    public function test_cannot_change_code_of_language_with_translations(): void
    {
        // FIX 6: renaming a code that already has stored rows would orphan them.
        (new LanguageSeeder)->run();
        $ne = Language::query()->where('code', 'ne')->first(); // active, not default
        Translation::create([
            'scope' => Translation::SCOPE_MASTER,
            'locale' => 'ne', 'group' => 'common', 'key' => 'save', 'value' => 'सेभ',
        ]);

        Livewire::test(LanguageRegistry::class)
            ->call('startEdit', $ne->id)
            ->set('editCode', 'nep')
            ->set('editName', 'Nepali')
            ->set('editNativeName', 'नेपाली')
            ->call('saveEdit')
            ->assertHasErrors(['editCode']);

        $this->assertTrue(Language::query()->where('code', 'ne')->exists());
        $this->assertFalse(Language::query()->where('code', 'nep')->exists());
    }

    public function test_can_rename_code_of_fresh_language_without_rows(): void
    {
        // FIX 6: name/native and a code change ARE allowed on a fresh, non-default
        // language with no stored translations.
        $zz = Language::create([
            'code' => 'zz', 'name' => 'ZZ', 'native_name' => 'ZZ',
            'is_active' => false, 'is_default' => false, 'sort' => 9,
        ]);

        Livewire::test(LanguageRegistry::class)
            ->call('startEdit', $zz->id)
            ->set('editCode', 'zzz')
            ->set('editName', 'Zzz')
            ->set('editNativeName', 'Zzz')
            ->call('saveEdit')
            ->assertHasNoErrors();

        $this->assertTrue(Language::query()->where('code', 'zzz')->exists());
        $this->assertFalse(Language::query()->where('code', 'zz')->exists());
    }

    public function test_requires_superadmin(): void
    {
        // FIX 5: component mount guards on the superadmin identity.
        auth('superadmin')->logout();

        try {
            Livewire::test(LanguageRegistry::class)->assertForbidden();
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }
}
