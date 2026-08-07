<?php

namespace Tests\Unit\Services\NcdaBusinessDirectory;

use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\NcdaBusinessCategory;
use App\Models\NcdaBusinessDirectoryAuditLog;
use App\Models\NcdaBusinessListing;
use App\Models\Province;
use App\Models\User;
use App\Services\NcdaBusinessDirectory\ListingService;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Unit-style tests for the NcdaBusinessDirectory ListingService state
 * machine. Despite living under tests/Unit, these tests drive the service
 * end-to-end against the tenant DB — that is the cheapest accurate harness
 * because the service writes audit-log rows and image paths and uses
 * transactions.
 *
 * Fork of Tests\Unit\Services\BusinessDirectory\ListingServiceTest.
 */
class ListingServiceTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);

        // Seed minimal location fixtures used by the NcdaBusinessListing
        // factory and the submit() path (FKs require real rows).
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

    public function test_submit_creates_listing_in_pending_status(): void
    {
        $member = User::factory()->create();

        $listing = app(ListingService::class)->submit($member, $this->validAttrs(['business_name' => 'Namaste Tours']), []);

        $this->assertSame(NcdaBusinessListing::STATUS_PENDING, $listing->status);
        $this->assertNotNull($listing->submitted_at);
        $this->assertNull($listing->approved_at);
        $this->assertSame($member->id, $listing->user_id);
        $this->assertNotEmpty($listing->slug);
        $this->assertDatabaseHas('ncda_business_directory_audit_logs', [
            'listing_id' => $listing->id,
            'actor_user_id' => $member->id,
            'action' => NcdaBusinessDirectoryAuditLog::ACTION_SUBMITTED,
        ]);
    }

    public function test_submit_skips_pending_when_auto_approve_enabled(): void
    {
        AppSetting::updateValue('ncda_business_directory', [
            'value_json' => ['auto_approve' => true],
        ]);

        $member = User::factory()->create();

        $listing = app(ListingService::class)->submit($member, $this->validAttrs(), []);

        $this->assertSame(NcdaBusinessListing::STATUS_ACTIVE, $listing->status);
        $this->assertNotNull($listing->approved_at);
        $this->assertNull($listing->approved_by);

        // Both audit rows are written — submitted (by member) and approved
        // (auto, no actor).
        $this->assertDatabaseHas('ncda_business_directory_audit_logs', [
            'listing_id' => $listing->id,
            'action' => NcdaBusinessDirectoryAuditLog::ACTION_SUBMITTED,
            'actor_user_id' => $member->id,
        ]);
        $this->assertDatabaseHas('ncda_business_directory_audit_logs', [
            'listing_id' => $listing->id,
            'action' => NcdaBusinessDirectoryAuditLog::ACTION_APPROVED,
            'actor_admin_id' => null,
            'actor_user_id' => null,
        ]);
    }

    public function test_approve_transitions_pending_to_active(): void
    {
        $listing = NcdaBusinessListing::factory()->pending()->create();
        $admin = AdminUser::factory()->create();

        app(ListingService::class)->approve($listing, $admin);

        $fresh = $listing->fresh();
        $this->assertSame(NcdaBusinessListing::STATUS_ACTIVE, $fresh->status);
        $this->assertSame($admin->id, $fresh->approved_by);
        $this->assertNotNull($fresh->approved_at);
        $this->assertDatabaseHas('ncda_business_directory_audit_logs', [
            'listing_id' => $listing->id,
            'action' => NcdaBusinessDirectoryAuditLog::ACTION_APPROVED,
            'actor_admin_id' => $admin->id,
        ]);
    }

    public function test_reject_transitions_pending_to_rejected_with_reason(): void
    {
        $listing = NcdaBusinessListing::factory()->pending()->create();
        $admin = AdminUser::factory()->create();

        app(ListingService::class)->reject($listing, $admin, 'Incomplete information');

        $fresh = $listing->fresh();
        $this->assertSame(NcdaBusinessListing::STATUS_REJECTED, $fresh->status);
        $this->assertSame('Incomplete information', $fresh->reject_reason);
        $this->assertSame($admin->id, $fresh->rejected_by);
        $this->assertNotNull($fresh->rejected_at);
        $this->assertDatabaseHas('ncda_business_directory_audit_logs', [
            'listing_id' => $listing->id,
            'action' => NcdaBusinessDirectoryAuditLog::ACTION_REJECTED,
            'actor_admin_id' => $admin->id,
        ]);
    }

    public function test_resubmit_flips_rejected_back_to_pending_clearing_reason(): void
    {
        $listing = NcdaBusinessListing::factory()->rejected()->create();

        app(ListingService::class)->resubmit($listing, ['business_name' => 'Updated Name'], []);

        $fresh = $listing->fresh();
        $this->assertSame(NcdaBusinessListing::STATUS_PENDING, $fresh->status);
        $this->assertSame('Updated Name', $fresh->business_name);
        $this->assertNull($fresh->reject_reason);
        $this->assertNull($fresh->rejected_at);
        $this->assertNull($fresh->rejected_by);
        $this->assertDatabaseHas('ncda_business_directory_audit_logs', [
            'listing_id' => $listing->id,
            'actor_user_id' => $listing->user_id,
            'action' => NcdaBusinessDirectoryAuditLog::ACTION_MEMBER_RESUBMITTED,
        ]);
    }

    public function test_resubmit_under_auto_approve_goes_straight_to_active(): void
    {
        AppSetting::updateValue('ncda_business_directory', [
            'value_json' => ['auto_approve' => true],
        ]);

        $listing = NcdaBusinessListing::factory()->rejected()->create();

        app(ListingService::class)->resubmit($listing, ['business_name' => 'Auto Approved'], []);

        $fresh = $listing->fresh();
        $this->assertSame(NcdaBusinessListing::STATUS_ACTIVE, $fresh->status);
        $this->assertNotNull($fresh->approved_at);
        $this->assertNull($fresh->reject_reason);
    }

    public function test_update_on_active_listing_stays_active_audit_member_edited(): void
    {
        $listing = NcdaBusinessListing::factory()->create(); // active by default

        app(ListingService::class)->update($listing, ['business_name' => 'Edited']);

        $fresh = $listing->fresh();
        $this->assertSame(NcdaBusinessListing::STATUS_ACTIVE, $fresh->status);
        $this->assertSame('Edited', $fresh->business_name);
        $this->assertDatabaseHas('ncda_business_directory_audit_logs', [
            'listing_id' => $listing->id,
            'actor_user_id' => $listing->user_id,
            'action' => NcdaBusinessDirectoryAuditLog::ACTION_MEMBER_EDITED,
        ]);
    }

    public function test_update_re_slugs_when_business_name_changes(): void
    {
        $listing = NcdaBusinessListing::factory()->create([
            'business_name' => 'Old Name',
        ]);

        app(ListingService::class)->update($listing, ['business_name' => 'Brand New Name']);

        $this->assertSame('brand-new-name', $listing->fresh()->slug);
    }

    public function test_create_by_admin_publishes_listing_as_active_with_admin_as_approver(): void
    {
        $owner = User::factory()->create();
        $admin = AdminUser::factory()->create();

        $listing = app(ListingService::class)->createByAdmin(
            $owner,
            $admin,
            $this->validAttrs(['business_name' => 'Admin Created Co']),
            [],
        );

        $this->assertSame(NcdaBusinessListing::STATUS_ACTIVE, $listing->status);
        $this->assertSame($owner->id, $listing->user_id);
        $this->assertSame($admin->id, $listing->approved_by);
        $this->assertNotNull($listing->approved_at);
        $this->assertNotNull($listing->submitted_at);

        $log = NcdaBusinessDirectoryAuditLog::query()
            ->where('listing_id', $listing->id)
            ->where('action', NcdaBusinessDirectoryAuditLog::ACTION_CREATED_BY_ADMIN)
            ->first();
        $this->assertNotNull($log, 'expected a created_by_admin audit log row');
        $this->assertSame($admin->id, $log->actor_admin_id);
        $this->assertSame(['owner_user_id' => $owner->id], $log->meta_json);
    }

    public function test_create_by_admin_forces_active_even_when_auto_approve_is_off(): void
    {
        AppSetting::updateValue('ncda_business_directory', [
            'value_json' => [
                'auto_approve' => false,
                'gps_enabled' => false,
                'public_enabled' => true,
                'location_required_depth' => 'district',
            ],
        ]);

        $owner = User::factory()->create();
        $admin = AdminUser::factory()->create();

        $listing = app(ListingService::class)->createByAdmin(
            $owner,
            $admin,
            $this->validAttrs(['business_name' => 'Auto Off Co']),
            [],
        );

        $this->assertSame(NcdaBusinessListing::STATUS_ACTIVE, $listing->status);
    }

    public function test_submit_persists_category_id(): void
    {
        $member = User::factory()->create(['is_member' => true]);
        $category = NcdaBusinessCategory::factory()->create();

        $listing = (new ListingService)->submit(
            $member,
            [
                'business_name' => 'Test Biz',
                'phone_primary' => '+9779800000040',
                'province_id' => Province::query()->value('id'),
                'district_id' => District::query()->value('id'),
                'local_level_id' => LocalLevel::query()->value('id'),
                'category_id' => $category->id,
            ],
        );

        $this->assertSame($category->id, $listing->category_id);
    }

    /**
     * Regression guard for the GPS-only relaxation (bug: SQLSTATE 23000
     * "Column 'province_id' cannot be null" at ListingService::submit). The
     * API FormRequest already allowed null location; the schema kept the three
     * columns NOT NULL, so a GPS-only INSERT validated then 500'd. This test
     * exercises the REAL INSERT (not just rules()): submitting with null
     * province/district/local_level + GPS coordinates must persist a pending
     * listing without throwing.
     */
    public function test_submit_persists_gps_only_listing_with_null_location(): void
    {
        $member = User::factory()->create();

        $listing = app(ListingService::class)->submit(
            $member,
            $this->validAttrs([
                'business_name' => 'GPS Only Pasal',
                'province_id' => null,
                'district_id' => null,
                'local_level_id' => null,
                'gps_lat' => '27.7172',
                'gps_lng' => '85.3240',
            ]),
            [],
        );

        $this->assertSame(NcdaBusinessListing::STATUS_PENDING, $listing->status);
        $this->assertNull($listing->province_id);
        $this->assertNull($listing->district_id);
        $this->assertNull($listing->local_level_id);
        $this->assertSame('27.7172000', (string) $listing->gps_lat);
        $this->assertSame('85.3240000', (string) $listing->gps_lng);

        // Confirm it really hit the DB with null location (not just the model).
        $this->assertDatabaseHas('ncda_business_listings', [
            'id' => $listing->id,
            'province_id' => null,
            'district_id' => null,
            'local_level_id' => null,
        ]);
    }

    /**
     * Schema-level guard: an NcdaBusinessListing must be insertable with null
     * location columns.
     */
    public function test_factory_creates_listing_with_null_location(): void
    {
        $listing = NcdaBusinessListing::factory()->create([
            'province_id' => null,
            'district_id' => null,
            'local_level_id' => null,
        ]);

        $this->assertNull($listing->fresh()->province_id);
        $this->assertNull($listing->fresh()->district_id);
        $this->assertNull($listing->fresh()->local_level_id);
    }

    /**
     * @return array<string, mixed>
     */
    private function validAttrs(array $overrides = []): array
    {
        return array_merge([
            'business_name' => 'Test Business',
            'phone_primary' => '+9779812345678',
            'province_id' => Province::query()->value('id'),
            'district_id' => District::query()->value('id'),
            'local_level_id' => LocalLevel::query()->value('id'),
        ], $overrides);
    }
}
