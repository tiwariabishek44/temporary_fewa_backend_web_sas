<?php

namespace Tests\Feature\Admin\Medicines;

use App\Events\Medicines\CompanyClaimApproved;
use App\Events\Medicines\MedicineApproved;
use App\Events\Medicines\MedicineClaimApproved;
use App\Events\Medicines\MedicineClaimRevoked;
use App\Events\Medicines\MedicineRejected;
use App\Livewire\Admin\Medicines\ClaimsTable;
use App\Livewire\Admin\Medicines\SubmissionsQueue;
use App\Models\AdminUser;
use App\Models\Company;
use App\Models\CompanyClaim;
use App\Models\Medicine;
use App\Models\MedicineCatalogAuditLog;
use App\Models\MedicineClaim;
use App\Models\Permission;
use App\Support\Medicines\TradeRole;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Medicines\Market\MarketTestCase;

/**
 * Wave 4 — the two admin moderation surfaces (§8): Submissions and Claims.
 *
 * The point of this class is the SELF-GUARD. Route middleware admits any
 * `medicines.*` permission (a settings-only admin can reach /admin/medicines), so
 * these components cannot lean on the route, and MedicinesPage's clamp does not
 * run when a component is mounted from anywhere else. A past incident shipped six
 * components that assumed otherwise. Both must refuse on their own.
 */
