<?php

namespace Tests\Feature\Admin\BusinessDirectory;

use App\Livewire\Admin\BusinessDirectory\Index;
use App\Models\AdminUser;
use App\Models\BusinessListing;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Permission;
use App\Models\Province;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Phase 4 / Task 11 — admin Business Directory listing index.
 *
 * Verifies the new `pending` default filter, the count badge surfaced
 * via `pendingCount`, and that the filter dropdown narrows by status.
 */
class IndexTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        // Reference fixtures required by the BusinessListingFactory FK lookups.
        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = District::create([
            'province_id' => $province->id,
            'name_en' => 'Kathmandu',
            'is_active' => true,
        ]);
        LocalLevel::create([
            'district_id' => $district->id,
            'name_en' => 'Kathmandu Metropolitan City',
            'type' => 'metropolitan',
            'is_active' => true,
        ]);
    }

    public function test_default_filter_is_pending_and_only_returns_pending_listings(): void
    {
        BusinessListing::factory()->count(2)->pending()->create();
        BusinessListing::factory()->count(3)->create(); // active by default

        $this->actingAsAdminWithPermissions(['business_directory.view']);

        Livewire::test(Index::class)
            ->assertSet('statusFilter', 'pending')
            ->assertViewHas('listings', fn ($l) => $l->total() === 2)
            ->assertViewHas('pendingCount', 2);
    }

    public function test_pending_count_badge_reflects_pending_total_regardless_of_filter(): void
    {
        BusinessListing::factory()->count(4)->pending()->create();
        BusinessListing::factory()->count(1)->create();

        $this->actingAsAdminWithPermissions(['business_directory.view']);

        Livewire::test(Index::class)
            ->set('statusFilter', 'active')
            ->assertViewHas('listings', fn ($l) => $l->total() === 1)
            ->assertViewHas('pendingCount', 4);
    }

    public function test_all_filter_returns_every_status(): void
    {
        BusinessListing::factory()->count(2)->pending()->create();
        BusinessListing::factory()->count(2)->create();
        BusinessListing::factory()->count(1)->rejected()->create();

        $this->actingAsAdminWithPermissions(['business_directory.view']);

        Livewire::test(Index::class)
            ->set('statusFilter', 'all')
            ->assertViewHas('listings', fn ($l) => $l->total() === 5);
    }

    public function test_rejected_filter_isolates_rejected_listings(): void
    {
        BusinessListing::factory()->count(2)->pending()->create();
        BusinessListing::factory()->count(3)->rejected()->create();

        $this->actingAsAdminWithPermissions(['business_directory.view']);

        Livewire::test(Index::class)
            ->set('statusFilter', 'rejected')
            ->assertViewHas('listings', fn ($l) => $l->total() === 3);
    }

    public function test_admin_without_view_permission_is_forbidden(): void
    {
        // The mount() guard short-circuits on missing
        // `business_directory.view`. Livewire's test harness catches the
        // bubbled HttpException, so we assert by checking that the abort
        // happens via the underlying Livewire `withExceptionHandling`
        // pathway, which surfaces the 403 in the raw response.
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        $thrown = null;
        try {
            Livewire::withoutLazyLoading()->test(Index::class);
        } catch (\Throwable $e) {
            $thrown = $e;
        }

        // If Livewire swallowed the abort, fall back to invoking mount directly.
        if ($thrown === null) {
            $component = new Index;
            try {
                $component->mount();
                $this->fail('Expected mount() to abort with 403.');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());

                return;
            }
        }

        $this->assertTrue(
            $thrown instanceof \Symfony\Component\HttpKernel\Exception\HttpException
                && $thrown->getStatusCode() === 403,
            'Expected 403 HttpException, got '.get_class($thrown).': '.$thrown->getMessage()
        );
    }

    public function test_add_business_button_hidden_without_moderate_permission(): void
    {
        $this->actingAsAdminWithPermissions(['business_directory.view']);

        Livewire::test(Index::class)
            ->assertDontSee(__('business_directory.admin.add_business_button'));
    }

    public function test_add_business_button_visible_with_moderate_permission(): void
    {
        $this->actingAsAdminWithPermissions(['business_directory.view', 'business_directory.moderate']);

        Livewire::test(Index::class)
            ->assertSee(__('business_directory.admin.add_business_button'));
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
                    'group' => 'business_directory',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
