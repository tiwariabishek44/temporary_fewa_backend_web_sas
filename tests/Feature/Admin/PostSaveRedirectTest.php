<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Access\RoleCreate;
use App\Livewire\Admin\Access\UserCreate;
use App\Livewire\Admin\MembershipTypes\TypeForm;
use App\Livewire\Admin\Payments\PaymentMethodForm;
use App\Models\AdminUser;
use App\Models\MembershipType;
use App\Models\PaymentMethod;
use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Post-save redirects across the tenant admin panel.
 *
 * Owner-reported bug: saving a membership type left the admin sitting on the
 * form instead of returning to the list. An 84-route audit found four
 * components still on the legacy `return redirect()->route(...)` idiom, all
 * four pointing back at an EDIT page rather than the list they came from.
 *
 * Two layers are asserted deliberately:
 *
 *  1. Livewire — `assertRedirect()` pins the exact destination URL.
 *  2. HTTP     — `Livewire::test()` renders only the component fragment and
 *     never runs route middleware (see CLAUDE.md § "Livewire & layouts" #11),
 *     so it cannot prove the destination is reachable. The HTTP leg GETs each
 *     destination through the real permission/module stack and asserts a marker
 *     that ONLY the intended list/tab renders — not merely that some HTML came
 *     back (CLAUDE.md #12).
 *
 * Three of the four also had to move `session()->flash('status', ...)` to
 * `toastSuccess()`: none of the destination list views render a flash, so the
 * success message would have silently vanished once the redirect changed.
 * `assertDispatched('notify')` locks that half in — a revert to `flash()`
 * fails here rather than shipping a redirect with no feedback.
 */
class PostSaveRedirectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Tenant routes 404 without tenant context. Drop ONLY the two tenancy
        // *identification* middlewares (the house pattern — see
        // AdminCreateRoutesTest / MedicinesPageAccessTest); `admin.permission:*`
        // and `module:*` stay live, which is the entire point of the HTTP leg.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        $this->seed(RolesAndPermissionsSeeder::class);
    }

    // ── Membership types ────────────────────────────────────────────────

    public function test_membership_type_create_redirects_to_types_tab(): void
    {
        $admin = $this->superAdmin();

        Livewire::actingAs($admin, 'admin')
            ->test(TypeForm::class)
            ->set('codeNumeric', '42')
            ->set('nameEn', 'Associate Member')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('notify', type: 'success', message: __('membership.admin.types.saved'))
            ->assertRedirect(route('admin.membership.index', ['tab' => 'types']));

        $this->assertSame(__('membership.admin.types.saved'), session('status'));

        $this->assertDatabaseHas('membership_types', ['code_numeric' => '42']);
    }

    /** The path the owner actually reported: UPDATE, not create. */
    public function test_membership_type_update_redirects_to_types_tab(): void
    {
        $admin = $this->superAdmin();

        $type = MembershipType::query()->create([
            'code_numeric' => '43',
            'name' => ['en' => 'General Member', 'ne' => null, 'ko' => null],
            'description' => ['en' => null, 'ne' => null, 'ko' => null],
            'order_index' => 100,
            'is_active' => true,
            'is_lifetime' => false,
            'auto_approve' => false,
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(TypeForm::class, ['membershipType' => $type])
            ->set('nameEn', 'General Member (renamed)')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('notify', type: 'success', message: __('membership.admin.types.saved'))
            ->assertRedirect(route('admin.membership.index', ['tab' => 'types']));

        $this->assertSame(__('membership.admin.types.saved'), session('status'));

        $this->assertSame('General Member (renamed)', $type->fresh()->name_en);
    }

    // ── Payment methods ─────────────────────────────────────────────────

    public function test_payment_method_create_redirects_to_methods_tab(): void
    {
        $admin = $this->superAdmin();

        Livewire::actingAs($admin, 'admin')
            ->test(PaymentMethodForm::class)
            ->set('code', 'bank-transfer')
            ->set('nameEn', 'Bank Transfer')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('notify', type: 'success', message: __('payments.admin.method_saved'))
            ->assertRedirect(route('admin.payments.index', ['tab' => 'methods']));

        $this->assertSame(__('payments.admin.method_saved'), session('status'));

        $this->assertDatabaseHas('payment_methods', ['code' => 'bank-transfer']);
    }

    public function test_payment_method_update_redirects_to_methods_tab(): void
    {
        $admin = $this->superAdmin();

        $method = PaymentMethod::query()->create([
            'code' => 'esewa-legacy',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name' => ['en' => 'eSewa', 'ne' => null, 'ko' => null],
            'instructions' => ['en' => null, 'ne' => null, 'ko' => null],
            'is_active' => true,
            'is_default' => false,
            'sort_order' => 10,
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(PaymentMethodForm::class, ['paymentMethod' => $method])
            ->set('nameEn', 'eSewa Wallet')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('notify', type: 'success', message: __('payments.admin.method_saved'))
            ->assertRedirect(route('admin.payments.index', ['tab' => 'methods']));

        $this->assertSame(__('payments.admin.method_saved'), session('status'));

        $this->assertSame('eSewa Wallet', $method->fresh()->name_en);
    }

    // ── Access: admin users & roles ─────────────────────────────────────

    public function test_admin_user_create_redirects_to_users_index(): void
    {
        $admin = $this->superAdmin();
        $role = Role::query()->where('name', 'membership_officer')->firstOrFail();

        Livewire::actingAs($admin, 'admin')
            ->test(UserCreate::class)
            ->set('name', 'Finance Officer')
            ->set('username', 'finance-officer')
            ->set('email', 'finance.officer@example.test')
            ->set('password', 'secret-password')
            ->set('password_confirmation', 'secret-password')
            ->set('selectedRole', $role->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('notify', type: 'success', message: __('access.users.created'))
            ->assertRedirect(route('admin.access.users.index'));

        $this->assertSame(__('access.users.created'), session('status'));

        $this->assertDatabaseHas('admin_users', ['username' => 'finance-officer']);
    }

    public function test_role_create_redirects_to_roles_index(): void
    {
        $admin = $this->superAdmin();

        Livewire::actingAs($admin, 'admin')
            ->test(RoleCreate::class)
            ->set('name', 'content_editor')
            ->set('display_name', 'Content Editor')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('notify', type: 'success', message: __('access.roles.saved'))
            ->assertRedirect(route('admin.access.roles.index'));

        $this->assertSame(__('access.roles.saved'), session('status'));

        $this->assertDatabaseHas('roles', ['name' => 'content_editor']);
    }

    // ── HTTP layer: every destination survives real route middleware ────

    public function test_membership_types_tab_destination_is_reachable(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.membership.index', ['tab' => 'types']))
            ->assertOk()
            // Rendered ONLY inside the `$tab === 'types'` branch of
            // membership-page.blade.php, so this pins the types tab specifically
            // rather than "the membership page loaded".
            ->assertSeeText(__('membership.admin.types.add'))
            ->assertSee(route('admin.membership.types.create'));
    }

    public function test_payment_methods_tab_destination_is_reachable(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.payments.index', ['tab' => 'methods']))
            ->assertOk()
            // Only rendered when $tab === 'methods' in payments-page.blade.php.
            ->assertSeeText(__('Add Payment Method'))
            ->assertSee(route('admin.payments.methods.create'));
    }

    public function test_admin_users_index_destination_is_reachable(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.access.users.index'))
            ->assertOk()
            ->assertSeeText(__('access.users.create_button'))
            ->assertSee(route('admin.access.users.create'));
    }

    public function test_admin_roles_index_destination_is_reachable(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.access.roles.index'))
            ->assertOk()
            ->assertSeeText(__('access.roles.create_button'))
            ->assertSee(route('admin.access.roles.create'));
    }

    /**
     * `admin.membership.types.index` and `admin.payments.methods.index` are
     * declared as backward-compat redirect closures, but their URIs are SHADOWED
     * by the tabbed page routes declared earlier in routes/tenant-web.php
     * (`/admin/membership/{tab?}` and `/admin/payments/{tab?}`), which match
     * first. The closures are therefore unreachable dead code, and both names
     * generate the very same URL as the tabbed index.
     *
     * This is why the fix targets the tabbed index directly — not to dodge an
     * extra 302 (there is none), but because it names the route that actually
     * serves the request. This test locks the equivalence down: if someone
     * reorders the route file so a stub wins, or repoints a save() at a stub
     * name, the URL identity or the 200 below breaks here.
     */
    public function test_legacy_list_route_names_resolve_to_the_tabbed_pages(): void
    {
        $admin = $this->superAdmin();

        $this->assertSame(
            route('admin.membership.index', ['tab' => 'types']),
            route('admin.membership.types.index'),
        );

        $this->assertSame(
            route('admin.payments.index', ['tab' => 'methods']),
            route('admin.payments.methods.index'),
        );

        // Served directly by the tabbed page — no redirect hop for wire:navigate.
        $this->actingAs($admin, 'admin')
            ->get(route('admin.membership.types.index'))
            ->assertOk()
            ->assertSeeText(__('membership.admin.types.add'));

        $this->actingAs($admin, 'admin')
            ->get(route('admin.payments.methods.index'))
            ->assertOk()
            ->assertSeeText(__('Add Payment Method'));
    }

    // ── Feedback actually REACHES the admin's eyes ──────────────────────
    //
    // The four saves emit both a toast and a `status` flash, and the toast is
    // the one that CANNOT survive the trip. Livewire registers its dispatch
    // hook before its redirect hook (livewire.esm.js `supportDispatches` at
    // ~:9997 vs `supportRedirects` at ~:10358), so `notify` appends the toast
    // into the CURRENT body; the redirect then runs `Alpine.navigate()` ->
    // `swapCurrentPageWithNewHtml` -> `document.body.replaceWith(newBody)`
    // (~:9158), which throws that toast away. Nothing rescues it: there is no
    // `@persist` anywhere in resources/views, and `createToastManager()` binds
    // the toast root once under `DOMContentLoaded` (app.js) with no
    // `livewire:navigated` listener, so the body swap never re-inits it.
    //
    // The flash survives precisely because `Alpine.navigate()` performs a real
    // server fetch for the destination, so Laravel renders it with the flash in
    // session. These tests drive the REAL writer (the component's save()) and
    // then read the REAL destination page, so they fail if either half breaks —
    // seeding `status` by hand would only prove the view can echo a key we set.

    public function test_saving_a_membership_type_shows_the_message_on_the_types_tab(): void
    {
        $admin = $this->superAdmin();

        Livewire::actingAs($admin, 'admin')
            ->test(TypeForm::class)
            ->set('codeNumeric', '44')
            ->set('nameEn', 'Honorary Member')
            ->call('save')
            ->assertHasNoErrors();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.membership.index', ['tab' => 'types']))
            ->assertOk()
            ->assertSeeText(__('membership.admin.types.saved'));
    }

    public function test_saving_a_payment_method_shows_the_message_on_the_methods_tab(): void
    {
        $admin = $this->superAdmin();

        Livewire::actingAs($admin, 'admin')
            ->test(PaymentMethodForm::class)
            ->set('code', 'cash-counter')
            ->set('nameEn', 'Cash Counter')
            ->call('save')
            ->assertHasNoErrors();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.payments.index', ['tab' => 'methods']))
            ->assertOk()
            ->assertSeeText(__('payments.admin.method_saved'));
    }

    public function test_creating_an_admin_user_shows_the_message_on_the_users_list(): void
    {
        $admin = $this->superAdmin();
        $role = Role::query()->where('name', 'membership_officer')->firstOrFail();

        Livewire::actingAs($admin, 'admin')
            ->test(UserCreate::class)
            ->set('name', 'Support Officer')
            ->set('username', 'support-officer')
            ->set('email', 'support.officer@example.test')
            ->set('password', 'secret-password')
            ->set('password_confirmation', 'secret-password')
            ->set('selectedRole', $role->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.access.users.index'))
            ->assertOk()
            ->assertSeeText(__('access.users.created'));
    }

    public function test_creating_a_role_shows_the_message_on_the_roles_list(): void
    {
        $admin = $this->superAdmin();

        Livewire::actingAs($admin, 'admin')
            ->test(RoleCreate::class)
            ->set('name', 'audit_reviewer')
            ->set('display_name', 'Audit Reviewer')
            ->call('save')
            ->assertHasNoErrors();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.access.roles.index'))
            ->assertOk()
            ->assertSeeText(__('access.roles.saved'));
    }

    /**
     * Negative control for the four tests above: without a save there is no
     * flash, so the banner must NOT be on the page. Without this, a view that
     * hardcoded the success string — or a banner that rendered unconditionally —
     * would keep them all green.
     */
    public function test_destinations_show_no_success_banner_without_a_save(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.membership.index', ['tab' => 'types']))
            ->assertOk()
            ->assertDontSee('data-admin-flash', escape: false)
            ->assertDontSeeText(__('membership.admin.types.saved'));

        $this->actingAs($admin, 'admin')
            ->get(route('admin.payments.index', ['tab' => 'methods']))
            ->assertOk()
            ->assertDontSee('data-admin-flash', escape: false)
            ->assertDontSeeText(__('payments.admin.method_saved'));

        $this->actingAs($admin, 'admin')
            ->get(route('admin.access.users.index'))
            ->assertOk()
            ->assertDontSee('data-admin-flash', escape: false)
            ->assertDontSeeText(__('access.users.created'));

        $this->actingAs($admin, 'admin')
            ->get(route('admin.access.roles.index'))
            ->assertOk()
            ->assertDontSee('data-admin-flash', escape: false)
            ->assertDontSeeText(__('access.roles.saved'));
    }

    private function superAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $admin->roles()->attach(Role::query()->where('name', 'superadmin')->firstOrFail());

        session()->start();

        return $admin;
    }
}