class ModerationComponentsTest extends MarketTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([
            MedicineApproved::class,
            MedicineRejected::class,
            MedicineClaimApproved::class,
            MedicineClaimRevoked::class,
            CompanyClaimApproved::class,
        ]);
    }

    /**
     * An admin holding exactly the named permissions and nothing else.
     *
     * This repo's RBAC is NOT Spatie: `permissions` has no `guard_name`, and
     * permissions attach DIRECTLY to an AdminUser (roles are just bundles — the
     * "permissions-first" rule in CLAUDE.md). Same shape as the existing helper in
     * DefinitionTableTest.
     */
    private function adminWith(string ...$permissions): AdminUser
    {
        $admin = AdminUser::factory()->create();

        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $name],
                ['display_name' => ucfirst(str_replace('.', ' ', $name)), 'group' => 'medicines'],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        return $admin->fresh();
    }

    private function pendingBrand(string $name = 'Lukast'): Medicine
    {
        return Medicine::factory()->create([
            'name' => $name,
            'status' => Medicine::STATUS_PENDING,
            'source' => Medicine::SOURCE_MEMBER,
            'submitted_at' => now(),
        ]);
    }

    // -----------------------------------------------------------------
    // THE SELF-GUARD
    // -----------------------------------------------------------------

    /**
     * `medicines.manage` is CRUD on the catalog. It is NOT moderation — see
     * MedicinePermissionsSeeder, which defines them as separate permissions.
     * A catalog editor must not get the approve button by proxy.
     */
    #[Test]
    public function submissions_queue_aborts_403_for_an_admin_without_moderate(): void
    {
        $this->actingAs($this->adminWith('medicines.manage'), 'admin');

        Livewire::test(SubmissionsQueue::class)->assertStatus(403);
    }

    #[Test]
    public function claims_table_aborts_403_for_an_admin_without_moderate(): void
    {
        $this->actingAs($this->adminWith('medicines.manage'), 'admin');

        Livewire::test(ClaimsTable::class)->assertStatus(403);
    }

    #[Test]
    public function submissions_queue_aborts_403_for_an_admin_with_no_medicines_permissions(): void
    {
        $this->actingAs($this->adminWith(), 'admin');

        Livewire::test(SubmissionsQueue::class)->assertStatus(403);
    }

    #[Test]
    public function claims_table_aborts_403_for_an_admin_with_no_medicines_permissions(): void
    {
        $this->actingAs($this->adminWith(), 'admin');

        Livewire::test(ClaimsTable::class)->assertStatus(403);
    }

    #[Test]
    public function a_moderator_can_mount_both_components(): void
    {
        $this->actingAs($this->adminWith('medicines.moderate'), 'admin');

        Livewire::test(SubmissionsQueue::class)->assertStatus(200);
        Livewire::test(ClaimsTable::class)->assertStatus(200);
    }

    // -----------------------------------------------------------------
    // Submissions queue behaviour
    // -----------------------------------------------------------------

    #[Test]
    public function the_queue_lists_pending_member_brands_and_approving_publishes_one(): void
    {
        $this->actingAs($this->adminWith('medicines.moderate'), 'admin');

        $brand = $this->pendingBrand();

        Livewire::test(SubmissionsQueue::class)
            ->assertSee('Lukast')
            ->call('approveBrand', $brand->id)
            ->assertHasNoErrors();

        $this->assertSame(Medicine::STATUS_PUBLISHED, $brand->fresh()->status);

        // §6.4 — an audit row on EVERY transition. A status written without one is
        // a transition with no trail, which is how a moderation queue quietly
        // stops being one.
        $this->assertDatabaseHas('medicine_catalog_audit_logs', [
            'subject_type' => MedicineCatalogAuditLog::SUBJECT_MEDICINE,
            'subject_id' => $brand->id,
            'action' => MedicineCatalogAuditLog::ACTION_APPROVED,
            'actor_type' => MedicineCatalogAuditLog::ACTOR_ADMIN,
        ]);
    }

    /** A published brand is NOT in the queue — the queue is pending-only. */
    #[Test]
    public function the_queue_excludes_brands_that_are_not_pending(): void
    {
        $this->actingAs($this->adminWith('medicines.moderate'), 'admin');

        Medicine::factory()->create([
            'name' => 'AlreadyLive',
            'status' => Medicine::STATUS_PUBLISHED,
            'source' => Medicine::SOURCE_MEMBER,
        ]);

        Livewire::test(SubmissionsQueue::class)->assertDontSee('AlreadyLive');
    }

    #[Test]
    public function rejecting_a_brand_requires_a_reason(): void
    {
        $this->actingAs($this->adminWith('medicines.moderate'), 'admin');

        $brand = $this->pendingBrand();

        Livewire::test(SubmissionsQueue::class)
            ->call('startReject', $brand->id)
            ->set('rejectReason', '')
            ->call('rejectBrand', $brand->id)
            ->assertHasErrors('rejectReason');

        $this->assertSame(Medicine::STATUS_PENDING, $brand->fresh()->status, 'A reasonless reject must not change the status.');
    }

    #[Test]
    public function rejecting_a_brand_with_a_reason_records_it(): void
    {
        $this->actingAs($this->adminWith('medicines.moderate'), 'admin');

        $brand = $this->pendingBrand();

        Livewire::test(SubmissionsQueue::class)
            ->call('startReject', $brand->id)
            ->set('rejectReason', 'Strength is missing a unit.')
            ->call('rejectBrand', $brand->id)
            ->assertHasNoErrors();

        $fresh = $brand->fresh();
        $this->assertSame(Medicine::STATUS_REJECTED, $fresh->status);
        $this->assertSame('Strength is missing a unit.', $fresh->reject_reason);
    }

    /**
     * A stale tab must not be able to action a row another admin already cleared:
     * that would write a second audit row and re-notify the member.
     */
    #[Test]
    public function approving_an_already_approved_brand_is_a_no_op(): void
    {
        $this->actingAs($this->adminWith('medicines.moderate'), 'admin');

        $brand = Medicine::factory()->create([
            'status' => Medicine::STATUS_PUBLISHED,
            'source' => Medicine::SOURCE_MEMBER,
        ]);

        Livewire::test(SubmissionsQueue::class)->call('approveBrand', $brand->id);

        $this->assertSame(
            0,
            MedicineCatalogAuditLog::query()
                ->where('subject_type', MedicineCatalogAuditLog::SUBJECT_MEDICINE)
                ->where('subject_id', $brand->id)
                ->count(),
        );
    }

    /** §6.3 — company claims are the OTHER queue on the same screen. */
    #[Test]
    public function the_company_claims_queue_approves_a_claim_and_links_the_company(): void
    {
        $this->seedNcdaTradeRoles();
        $this->actingAs($this->adminWith('medicines.moderate'), 'admin');

        $business = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $company = Company::factory()->create();

        $claim = CompanyClaim::factory()->create([
            'company_id' => $company->id,
            'business_listing_id' => $business->id,
            'business_source' => $business->source,
            'status' => CompanyClaim::STATUS_PENDING,
            'submitted_at' => now(),
        ]);

        Livewire::test(SubmissionsQueue::class)
            ->call('setQueue', SubmissionsQueue::QUEUE_COMPANY_CLAIMS)
            ->call('approveClaim', $claim->id)
            ->assertHasNoErrors();

        $this->assertSame(CompanyClaim::STATUS_APPROVED, $claim->fresh()->status);

        // The identity link — BOTH halves. An id without a source names a row in
        // the wrong directory table.
        $company->refresh();
        $this->assertSame($business->id, (int) $company->business_listing_id);
        $this->assertSame('ncda_business_listings', $company->business_listing_source);
    }

    /** A client-supplied `$queue` must be clamped, not switched on blindly. */
    #[Test]
    public function an_unknown_queue_value_is_clamped(): void
    {
        $this->actingAs($this->adminWith('medicines.moderate'), 'admin');

        Livewire::test(SubmissionsQueue::class)
            ->set('queue', 'nonsense')
            ->assertSet('queue', SubmissionsQueue::QUEUE_BRANDS)
            ->assertStatus(200);
    }

    // -----------------------------------------------------------------
    // Claims table behaviour
    // -----------------------------------------------------------------

    #[Test]
    public function an_approved_claim_can_be_revoked_without_a_reason(): void
    {
        $this->seedNcdaTradeRoles();
        $this->actingAs($this->adminWith('medicines.moderate'), 'admin');

        $claim = MedicineClaim::factory()->create([
            'status' => MedicineClaim::STATUS_APPROVED,
            'approved_at' => now(),
        ]);

        Livewire::test(ClaimsTable::class)
            ->call('startAction', $claim->id, 'revoke')
            ->call('revoke', $claim->id)
            ->assertHasNoErrors();

        $this->assertSame(MedicineClaim::STATUS_REVOKED, $claim->fresh()->status);
    }

    /** Revoke is a transition OUT OF approved — a pending claim has no such edge. */
    #[Test]
    public function a_pending_claim_cannot_be_revoked(): void
    {
        $this->actingAs($this->adminWith('medicines.moderate'), 'admin');

        $claim = MedicineClaim::factory()->create(['status' => MedicineClaim::STATUS_PENDING]);

        Livewire::test(ClaimsTable::class)
            ->call('startAction', $claim->id, 'revoke')
            ->call('revoke', $claim->id);

        $this->assertSame(MedicineClaim::STATUS_PENDING, $claim->fresh()->status);
    }

    #[Test]
    public function the_claims_table_filters_by_status(): void
    {
        $this->actingAs($this->adminWith('medicines.moderate'), 'admin');

        MedicineClaim::factory()->create([
            'medicine_id' => Medicine::factory()->create(['name' => 'PendingBrand'])->id,
            'status' => MedicineClaim::STATUS_PENDING,
        ]);
        MedicineClaim::factory()->create([
            'medicine_id' => Medicine::factory()->create(['name' => 'ApprovedBrand'])->id,
            'status' => MedicineClaim::STATUS_APPROVED,
        ]);

        Livewire::test(ClaimsTable::class)
            ->set('status', MedicineClaim::STATUS_APPROVED)
            ->assertSee('ApprovedBrand')
            ->assertDontSee('PendingBrand');
    }

    #[Test]
    public function the_claims_table_searches_by_business_name(): void
    {
        $this->actingAs($this->adminWith('medicines.moderate'), 'admin');

        MedicineClaim::factory()->create([
            'business_name' => 'Magnus Pharma',
            'medicine_id' => Medicine::factory()->create(['name' => 'FindMe'])->id,
        ]);
        MedicineClaim::factory()->create([
            'business_name' => 'Other Traders',
            'medicine_id' => Medicine::factory()->create(['name' => 'HideMe'])->id,
        ]);

        Livewire::test(ClaimsTable::class)
            ->set('search', 'Magnus')
            ->assertSee('FindMe')
            ->assertDontSee('HideMe');
    }
}
