<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\Api\V1\Board\MemberController;
use App\Http\Controllers\Api\V1\Board\VisionController;
use App\Livewire\Admin\Cms\BoardMemberForm;
use App\Livewire\Admin\Cms\BoardMemberTable;
use App\Livewire\Admin\Cms\VisionPageEditor;
use App\Models\AdminUser;
use App\Models\BoardMember;
use App\Models\Permission;
use App\Models\Role;
use App\Models\VisionPage;
use App\Support\Settings\Settings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Covers the admin authoring surface for the mobile-consumed board_members +
 * vision_pages content (task-216). The mobile client was correct end-to-end; the
 * bug was that this content could not be authored at all — there was no admin UI.
 *
 * HTTP smoke tests exercise the REAL routes (running route middleware + the
 * full-page layout), which Livewire::test() cannot prove. Livewire component
 * tests then verify the write path and, crucially, that the content the mobile
 * API reads becomes populated once authored here.
 */
class BoardVisionAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        // These routes are gated by module:board_members. In central (no-tenant)
        // test context Settings::isModuleEnabled() reduces to the install-state
        // mirror, so flipping the modules.board_members app-setting enables them.
        $this->enableBoardModule();
    }

    // ── HTTP smoke: real routes, real middleware, real layout ──────────────

    public function test_board_members_index_route_renders_for_authorised_admin(): void
    {
        $this->bypassTenancyMiddleware();
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.board-members.index'))
            ->assertOk()
            ->assertSeeHtml('data-board-member-table');
    }

    public function test_board_member_create_route_renders(): void
    {
        $this->bypassTenancyMiddleware();
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.board-members.create'))
            ->assertOk()
            ->assertSeeHtml('data-board-member-form');
    }

    public function test_board_member_edit_route_renders(): void
    {
        $this->bypassTenancyMiddleware();
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = $this->makeSuperAdmin();
        $member = BoardMember::factory()->create();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.board-members.edit', $member))
            ->assertOk()
            ->assertSeeHtml('data-board-member-form');
    }

    public function test_vision_route_renders(): void
    {
        $this->bypassTenancyMiddleware();
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.vision.edit'))
            ->assertOk()
            ->assertSeeHtml('data-vision-editor');
    }

    public function test_routes_forbidden_for_admin_without_board_permission(): void
    {
        $this->bypassTenancyMiddleware();
        $this->seed(RolesAndPermissionsSeeder::class);

        // Active admin with NO roles and NO board.manage grant.
        $admin = AdminUser::factory()->create(['is_active' => true]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.board-members.index'))
            ->assertForbidden();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.vision.edit'))
            ->assertForbidden();
    }

    public function test_routes_not_found_when_module_disabled(): void
    {
        $this->bypassTenancyMiddleware();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->disableBoardModule();
        $admin = $this->makeSuperAdmin();

        // The module:board_members gate 404s the whole feature when uninstalled.
        $this->actingAs($admin, 'admin')
            ->get(route('admin.board-members.index'))
            ->assertNotFound();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.vision.edit'))
            ->assertNotFound();
    }

    // ── Visibility chain: the admin must actually SEE the editors ──────────

    /**
     * Enabling a module is NOT the same as surfacing it. This renders the real
     * dashboard layout and asserts the AdminNavBuilder sidebar carries links to
     * BOTH editors — proving module gate + `board.manage` + nav entry + lang key
     * + icon all line up. Without this, the screens exist but stay unreachable.
     */
    public function test_sidebar_surfaces_both_editors_for_board_admin(): void
    {
        $this->bypassTenancyMiddleware();
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = $this->makeSuperAdmin();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('admin.board-members.index'))
            ->assertSee(route('admin.vision.edit'));
    }

    /** Negative control: the sidebar entries are permission-gated, not always-on. */
    public function test_sidebar_hides_board_editors_from_admin_without_board_permission(): void
    {
        $this->bypassTenancyMiddleware();
        $this->seed(RolesAndPermissionsSeeder::class);

        $admin = AdminUser::factory()->create(['is_active' => true]);
        $dashboard = Permission::query()->where('name', 'admin.dashboard.view')->firstOrFail();
        $admin->permissions()->syncWithoutDetaching([$dashboard->id]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee(route('admin.board-members.index'))
            ->assertDontSee(route('admin.vision.edit'));
    }

    /**
     * The install-only-seeder trap. RolesAndPermissionsSeeder only runs at tenant
     * PROVISION time, so a permission added later never reaches the ~28 already-
     * installed tenants and the screen stays dark for their delegated editors
     * forever. The tenant data migration is the prescribed fix — but a plain
     * `migrate:fresh` run can NEVER exercise it, because migrations execute before
     * seeders, so `roles` is empty and the backfill loop is a no-op.
     *
     * This test reconstructs the real shape of an ALREADY-INSTALLED tenant — roles
     * present, board permissions absent — and runs the migration's up() against it.
     */
    public function test_backfill_migration_grants_board_permissions_to_existing_tenant_roles(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        // Regress the tenant to its pre-board state: drop the permission rows (the
        // grants cascade with them) exactly as a tenant seeded before they existed.
        $boardPermissionIds = Permission::query()
            ->whereIn('name', ['board.manage', 'board.publish'])
            ->pluck('id');

        DB::table('role_has_permissions')->whereIn('permission_id', $boardPermissionIds)->delete();
        DB::table('admin_user_has_permissions')->whereIn('permission_id', $boardPermissionIds)->delete();
        Permission::query()->whereIn('id', $boardPermissionIds)->delete();

        $superadminRole = Role::query()->where('name', 'superadmin')->firstOrFail();
        $boardEditorRole = Role::query()->where('name', 'board_editor')->firstOrFail();

        // Precondition: a board_editor genuinely cannot reach the editors today.
        $editor = AdminUser::factory()->create(['is_active' => true]);
        $editor->roles()->attach($boardEditorRole);
        $this->assertFalse($editor->fresh()->hasPermission('board.manage'));

        // Run the shipped migration exactly as `tenants:migrate` would.
        $migration = require database_path(
            'migrations/tenant/2026_07_14_000001_grant_board_permissions_to_existing_tenant_roles.php'
        );
        $migration->up();

        foreach (['board.manage', 'board.publish'] as $name) {
            $permission = Permission::query()->where('name', $name)->first();
            $this->assertNotNull($permission, "Migration did not create the {$name} permission.");

            foreach ([$superadminRole, $boardEditorRole] as $role) {
                $this->assertDatabaseHas('role_has_permissions', [
                    'role_id' => $role->id,
                    'permission_id' => $permission->id,
                ]);
            }
        }

        // The delegated editor can now actually reach the new screens.
        $this->assertTrue($editor->fresh()->hasPermission('board.manage'));

        // Idempotent: `tenants:migrate` re-runs and deploys must not duplicate rows.
        $migration->up();
        $this->assertSame(
            1,
            Permission::query()->where('name', 'board.manage')->count(),
            'Migration is not idempotent — it duplicated the permission row.'
        );
    }

    // ── Write path: authored content becomes readable by the mobile API ────

    public function test_board_member_form_persists_detail_fields_the_api_reads(): void
    {
        $this->actingAsBoardAdmin();

        Livewire::test(BoardMemberForm::class)
            ->set('form.full_name_en', 'Ram Bahadur Thapa')
            ->set('form.full_name_ne', 'राम बहादुर थापा')
            ->set('form.role_title_en', 'President')
            ->set('form.bio_en', 'A long, meaningful biography.')
            ->set('form.bio_ne', 'नेपाली परिचय।')
            ->set('form.term_en', '2024-2026')
            ->set('form.email', 'ram@ncda.org.np')
            ->set('form.phone', '+9779800000000')
            ->set('form.facebook_url', 'https://facebook.com/ram')
            ->set('form.order_index', 1)
            ->set('form.is_active', true)
            ->set('form.publish_status', 'published')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.board-members.index'));

        $member = BoardMember::query()->firstOrFail();
        $this->assertSame('A long, meaningful biography.', $member->bio_en);
        $this->assertSame('2024-2026', $member->term_en);
        $this->assertSame('ram@ncda.org.np', $member->email);
        $this->assertSame('published', $member->publish_status);
        $this->assertNotNull($member->published_at);

        // Prove the exact endpoint the mobile app reads now returns the bio/term/email.
        $data = $this->apiBoardMemberShow($member);
        $this->assertSame('A long, meaningful biography.', $data['bio']);
        $this->assertSame('2024-2026', $data['term']);
        $this->assertSame('ram@ncda.org.np', $data['email']);
    }

    /**
     * REGRESSION (board-members-publish-default): a board member created through
     * the admin form WITHOUT touching the publish-status control must default to
     * PUBLISHED, so it appears in the NCDA mobile app on add — the same way
     * News/Notice appear when the owner uses their primary "Publish" action.
     *
     * The bug was that the form defaulted the create-path publish_status to
     * `draft`, while the board API only returns `publish_status='published'`
     * rows, so freshly-added members silently never showed up. We drive the
     * real admin-facing writer and never seed publish_status ourselves —
     * seeding the very field under test would prove nothing about the default.
     */
    public function test_new_board_member_defaults_to_published_and_appears_in_the_api(): void
    {
        $this->actingAsBoardAdmin();

        Livewire::test(BoardMemberForm::class)
            // The create-path default itself is the thing under test — pin it so a
            // future flip back to 'draft' fails here, not silently in production.
            ->assertSet('form.publish_status', 'published')
            ->set('form.full_name_en', 'Default Publish Member')
            ->set('form.role_title_en', 'Treasurer')
            ->set('form.order_index', 1)
            ->set('form.is_active', true)
            // Deliberately do NOT set form.publish_status — rely on the default.
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.board-members.index'));

        $member = BoardMember::query()->firstOrFail();

        // Write default now mirrors News/Notice's primary "Publish" create action.
        $this->assertSame('published', $member->publish_status);
        $this->assertNotNull($member->published_at);

        // And the exact read gate the mobile board list applies (publish_status
        // = published AND is_active) WOULD return it: GET /api/v1/board/members.
        $listed = $this->apiBoardMemberList();
        $ids = array_column($listed['items'], 'id');
        $this->assertContains(
            $member->id,
            $ids,
            'A freshly-added board member must appear in the mobile board list.'
        );
    }

    public function test_board_member_form_requires_name_and_role(): void
    {
        $this->actingAsBoardAdmin();

        Livewire::test(BoardMemberForm::class)
            ->set('form.full_name_en', '')
            ->set('form.role_title_en', '')
            ->call('save')
            ->assertHasErrors([
                'form.full_name_en' => 'required',
                'form.role_title_en' => 'required',
            ]);
    }

    public function test_board_table_delete_removes_member(): void
    {
        $this->actingAsBoardAdmin();
        $member = BoardMember::factory()->create();

        Livewire::test(BoardMemberTable::class)
            ->call('delete', $member->id)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('board_members', ['id' => $member->id]);
    }

    public function test_vision_editor_publishes_page_the_api_serves(): void
    {
        $this->actingAsBoardAdmin();

        Livewire::test(VisionPageEditor::class)
            ->set('form.title_en', 'Our Vision')
            ->set('form.title_ne', 'हाम्रो दृष्टि')
            ->set('form.body_en', 'We envision a healthy nation.')
            ->set('form.body_ne', 'हामी स्वस्थ राष्ट्रको परिकल्पना गर्छौं।')
            ->set('form.publish_status', 'published')
            ->call('save')
            ->assertHasNoErrors();

        $page = VisionPage::query()->where('slug', 'vision')->firstOrFail();
        $this->assertSame('published', $page->publish_status);
        $this->assertNotNull($page->published_at);

        // The mobile GET /api/v1/vision/vision must now return 200 with the body.
        $payload = $this->apiVisionShow('vision');
        $this->assertNull($payload['error']);
        $this->assertSame('Our Vision', $payload['data']['title']);
        $this->assertSame('We envision a healthy nation.', $payload['data']['body']);
    }

    public function test_vision_editor_requires_title_and_body(): void
    {
        $this->actingAsBoardAdmin();

        Livewire::test(VisionPageEditor::class)
            ->set('form.title_en', '')
            ->set('form.body_en', '')
            ->call('save')
            ->assertHasErrors([
                'form.title_en' => 'required',
                'form.body_en' => 'required',
            ]);
    }

    public function test_unpublished_vision_still_404s_api_contract_unchanged(): void
    {
        $this->actingAsBoardAdmin();

        // Author but leave as draft — the shipped mobile client relies on the 404.
        Livewire::test(VisionPageEditor::class)
            ->set('form.title_en', 'Draft Vision')
            ->set('form.body_en', 'Not yet public.')
            ->set('form.publish_status', 'draft')
            ->call('save')
            ->assertHasNoErrors();

        $payload = $this->apiVisionShow('vision');
        $this->assertNotNull($payload['error']);
        $this->assertSame('NOT_FOUND', $payload['error']['code']);
    }

    // ── Korean (Layer B dynamic i18n): the _ko mass-assignment trap ────────

    /**
     * REGRESSION: the translatable `{base}_ko` columns are STORED generated
     * columns and only the `{base}` JSON is fillable, so a flat `{base}_ko` key
     * is silently dropped by mass-assignment. A ko-locale admin typing Korean
     * would see it vanish on create. Proven at the persistence layer (generated
     * column + JSON base) — the read API still only emits en/ne, so ko is not
     * asserted through it.
     */
    public function test_board_member_form_persists_korean_when_ko_locale_active(): void
    {
        $this->activateKoLocale();
        $this->actingAsBoardAdmin();

        // Precondition: ko is genuinely an active locale, so the form gates KO on.
        $this->assertContains('ko', Settings::supportedLocales());

        Livewire::test(BoardMemberForm::class)
            ->assertSet('koActive', true)
            ->set('form.full_name_en', 'Ram')
            ->set('form.full_name_ko', '람')
            ->set('form.role_title_en', 'President')
            ->set('form.role_title_ko', '회장')
            ->set('form.bio_en', 'English bio.')
            ->set('form.bio_ko', '한국어 약력.')
            ->set('form.term_ko', '이천이십사')
            ->set('form.order_index', 1)
            ->set('form.is_active', true)
            ->set('form.publish_status', 'published')
            ->call('save')
            ->assertHasNoErrors();

        $member = BoardMember::query()->firstOrFail()->fresh();

        // The Korean value survived mass-assignment into the canonical JSON base…
        $this->assertSame('람', $member->translations('full_name')['ko']);
        $this->assertSame('한국어 약력.', $member->translations('bio')['ko']);
        // …and round-trips through the STORED generated suffix columns.
        $this->assertSame('람', $member->full_name_ko);
        $this->assertSame('회장', $member->role_title_ko);
        $this->assertSame('한국어 약력.', $member->bio_ko);
        $this->assertSame('이천이십사', $member->term_ko);
        // English is unaffected.
        $this->assertSame('Ram', $member->full_name_en);
        $this->assertSame('English bio.', $member->bio_en);
    }

    public function test_vision_editor_persists_korean_when_ko_locale_active(): void
    {
        $this->activateKoLocale();
        $this->actingAsBoardAdmin();

        $this->assertContains('ko', Settings::supportedLocales());

        Livewire::test(VisionPageEditor::class)
            ->assertSet('koActive', true)
            ->set('form.title_en', 'Our Vision')
            ->set('form.title_ko', '우리의 비전')
            ->set('form.body_en', 'English body.')
            ->set('form.body_ko', '한국어 본문.')
            ->set('form.publish_status', 'published')
            ->call('save')
            ->assertHasNoErrors();

        $page = VisionPage::query()->where('slug', 'vision')->firstOrFail()->fresh();

        $this->assertSame('우리의 비전', $page->translations('title')['ko']);
        $this->assertSame('한국어 본문.', $page->translations('body')['ko']);
        $this->assertSame('우리의 비전', $page->title_ko);
        $this->assertSame('한국어 본문.', $page->body_ko);
        $this->assertSame('Our Vision', $page->title_en);
    }

    /**
     * Guard for the fix's replace-not-merge risk: writing the full `{base}` JSON
     * map replaces the stored value, so a save while ko is INACTIVE (no KO input)
     * must carry the existing Korean through rather than blank it. The fix reads
     * the current KO translation and re-includes it exactly for this reason.
     */
    public function test_editing_with_ko_inactive_preserves_existing_korean(): void
    {
        // ko NOT activated → koActive resolves false on mount.
        $this->actingAsBoardAdmin();

        $member = BoardMember::factory()->create();
        $member->setTranslations('full_name', ['ko' => '람'])
            ->setTranslations('bio', ['ko' => '한국어 약력.'])
            ->save();
        $this->assertSame('람', $member->fresh()->full_name_ko);

        // Mirror the production edit route, which passes the route-model-bound
        // BoardMember instance (never a bare int) into the full-page component.
        Livewire::test(BoardMemberForm::class, ['member' => $member])
            ->assertSet('koActive', false)
            ->set('form.full_name_en', 'Updated Name')
            ->call('save')
            ->assertHasNoErrors();

        $fresh = $member->fresh();
        $this->assertSame('Updated Name', $fresh->full_name_en);
        // Korean must survive a non-KO edit.
        $this->assertSame('람', $fresh->full_name_ko);
        $this->assertSame('한국어 약력.', $fresh->bio_ko);
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    /**
     * Faithfully activate the `ko` locale through the real registry: turn on the
     * dynamic_i18n flag and mark en/ne/ko active in the central `languages`
     * table, then flush the memoised locale cache. After this
     * Settings::supportedLocales() returns ko, so the forms gate KO inputs on.
     */
    private function activateKoLocale(): void
    {
        \App\Models\AppSetting::query()->updateOrCreate(
            ['key' => 'i18n.dynamic_enabled'],
            ['value_bool' => true],
        );

        foreach ([['en', true], ['ne', false], ['ko', false]] as $i => [$code, $isDefault]) {
            \App\Models\Language::query()->updateOrCreate(
                ['code' => $code],
                [
                    'name' => strtoupper($code),
                    'native_name' => $code,
                    'is_active' => true,
                    'is_default' => $isDefault,
                    'sort' => $i + 1,
                ],
            );
        }

        Settings::flushCache();
    }

    private function apiBoardMemberShow(BoardMember $member, array $query = []): array
    {
        $request = Request::create('/api/v1/board/members/'.$member->id, 'GET', $query);
        $this->app->instance('request', $request);

        return json_decode((new MemberController)->show($member->fresh())->getContent(), true)['data'];
    }

    private function apiBoardMemberList(array $query = []): array
    {
        $request = Request::create('/api/v1/board/members', 'GET', $query);
        $this->app->instance('request', $request);

        return json_decode((new MemberController)->index()->getContent(), true)['data'];
    }

    private function apiVisionShow(string $slug, array $query = []): array
    {
        $request = Request::create('/api/v1/vision/'.$slug, 'GET', $query);
        $this->app->instance('request', $request);

        return json_decode((new VisionController)->show($slug)->getContent(), true);
    }

    private function enableBoardModule(): void
    {
        \App\Models\AppSetting::query()->updateOrCreate(
            ['key' => 'modules.board_members'],
            ['value_bool' => true],
        );
        Settings::flushCache();
    }

    private function disableBoardModule(): void
    {
        \App\Models\AppSetting::query()->updateOrCreate(
            ['key' => 'modules.board_members'],
            ['value_bool' => false],
        );
        Settings::flushCache();
    }

    private function bypassTenancyMiddleware(): void
    {
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    private function makeSuperAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $role = Role::query()->where('name', 'superadmin')->firstOrFail();
        $admin->roles()->attach($role);

        return $admin;
    }

    private function actingAsBoardAdmin(): AdminUser
    {
        // The Livewire component mounts abort_unless board.manage; grant it
        // directly so the component tests don't depend on the full seeder.
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $permission = Permission::query()->firstOrCreate(
            ['name' => 'board.manage'],
            ['display_name' => 'Manage board members and vision pages', 'group' => 'content'],
        );
        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
