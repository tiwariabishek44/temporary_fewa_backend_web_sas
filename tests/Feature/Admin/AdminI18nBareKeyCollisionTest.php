<?php

namespace Tests\Feature\Admin;

use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Role;
use App\Support\Navigation\AdminNavBuilder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Web\PublicI18nBareKeyCollisionTest;
use Tests\TestCase;

/**
 * Admin-side regression guard for the systemic "bare capitalized translation
 * key" bug (sibling of PublicI18nBareKeyCollisionTest for the public surface).
 *
 * A bare key such as __('News') / __('Payments') / __('CMS') has no dot, so
 * Laravel treats the whole string as a translation GROUP and, on a
 * case-insensitive filesystem (macOS/Windows), loads lang/<locale>/<word>.php
 * and returns the ENTIRE array. Echoing that array in Blade then throws
 * "htmlspecialchars(): Argument #1 ($string) must be of type string, array
 * given" -> HTTP 500. On Linux prod the same call silently returns the whole
 * group array (no 500, but wrong output).
 *
 * The fix is proper dotted keys. This test asserts (a) every key that replaced
 * a colliding admin bare key resolves to a NON-EMPTY STRING (never an array) in
 * both locales, and (b) the whole AdminNavBuilder tree — every module branch
 * force-enabled — yields string labels/titles for every node.
 *
 * @see PublicI18nBareKeyCollisionTest
 */
class AdminI18nBareKeyCollisionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    /**
     * The exact dotted keys that replaced colliding bare keys across the fixed
     * admin nav builder, admin Livewire page-title methods, admin Blade views
     * and ChatPushNotifier. If any of these ever resolves to an array again the
     * source view/component will 500 on a case-insensitive filesystem.
     */
    public static function fixedKeys(): array
    {
        return array_map(fn ($k) => [$k], [
            // AdminNavBuilder labels/titles (nav.admin.* / nav.sections.*)
            'nav.admin.news',
            'nav.admin.notices',
            'nav.admin.press_releases',
            'nav.admin.ad_banners',
            'nav.admin.cms',
            'nav.admin.menu_builder',
            'nav.admin.associates',
            'nav.admin.payments',
            'nav.admin.business_directory',
            'nav.admin.business_listings',
            'nav.admin.adr_reporting',
            'nav.admin.adr_reports',
            'nav.admin.recall_reporting',
            'nav.admin.recalls',
            'nav.admin.forms',
            'nav.admin.certificates',
            'nav.admin.training',
            'nav.admin.id_card_management',
            'nav.admin.id_cards',
            'nav.admin.services',
            'nav.admin.product_listings',
            'nav.admin.products',
            'nav.admin.categories',
            'nav.admin.location_analytics',
            'nav.admin.app_store',
            'nav.admin.billing',
            'nav.admin.members',
            'nav.admin.settings',
            'nav.admin.fundraiser',
            'nav.admin.fundraiser_reports',
            'nav.sections.fundraising',
            'nav.sections.reports',
            // Reused feature-group keys the fixes point at
            'medicines.title',
            'documents.title',
            'mailbox.page_title',
            'professionals.professionals',
            'activities.activities',
            // New scalar keys split out of colliding group files
            'cms.tab_contact',
            'cms.menu_placement_footer',
            'cms.menu_placement_nav',
            'location.heading',
            'common.notes',
            'membership.mode_registration',
            'reports.tab_membership',
            'support.title',
            'chat.notification_title',
        ]);
    }

    /**
     * @dataProvider fixedKeys
     */
    public function test_fixed_key_resolves_to_string_not_group_array(string $key): void
    {
        foreach (['en', 'ne'] as $locale) {
            app()->setLocale($locale);
            $value = __($key);

            $this->assertIsString(
                $value,
                "[$locale] __('$key') resolved to a ".gettype($value)
                    .' instead of a string — this is the bare-key/group collision that 500s in Blade.'
            );
            $this->assertNotSame('', $value, "[$locale] __('$key') resolved to an empty string.");
            $this->assertNotSame($key, $value, "[$locale] __('$key') is missing a translation (returned the key).");
        }
    }

    /**
     * Boot the entire AdminNavBuilder tree with every module force-enabled and
     * a super-admin, and assert every node's title/label/collapsible-label is a
     * string. A single array-valued label here would 500 the admin shell.
     */
    public function test_admin_nav_builder_tree_labels_are_all_strings(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        // Force-enable every module so every gated nav branch is built.
        foreach (array_keys(config('modules', [])) as $moduleKey) {
            AppSetting::updateValue("modules.{$moduleKey}", ['value_bool' => true]);
        }
        Cache::flush();

        $admin = AdminUser::factory()->create(['is_active' => true]);
        $admin->roles()->attach(Role::query()->where('name', 'superadmin')->firstOrFail());
        $this->actingAs($admin, 'admin');

        // AdminNavBuilder::build() gates on request()->routeIs('admin.*'); bind a
        // fake admin route so the admin branch (not the member branch) is built.
        $adminRoute = (new RoutingRoute(['GET'], 'admin/dashboard', []))->name('admin.dashboard');
        request()->setRouteResolver(fn () => $adminRoute);

        foreach (['en', 'ne'] as $locale) {
            app()->setLocale($locale);
            $data = AdminNavBuilder::build();

            $this->assertTrue($data['isAdmin'], "[$locale] expected an authenticated admin context");

            foreach ($data['adminNavStandalone'] as $item) {
                $this->assertIsString($item['label'], "[$locale] standalone nav label is not a string");
            }

            foreach ($data['adminNavGroups'] as $group) {
                $this->assertIsString($group['title'], "[$locale] nav group title is not a string");
                if (array_key_exists('label', $group)) {
                    $this->assertIsString($group['label'], "[$locale] collapsible group label is not a string");
                }
                foreach ($group['items'] as $item) {
                    $this->assertIsString(
                        $item['label'],
                        "[$locale] nav item label for route '".($item['route'] ?? '?')."' is not a string"
                    );
                }
            }
        }
    }
}
