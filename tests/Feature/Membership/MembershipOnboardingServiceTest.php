<?php

namespace Tests\Feature\Membership;

use App\Events\MembershipActivated;
use App\Models\AdminUser;
use App\Models\DocumentType;
use App\Models\Member;
use App\Models\MemberDocument;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipRequestDocument;
use App\Models\MembershipType;
use App\Services\Membership\MembershipOnboardingService;
use Database\Seeders\DocumentTypeSeeder;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MembershipOnboardingServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_member_and_membership_for_approved_paid_request(): void
    {
        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '11',
            'period_months' => 12,
            'default_renewal_charge' => 2500,
        ]);

        /** @var MembershipRequest $request */
        $request = MembershipRequest::factory()->create([
            'membership_type_id' => $membershipType->id,
            'status' => 'approved',
            'payment_status' => 'paid',
        ]);

        $admin = AdminUser::factory()->create();

        /** @var MembershipOnboardingService $service */
        $service = app(MembershipOnboardingService::class);

        $membership = $service->handle($request->fresh(), $admin);

        $this->assertInstanceOf(Membership::class, $membership);

        /** @var Member $member */
        $member = $membership->member->fresh();

        $this->assertNotNull($member);
        $this->assertSame($membershipType->id, $member->membership_type_id);
        $this->assertTrue($member->is_active);
        $this->assertNotNull($member->member_code, 'Member code should be issued after activation.');

        $this->assertTrue($member->user->fresh()->is_member);
        $this->assertEquals('active', $membership->status);
        $this->assertNotNull($membership->term_end);
        $this->assertNotNull($membership->grace_expires_at);

        // Idempotency check - re-running should not create duplicate memberships.
        $again = $service->handle($request->fresh(), $admin);

        $this->assertEquals($membership->id, optional($again)->id);
        $this->assertSame(1, $member->memberships()->count());
    }

    public function test_it_migrates_approved_application_documents_to_member_documents(): void
    {
        $this->seed([DocumentTypeSeeder::class]);

        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '33',
            'period_months' => 12,
        ]);

        $documentType = DocumentType::query()->firstOrFail();
        $admin = AdminUser::factory()->create();

        /** @var MembershipRequest $request */
        $request = MembershipRequest::factory()->create([
            'membership_type_id' => $membershipType->id,
            'status' => 'approved',
            'payment_status' => 'paid',
        ]);

        MembershipRequestDocument::query()->create([
            'membership_request_id' => $request->id,
            'document_type_id' => $documentType->id,
            'filepath' => 'membership_requests/'.$request->id.'/citizenship.pdf',
            'original_name' => 'citizenship.pdf',
            'mime_type' => 'application/pdf',
            'filesize' => 2048,
            'status' => 'approved',
            'verified_by' => $admin->id,
            'verified_at' => now(),
        ]);

        /** @var MembershipOnboardingService $service */
        $service = app(MembershipOnboardingService::class);

        $membership = $service->handle($request->fresh(), $admin);

        // Approved application document is carried over with its status intact.
        $this->assertDatabaseHas('member_documents', [
            'membership_id' => $membership->id,
            'document_type_id' => $documentType->id,
            'status' => 'approved',
            'reviewed_by' => $admin->id,
        ]);

        // A File record is registered pointing at the original private path.
        $this->assertDatabaseHas('files', [
            'path' => 'membership_requests/'.$request->id.'/citizenship.pdf',
            'scope' => 'private',
            'collection' => 'membership-documents',
        ]);

        // Idempotent: re-running onboarding does not duplicate the document.
        $service->handle($request->fresh(), $admin);

        $this->assertSame(
            1,
            MemberDocument::query()->where('membership_id', $membership->id)->count()
        );
    }

    public function test_it_ignores_requests_without_approval_or_payment(): void
    {
        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '22',
        ]);

        $request = MembershipRequest::factory()->create([
            'membership_type_id' => $membershipType->id,
            'status' => 'pending_review',
            'payment_status' => 'pending',
        ]);

        $service = app(MembershipOnboardingService::class);

        $this->assertNull($service->handle($request->fresh(), AdminUser::factory()->create()));

        $this->assertDatabaseMissing('members', [
            'user_id' => $request->user_id,
        ]);

        $this->assertDatabaseCount('memberships', 0);
    }

    public function test_it_dispatches_membership_activated_event_on_new_activation(): void
    {
        Event::fake([MembershipActivated::class]);

        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '44',
            'period_months' => 12,
            'default_renewal_charge' => 0,
        ]);

        $request = MembershipRequest::factory()->create([
            'membership_type_id' => $membershipType->id,
            'status' => 'approved',
            'payment_status' => 'not_required',
        ]);

        $service = app(MembershipOnboardingService::class);
        $membership = $service->handle($request->fresh(), AdminUser::factory()->create());

        $this->assertInstanceOf(Membership::class, $membership);

        Event::assertDispatched(
            MembershipActivated::class,
            fn (MembershipActivated $event) => $event->membership->id === $membership->id
                && $event->wasReactivated === false
        );
    }

    public function test_it_does_not_dispatch_event_when_returning_already_active_term(): void
    {
        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '55',
            'period_months' => 12,
            'default_renewal_charge' => 0,
        ]);

        $request = MembershipRequest::factory()->create([
            'membership_type_id' => $membershipType->id,
            'status' => 'approved',
            'payment_status' => 'not_required',
        ]);

        $service = app(MembershipOnboardingService::class);
        $service->handle($request->fresh(), AdminUser::factory()->create());

        // Re-run after the term is already active; no new event should fire.
        Event::fake([MembershipActivated::class]);

        $again = $service->handle($request->fresh(), AdminUser::factory()->create());

        $this->assertInstanceOf(Membership::class, $again);
        $this->assertSame('active', $again->status);

        Event::assertNotDispatched(MembershipActivated::class);
    }

    public function test_it_does_not_dispatch_event_when_onboarding_is_skipped(): void
    {
        Event::fake([MembershipActivated::class]);

        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '66',
        ]);

        $request = MembershipRequest::factory()->create([
            'membership_type_id' => $membershipType->id,
            'status' => 'pending_review',
            'payment_status' => 'pending',
        ]);

        $service = app(MembershipOnboardingService::class);
        $this->assertNull($service->handle($request->fresh(), AdminUser::factory()->create()));

        Event::assertNotDispatched(MembershipActivated::class);
    }

    public function test_end_to_end_activation_writes_in_app_notification_for_user(): void
    {
        // QA reproduction: free auto-approved membership flow.
        // Verifies that the event → listener → NotificationDispatcher chain
        // actually writes a notification row that the mobile app will show.
        config(['queue.default' => 'sync']);

        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '99',
            'period_months' => 0,
            'is_lifetime' => true,
            'default_renewal_charge' => 0,
        ]);

        $request = MembershipRequest::factory()->create([
            'membership_type_id' => $membershipType->id,
            'status' => 'approved',
            'payment_status' => 'not_required',
        ]);

        $service = app(MembershipOnboardingService::class);
        $membership = $service->handle($request->fresh(), AdminUser::factory()->create());

        $this->assertNotNull($membership);

        $this->assertDatabaseHas('notifications', [
            'type' => 'membership_activated',
            'user_id' => $request->user_id,
        ]);

        $this->assertDatabaseHas('notification_recipients', [
            'user_id' => $request->user_id,
        ]);
    }
}
