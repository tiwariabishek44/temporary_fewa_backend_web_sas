<?php

namespace Tests\Feature\Admin\NcdaBusinessDirectory;

use App\Livewire\Admin\NcdaBusinessDirectory\CategoriesIndex;
use App\Models\AdminUser;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\NcdaBusinessCategory;
use App\Models\NcdaBusinessListing;
use App\Models\Permission;
use App\Models\Province;
use App\Services\Medicines\TradeCategoryService;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

class CategoriesIndexTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = District::create([
            'province_id' => $province->id,
            'name_en' => 'Kathmandu',
            'is_active' => true,
        ]);
        LocalLevel::create([
            'district_id' => $district->id,
            'name_en' => 'KMC',
            'type' => 'metropolitan',
            'is_active' => true,
        ]);
    }

    public function test_view_permission_required_to_mount(): void
    {
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $component = new CategoriesIndex;

        try {
            $component->mount();
            $this->fail('Expected mount() to abort with 403.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_index_lists_existing_categories(): void
    {
        NcdaBusinessCategory::factory()->create(['name_en' => 'Food']);
        NcdaBusinessCategory::factory()->create(['name_en' => 'Tech']);

        $this->actingAsAdminWithPermissions(['ncda_business_directory.categories.view']);

        Livewire::test(CategoriesIndex::class)
            ->assertSee('Food')
            ->assertSee('Tech');
    }

    public function test_search_narrows_by_name(): void
    {
        NcdaBusinessCategory::factory()->create(['name_en' => 'Food']);
        NcdaBusinessCategory::factory()->create(['name_en' => 'Tech']);

        $this->actingAsAdminWithPermissions(['ncda_business_directory.categories.view']);

        Livewire::test(CategoriesIndex::class)
            ->set('search', 'Foo')
            ->assertSee('Food')
            ->assertDontSee('Tech');
    }

    public function test_save_creates_a_category_with_slug(): void
    {
        $this->actingAsAdminWithPermissions(['ncda_business_directory.categories.view', 'ncda_business_directory.categories.manage']);

        Livewire::test(CategoriesIndex::class)
            ->call('openCreate')
            ->set('name_en', 'Restaurants')
            ->set('name_ne', 'रेस्टुरेन्ट')
            ->call('save')
            ->assertHasNoErrors();

        $cat = NcdaBusinessCategory::query()->where('name_en', 'Restaurants')->first();
        $this->assertNotNull($cat);
        $this->assertSame('restaurants', $cat->slug);
        $this->assertTrue($cat->is_active);
    }

    public function test_save_blocks_when_admin_lacks_manage_permission(): void
    {
        $this->actingAsAdminWithPermissions(['ncda_business_directory.categories.view']);

        // openCreate() calls authorizeManage() → abort(403). Routed through the
        // Livewire test harness the abort surfaces as a 403 response, not a
        // thrown exception, so assert on the response status.
        Livewire::test(CategoriesIndex::class)
            ->call('openCreate')
            ->assertForbidden();
    }

    public function test_edit_prefills_form(): void
    {
        $cat = NcdaBusinessCategory::factory()->create(['name_en' => 'Health', 'name_ne' => 'स्वास्थ्य']);

        $this->actingAsAdminWithPermissions(['ncda_business_directory.categories.view', 'ncda_business_directory.categories.manage']);

        Livewire::test(CategoriesIndex::class)
            ->call('openEdit', $cat->id)
            ->assertSet('name_en', 'Health')
            ->assertSet('name_ne', 'स्वास्थ्य')
            ->assertSet('editingId', $cat->id);
    }

    public function test_delete_is_blocked_when_category_has_listings(): void
    {
        $cat = NcdaBusinessCategory::factory()->create(['name_en' => 'Retail']);
        NcdaBusinessListing::factory()->create(['category_id' => $cat->id]);

        $this->actingAsAdminWithPermissions(['ncda_business_directory.categories.view', 'ncda_business_directory.categories.manage']);

        Livewire::test(CategoriesIndex::class)
            ->call('delete', $cat->id);

        $this->assertNotNull($cat->fresh(), 'category should still exist when listings reference it');
    }

    public function test_delete_succeeds_when_no_listings_reference_the_category(): void
    {
        $cat = NcdaBusinessCategory::factory()->create(['name_en' => 'Empty']);

        $this->actingAsAdminWithPermissions(['ncda_business_directory.categories.view', 'ncda_business_directory.categories.manage']);

        Livewire::test(CategoriesIndex::class)
            ->call('delete', $cat->id);

        $this->assertNull($cat->fresh());
    }

    /**
     * Medicine Catalog v2 §6.1 — THE REPRO, through the actual admin screen.
     *
     * save() recomputed the slug from name_en on every save, so renaming the
     * "Manufacturer" trade role re-slugged it to `manufacturers-pharma`. Every
     * capability/moderation/communication matrix is keyed by that slug, so the
     * rename silently revoked every capability of every business in the role — and
     * the next `medicines:sync-trade-roles` then created a DUPLICATE category.
     *
     * The rename itself must still land: an admin may absolutely call the role
     * something else. Only the slug freezes.
     */
    public function test_renaming_a_fixed_trade_role_does_not_re_slug_it(): void
    {
        app(TradeCategoryService::class)->seedFor('ncda_business_listings');

        $role = NcdaBusinessCategory::query()->where('slug', 'manufacturer')->firstOrFail();

        $this->actingAsAdminWithPermissions(['ncda_business_directory.categories.view', 'ncda_business_directory.categories.manage']);

        Livewire::test(CategoriesIndex::class)
            ->call('openEdit', $role->id)
            ->set('name_en', 'Manufacturers (Pharma)')
            ->set('name_ne', 'उत्पादक (फार्मा)')
            ->call('save')
            ->assertHasNoErrors();

        $role->refresh();

        $this->assertSame('manufacturer', $role->slug, 'a fixed trade role must keep its slug through a rename');
        $this->assertSame('Manufacturers (Pharma)', $role->name_en, 'the rename itself must still land');
        $this->assertTrue($role->isSystem());
    }

    /** An ordinary category still re-slugs on rename — the guard is scoped to is_system rows. */
    public function test_renaming_an_ordinary_category_still_re_slugs_it(): void
    {
        $cat = NcdaBusinessCategory::factory()->create(['name_en' => 'Courier', 'name_ne' => 'कुरियर']);

        $this->actingAsAdminWithPermissions(['ncda_business_directory.categories.view', 'ncda_business_directory.categories.manage']);

        Livewire::test(CategoriesIndex::class)
            ->call('openEdit', $cat->id)
            ->set('name_en', 'Courier Services')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('courier-services', $cat->fresh()->slug);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function actingAsAdminWithPermissions(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $permissionName) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $permissionName],
                [
                    'display_name' => ucfirst(str_replace('.', ' ', $permissionName)),
                    'group' => 'ncda_business_directory',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
