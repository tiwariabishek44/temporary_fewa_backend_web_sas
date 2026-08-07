<?php

namespace Tests\Feature\Livewire;

use App\Events\MembershipRequestStatusChanged;
use App\Livewire\Admin\Membership\RequestDetail;
use App\Models\AdminUser;
use App\Models\File;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\User;
use App\Services\Membership\MembershipDeprovisioningService;
use App\Services\Membership\MembershipOnboardingService;
use App\Services\Payments\InvoiceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AdminMembershipRequestDetailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_marking_payment_paid_updates_invoice_and_creates_override_payment(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $role = Role::query()->where('name', 'superadmin')->firstOrFail();
        $admin->roles()->attach($role);

        $user = User::factory()->create();
        $membershipType = MembershipType::factory()->create();

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'awaiting_payment',
            'payment_status' => 'pending',
            'awaiting_payment_at' => now(),
        ]);

        $paymentMethod = PaymentMethod::create([
            'code' => 'manual',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Manual',
            'name_ne' => null,
            'instructions_en' => null,
            'instructions_ne' => null,
            'is_active' => true,
            'is_default' => true,
            'sort_order' => 1,
            'config' => [],
        ]);

        /** @var InvoiceService $invoiceService */
        $invoiceService = app(InvoiceService::class);
        $invoiceService->issueForRequest(
            membershipRequest: $request->fresh(),
            paymentMethod: $paymentMethod,
            amountNpr: 1800.00,
            dueAt: now()->addDays(3),
            notes: null,
            memberId: null,
            membershipTermId: null,
            invoiceType: 'initial',
            issuedBy: $admin->id
        );

        Livewire::actingAs($admin, 'admin')
            ->test(RequestDetail::class, ['membershipRequest' => $request])
            ->set('status', 'approved')
            ->set('paymentStatus', 'paid')
            ->set('reviewNotes', 'Paid manually via bank deposit')
            ->call('save')
            ->assertHasNoErrors();

        $invoice = $request->invoices()->first()->fresh(['payments']);

        $this->assertEquals(Invoice::STATUS_PAID, $invoice->status);
        $this->assertCount(1, $invoice->payments);
        $this->assertEquals(Payment::METHOD_ADMIN_OVERRIDE, $invoice->payments->first()->method);
        $this->assertEquals(
            __('membership.admin.requests.manual_mark_note'),
            $invoice->manual_payment_note
        );

        $this->assertSame('paid', $request->fresh()->payment_status);
    }

    public function test_status_change_dispatches_membership_event(): void
    {
        Event::fake([MembershipRequestStatusChanged::class]);

        $admin = AdminUser::factory()->create(['is_active' => true]);
        $role = Role::query()->where('name', 'superadmin')->firstOrFail();
        $admin->roles()->attach($role);

        $user = User::factory()->create();
        $membershipType = MembershipType::factory()->create();

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'pending_review',
            'payment_status' => 'pending',
        ]);

        Livewire::actingAs($admin, 'admin')
            ->test(RequestDetail::class, ['membershipRequest' => $request])
            ->set('status', 'approved')
            ->set('paymentStatus', 'not_required')
            ->call('save')
            ->assertHasNoErrors();

        Event::assertDispatched(MembershipRequestStatusChanged::class, function ($event) use ($request) {
            return $event->membershipRequest->is($request->fresh())
                && $event->oldStatus === 'pending_review'
                && $event->newStatus === 'approved';
        });
    }

    public function test_request_detail_renders_payment_slip_when_present(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $role = Role::query()->where('name', 'superadmin')->firstOrFail();
        $admin->roles()->attach($role);

        $user = User::factory()->create();
        $membershipType = MembershipType::factory()->create();

        // An image slip re-filed into the payment_slip collection (as the importer does).
        $slip = File::factory()->create([
            'disk' => 'private',
            'scope' => 'private',
            'collection' => 'payment_slip',
            'path' => 'uploads/payment_slip/slip-abc123.png',
            'mime_type' => 'image/png',
        ]);

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'pending_review',
            'payment_status' => 'pending',
            'payment_slip_file_id' => $slip->id,
        ]);

        $rendered = Livewire::actingAs($admin, 'admin')
            ->test(RequestDetail::class, ['membershipRequest' => $request])
            ->assertSeeText(__('membership.request.payment_slip_heading'));

        // The signed files.private URL for the slip path must be present (preview + download).
        $html = $rendered->html();
        $this->assertStringContainsString('uploads/payment_slip/slip-abc123.png', $html);
        $this->assertStringContainsString('/files/private/', $html);
    }

    public function test_request_detail_renders_applicant_photo_when_user_has_one(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $role = Role::query()->where('name', 'superadmin')->firstOrFail();
        $admin->roles()->attach($role);

        $photo = File::factory()->create([
            'disk' => 'private',
            'scope' => 'private',
            'collection' => 'profile_photo',
            'path' => 'uploads/profile_photo/photo-xyz789.jpg',
            'mime_type' => 'image/jpeg',
        ]);

        $user = User::factory()->create(['profile_photo_file_id' => $photo->id]);
        $membershipType = MembershipType::factory()->create();

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'pending_review',
            'payment_status' => 'pending',
        ]);

        $rendered = Livewire::actingAs($admin, 'admin')
            ->test(RequestDetail::class, ['membershipRequest' => $request])
            ->assertSeeText(__('membership.request.applicant_photo_heading'));

        $html = $rendered->html();
        $this->assertStringContainsString('uploads/profile_photo/photo-xyz789.jpg', $html);
        $this->assertStringContainsString('/files/private/', $html);
    }

    public function test_request_detail_renders_when_document_type_is_missing(): void
    {
        // Regression: on LAK prod the document_types table is empty, yet some
        // requests carry MembershipRequestDocument rows pointing at long-gone
        // type ids. The detail page 500'd ("Attempt to read property name_en
        // on null") because the document-review blade dereferenced a null
        // documentType. The page must render regardless.
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $role = Role::query()->where('name', 'superadmin')->firstOrFail();
        $admin->roles()->attach($role);

        $user = User::factory()->create();
        $membershipType = MembershipType::factory()->create();

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'approved',
            'payment_status' => 'not_required',
        ]);

        // Orphaned document: document_type_id points at a type that does not
        // exist, so the documentType relation resolves to null. Production got
        // into this state via FK-bypassing inserts / schema drift, so we
        // reproduce it the same way (the local schema FK would otherwise block).
        \Illuminate\Support\Facades\Schema::disableForeignKeyConstraints();
        try {
            $request->documents()->create([
                'document_type_id' => 999999,
                'filepath' => 'uploads/membership_documents/orphan.jpg',
                'original_name' => 'orphan.jpg',
                'mime_type' => 'image/jpeg',
                'filesize' => 1024,
                'status' => 'pending',
            ]);
        } finally {
            \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();
        }

        Livewire::actingAs($admin, 'admin')
            ->test(RequestDetail::class, ['membershipRequest' => $request])
            ->assertOk()
            ->assertSeeText('orphan.jpg');
    }

    public function test_rejecting_a_request_voids_its_issued_invoice(): void
    {
        // Fix 3: rejecting a request must void its still-payable (issued/draft)
        // invoice so it can't be paid and eSewa verify can't force-approve it.
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $role = Role::query()->where('name', 'superadmin')->firstOrFail();
        $admin->roles()->attach($role);

        $user = User::factory()->create();
        $membershipType = MembershipType::factory()->create();

        $request = MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $membershipType->id,
            'status' => 'awaiting_payment',
            'payment_status' => 'pending',
            'awaiting_payment_at' => now(),
        ]);

        $paymentMethod = PaymentMethod::create([
            'code' => 'manual',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Manual',
            'name_ne' => null,
            'instructions_en' => null,
            'instructions_ne' => null,
            'is_active' => true,
            'is_default' => true,
            'sort_order' => 1,
            'config' => [],
        ]);

        $invoice = app(InvoiceService::class)->issueForRequest(
            membershipRequest: $request->fresh(),
            paymentMethod: $paymentMethod,
            amountNpr: 1500.00,
            dueAt: now()->addDays(7),
            issuedBy: $admin->id,
        );

        $this->assertSame(Invoice::STATUS_ISSUED, $invoice->fresh()->status);

        Livewire::actingAs($admin, 'admin')
            ->test(RequestDetail::class, ['membershipRequest' => $request->fresh()])
            ->set('status', 'rejected')
            ->set('paymentStatus', 'pending')
            ->call('save')
            ->assertHasNoErrors();

        $invoice->refresh();

        $this->assertSame(Invoice::STATUS_VOID, $invoice->status, 'Issued invoice must be voided on reject.');
        $this->assertNotNull($invoice->voided_at);
        $this->assertSame(
            __('membership.admin.requests.rejected_invoice_void_reason'),
            $invoice->voided_reason
        );
    }

    public function test_stale_approve_after_reject_does_not_onboard(): void
    {
        // Fix 4: race-safe transition. A component that loaded while the request
        // was awaiting_payment must NOT be able to approve+onboard it after
        // another admin has already rejected it — the optimistic (locked)
        // status check makes the stale approve a no-op.
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $role = Role::query()->where('name', 'superadmin')->firstOrFail();
        $admin->roles()->attach($role);

        $membershipType = MembershipType::factory()->create([
            'period_months' => 12,
            'default_renewal_charge' => 0,
        ]);

        $request = MembershipRequest::factory()->create([
            'membership_type_id' => $membershipType->id,
            'status' => 'awaiting_payment',
            'payment_status' => 'pending',
            'awaiting_payment_at' => now(),
        ]);

        // Boot the component while the request still reads awaiting_payment.
        $component = Livewire::actingAs($admin, 'admin')
            ->test(RequestDetail::class, ['membershipRequest' => $request])
            ->instance();

        // Another admin rejects the request out-of-band after this page loaded.
        MembershipRequest::whereKey($request->id)->update([
            'status' => 'rejected',
            'status_changed_at' => now(),
        ]);

        // This admin's stale approve must lose the optimistic transition.
        $component->status = 'approved';
        $component->paymentStatus = 'not_required';
        $component->save(
            app(MembershipOnboardingService::class),
            app(InvoiceService::class),
            app(MembershipDeprovisioningService::class),
        );

        // The row stays rejected and the losing transition onboarded nobody.
        $this->assertSame('rejected', $request->fresh()->status);
        $this->assertDatabaseMissing('members', ['user_id' => $request->user_id]);
        $this->assertArrayHasKey(
            'status',
            $component->getErrorBag()->messages(),
            'A stale transition must surface a status error, not silently win.'
        );
    }

    public function test_rejecting_an_onboarded_request_deprovisions_the_member(): void
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $role = Role::query()->where('name', 'superadmin')->firstOrFail();
        $admin->roles()->attach($role);

        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '71',
            'period_months' => 12,
            'default_renewal_charge' => 0,
        ]);

        $request = MembershipRequest::factory()->create([
            'membership_type_id' => $membershipType->id,
            'status' => 'approved',
            'payment_status' => 'not_required',
        ]);

        // Onboard via the same choke point production uses, so the test
        // starts from the realistic "active member with a live term" shape.
        app(MembershipOnboardingService::class)->handle($request->fresh(), $admin);

        $user = User::query()->findOrFail($request->user_id);
        $member = Member::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertTrue($member->is_active);
        $this->assertTrue($user->fresh()->is_member);
        $this->assertFalse(
            $user->fresh()->canApplyForMembership(),
            'Sanity: an active member is blocked from re-applying.'
        );

        // Admin flips the (already-approved) request to rejected via the
        // status dropdown — the only path that exists today for reject.
        Livewire::actingAs($admin, 'admin')
            ->test(RequestDetail::class, ['membershipRequest' => $request->fresh()])
            ->set('status', 'rejected')
            ->set('paymentStatus', 'not_required')
            ->call('save')
            ->assertHasNoErrors();

        $member->refresh();
        $user->refresh();

        $this->assertFalse($member->is_active, 'Member must be deactivated on reject.');
        $this->assertFalse($user->is_member, 'User.is_member must be cleared on reject.');
        $this->assertNull($user->membership_application_status, 'Application status must be cleared.');
        $this->assertSame(
            'cancelled',
            $member->memberships()->latest('id')->value('status'),
            'Active term must be cancelled on reject.'
        );
        $this->assertTrue(
            $user->canApplyForMembership(),
            'User must be able to re-apply once deprovisioned.'
        );
    }
}
