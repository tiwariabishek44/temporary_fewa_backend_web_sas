<?php

namespace Tests\Feature\Admin\NcdaBusinessDirectory;

use App\Livewire\Admin\NcdaBusinessDirectory\Detail;
use App\Models\AdminUser;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\NcdaBusinessDirectoryAuditLog;
use App\Models\NcdaBusinessListing;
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
 * Admin moderation action bar on the NCDA business listing detail page.
 * Each test drives one transition end-to-end through the Livewire
 * component and asserts both the listing row and the audit-log row that
 * the underlying ListingService emits.
 */
class DetailTest extends TestCase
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
            'name_en' => 'Kathmandu Metropolitan City',
            'type' => 'metropolitan',
            'is_active' => true,
        ]);
    }

    public function test_approve_transitions_pending_listing_to_active(): void
    {
        $listing = NcdaBusinessListing::factory()->pending()->create();
        $admin = $this->actingAsAdminWithPermissions(['ncda_business_directory.view', 'ncda_business_directory.moderate']);

        Livewire::test(Detail::class, [$listing->id])
            ->call('approve');

        $fresh = $listing->fresh();
        $this->assertSame(NcdaBusinessListing::STATUS_ACTIVE, $fresh->status);
        $this->assertSame($admin->id, $fresh->approved_by);
        $this->assertDatabaseHas('ncda_business_directory_audit_logs', [
            'listing_id' => $listing->id,
            'action' => NcdaBusinessDirectoryAuditLog::ACTION_APPROVED,
            'actor_admin_id' => $admin->id,
        ]);
    }

    public function test_reject_requires_reason_and_persists_it_on_listing(): void
    {
        $listing = NcdaBusinessListing::factory()->pending()->create();
        $admin = $this->actingAsAdminWithPermissions(['ncda_business_directory.view', 'ncda_business_directory.moderate']);

        // Reject without a reason should fail validation.
        Livewire::test(Detail::class, [$listing->id])
            ->set('rejectReason', '')
            ->call('reject')
            ->assertHasErrors(['rejectReason' => 'required']);

        $this->assertSame(NcdaBusinessListing::STATUS_PENDING, $listing->fresh()->status);

        // Reject with a reason transitions to rejected.
        Livewire::test(Detail::class, [$listing->id])
            ->set('rejectReason', 'Incomplete contact info.')
            ->call('reject')
            ->assertHasNoErrors()
            ->assertSet('rejectReason', '');

        $fresh = $listing->fresh();
        $this->assertSame(NcdaBusinessListing::STATUS_REJECTED, $fresh->status);
        $this->assertSame('Incomplete contact info.', $fresh->reject_reason);
        $this->assertSame($admin->id, $fresh->rejected_by);
    }

    public function test_unlist_requires_reason_and_transitions_active_to_unlisted(): void
    {
        $listing = NcdaBusinessListing::factory()->create(); // active by default
        $admin = $this->actingAsAdminWithPermissions(['ncda_business_directory.view', 'ncda_business_directory.moderate']);

        Livewire::test(Detail::class, [$listing->id])
            ->set('unlistReason', '')
            ->call('unlist')
            ->assertHasErrors(['unlistReason' => 'required']);

        $this->assertSame(NcdaBusinessListing::STATUS_ACTIVE, $listing->fresh()->status);

        Livewire::test(Detail::class, [$listing->id])
            ->set('unlistReason', 'Spam content.')
            ->call('unlist')
            ->assertHasNoErrors();

        $fresh = $listing->fresh();
        $this->assertSame(NcdaBusinessListing::STATUS_UNLISTED, $fresh->status);
        $this->assertSame('Spam content.', $fresh->unlist_reason);
        $this->assertSame($admin->id, $fresh->unlisted_by);
    }

    public function test_relist_returns_unlisted_listing_to_active(): void
    {
        $listing = NcdaBusinessListing::factory()->create();
        $admin = AdminUser::factory()->create();
        $listing->update([
            'status' => NcdaBusinessListing::STATUS_UNLISTED,
            'unlisted_at' => now(),
            'unlisted_by' => $admin->id,
            'unlist_reason' => 'Old reason',
        ]);

        $this->actingAsAdminWithPermissions(['ncda_business_directory.view', 'ncda_business_directory.moderate']);

        Livewire::test(Detail::class, [$listing->id])
            ->call('relist');

        $fresh = $listing->fresh();
        $this->assertSame(NcdaBusinessListing::STATUS_ACTIVE, $fresh->status);
        $this->assertNull($fresh->unlist_reason);
    }

    public function test_admin_without_moderate_permission_cannot_approve(): void
    {
        $listing = NcdaBusinessListing::factory()->pending()->create();
        $this->actingAsAdminWithPermissions(['ncda_business_directory.view']);

        // Drive approve() directly on a freshly-mounted component so the
        // abort(403) from authorizeModerate() bubbles past Livewire's
        // exception-swallowing test harness.
        $component = new Detail;
        $component->mount($listing);

        try {
            $component->approve(app(\App\Services\NcdaBusinessDirectory\ListingService::class));
            $this->fail('Expected approve() to abort with 403.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertSame(NcdaBusinessListing::STATUS_PENDING, $listing->fresh()->status);
    }

    public function test_view_permission_required_to_open_detail(): void
    {
        $listing = NcdaBusinessListing::factory()->create();
        $admin = AdminUser::factory()->create();
        session()->start();
        $this->actingAs($admin, 'admin');

        // Drive mount() directly — the Livewire test harness sometimes catches
        // mount-time aborts internally, but the component class behaviour is
        // what we want to validate.
        $component = new Detail;

        try {
            $component->mount($listing);
            $this->fail('Expected mount() to abort with 403.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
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
