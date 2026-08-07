<?php

namespace Tests\Feature\Admin\Membership;

use App\Livewire\Admin\Membership\RequestTable;
use App\Models\AdminUser;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Permission;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * BUG 1 — admin table pagination 404.
 *
 * The admin membership tables use Livewire's WithPagination trait, but the
 * pagination markup was rendered through the custom vendor view
 * (resources/views/vendor/pagination/tailwind.blade.php) which emitted plain
 * <a href="{{ $paginator->nextPageUrl() }}"> full-page navigation links. For a
 * nested Livewire component those URLs resolve wrongly (doubled /admin/, no tab
 * segment) → 404, and a full-page nav is the wrong UX for an SPA table.
 *
 * The fix makes the shared vendor pagination view Livewire-aware: when rendered
 * inside a Livewire component it emits wire:click="previousPage|nextPage|gotoPage"
 * controls (in-place paging) instead of <a href> full-nav links.
 */
class RequestTablePaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_pagination_renders_livewire_controls_not_full_nav_links(): void
    {
        $this->actingAsAdminWithPermissions(['membership.requests.view']);

        $type = MembershipType::factory()->create(['code_numeric' => '11']);

        // More than one page worth (paginate(10)).
        MembershipRequest::factory()->count(15)->create([
            'membership_type_id' => $type->id,
        ]);

        $html = Livewire::test(RequestTable::class)->html();

        // Livewire-driven paging must be present.
        $this->assertStringContainsString('wire:click="nextPage', $html);

        // No full-page navigation pagination links that would 404 in a nested
        // Livewire component (the doubled-path symptom). We must not emit an
        // <a> tag whose href is a page URL.
        $this->assertDoesNotMatchRegularExpression(
            '/<a[^>]+href="[^"]*[?&]page=\d+"/',
            $html,
            'Pagination must not emit full-navigation <a href="...?page=N"> links inside a Livewire table.'
        );
    }

    public function test_next_page_changes_page_in_component(): void
    {
        $this->actingAsAdminWithPermissions(['membership.requests.view']);

        $type = MembershipType::factory()->create(['code_numeric' => '11']);

        MembershipRequest::factory()->count(15)->create([
            'membership_type_id' => $type->id,
        ]);

        Livewire::test(RequestTable::class)
            ->assertSet('paginators.page', 1)
            ->call('nextPage')
            ->assertSet('paginators.page', 2)
            ->call('gotoPage', 1)
            ->assertSet('paginators.page', 1);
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
                    'group' => 'membership',
                ],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
