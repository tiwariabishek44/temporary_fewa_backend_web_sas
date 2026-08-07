<?php

namespace Tests\Feature\I18n;

use App\Livewire\Admin\I18n\TerminologyManager;
use App\Models\AdminUser;
use App\Models\Language;
use App\Models\Permission;
use App\Models\Tenant;
use App\Models\TenantTranslation;
use App\Models\Translation;
use App\Support\I18n\TranslationCatalog;
use App\Support\I18n\TranslationOverlay;
use App\Support\Settings\Settings;
use Database\Seeders\LanguageSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Tenant terminology override editor (P2): writes tenant-scope overrides into
 * the tenant DB, they win over master/file when the flag is ON, and the page is
 * gated behind settings.terminology.manage.
 */
class TenantOverrideEditorTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;
    use RequiresIsolatedI18nDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        $this->guardIsolatedI18nDatabase();
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Cache::flush();

        Language::query()->delete();
        (new LanguageSeeder)->run();

        $this->tenant = $this->createTestTenant('i18n');
        tenancy()->initialize($this->tenant);

        TenantTranslation::query()->delete();
        Translation::query()->delete();

        config(['i18n.enabled' => false]);
        Settings::flushCache();
        TranslationOverlay::flush();
    }

    protected function tearDown(): void
    {
        TenantTranslation::query()->delete();

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        parent::tearDown();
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

    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $name],
                ['display_name' => ucfirst(str_replace(['.', '_'], ' ', $name)), 'group' => 'settings'],
            );
            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    public function test_permitted_admin_can_open_the_editor(): void
    {
        $this->actingAsAdminWithPermissions(['settings.terminology.manage']);

        Livewire::test(TerminologyManager::class)
            ->assertOk()
            ->assertSet('group', 'access'); // first PHP group alphabetically
    }

    public function test_admin_without_permission_is_blocked(): void
    {
        $this->actingAsAdminWithPermissions(['admin.dashboard.view']); // wrong perm

        try {
            Livewire::test(TerminologyManager::class)->assertForbidden();
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_saving_a_tenant_override_persists_to_tenant_db(): void
    {
        $this->actingAsAdminWithPermissions(['settings.terminology.manage']);
        $i = $this->keyIndex('common', 'save');

        Livewire::test(TerminologyManager::class)
            ->call('switchGroup', 'common')
            ->set("values.{$i}.en", 'Tenant Save')
            ->call('save')
            ->assertHasNoErrors();

        // Row lives in the tenant DB on the default connection (no scope filter).
        $this->assertSame(
            'Tenant Save',
            TenantTranslation::query()
                ->where('locale', 'en')->where('group', 'common')->where('key', 'save')
                ->value('value'),
        );
    }

    public function test_tenant_override_wins_over_master_when_flag_on(): void
    {
        // Master row (central) that would apply platform-wide.
        Translation::create([
            'scope' => Translation::SCOPE_MASTER,
            'locale' => 'en', 'group' => 'common', 'key' => 'save', 'value' => 'Master Save',
        ]);

        $this->actingAsAdminWithPermissions(['settings.terminology.manage']);
        $i = $this->keyIndex('common', 'save');

        Livewire::test(TerminologyManager::class)
            ->call('switchGroup', 'common')
            ->set("values.{$i}.en", 'Tenant Save')
            ->call('save');

        config(['i18n.enabled' => true]);
        Settings::flushCache();
        TranslationOverlay::flush();

        $this->freshTranslator();
        $this->assertSame('Tenant Save', __('common.save'));
    }

    public function test_clearing_a_tenant_override_reverts_to_master(): void
    {
        Translation::create([
            'scope' => Translation::SCOPE_MASTER,
            'locale' => 'en', 'group' => 'common', 'key' => 'save', 'value' => 'Master Save',
        ]);
        TenantTranslation::create([
            'scope' => Translation::SCOPE_TENANT,
            'locale' => 'en', 'group' => 'common', 'key' => 'save', 'value' => 'Tenant Save',
        ]);

        $this->actingAsAdminWithPermissions(['settings.terminology.manage']);
        $i = $this->keyIndex('common', 'save');

        Livewire::test(TerminologyManager::class)
            ->call('switchGroup', 'common')
            ->set("values.{$i}.en", '')
            ->call('save');

        $this->assertDatabaseMissing('translations', [
            'locale' => 'en', 'group' => 'common', 'key' => 'save', 'scope' => Translation::SCOPE_TENANT,
        ]);

        config(['i18n.enabled' => true]);
        Settings::flushCache();
        TranslationOverlay::flush();

        $this->freshTranslator();
        $this->assertSame('Master Save', __('common.save'));
    }

    public function test_edits_persist_across_pagination(): void
    {
        // FIX 2: a page-1 override survives paginating to page 2 (nav has >50 keys).
        $this->actingAsAdminWithPermissions(['settings.terminology.manage']);
        $i = $this->keyIndex('nav', 'admin.dashboard');

        Livewire::test(TerminologyManager::class)
            ->call('switchGroup', 'nav')
            ->set("values.{$i}.en", 'Control Panel')
            ->call('nextPage');

        $this->assertSame(
            'Control Panel',
            TenantTranslation::query()
                ->where('locale', 'en')->where('group', 'nav')->where('key', 'admin.dashboard')
                ->value('value'),
        );
    }
}
