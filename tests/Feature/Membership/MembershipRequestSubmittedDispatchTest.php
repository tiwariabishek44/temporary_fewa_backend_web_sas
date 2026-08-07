<?php

namespace Tests\Feature\Membership;

use App\Events\MembershipRequestSubmitted;
use App\Models\AppSetting;
use App\Models\MembershipType;
use App\Models\Notification;
use App\Models\User;
use App\Services\Membership\MembershipApplicationService;
use App\Services\Membership\RegistrationService;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Both submission paths — the web registration wizard
 * (RegistrationService::completeProfile) and the mobile/API application
 * (MembershipApplicationService::createApplication) — must dispatch the
 * MembershipRequestSubmitted event so the applicant gets the "Application
 * received" acknowledgement (in-app + push).
 */
class MembershipRequestSubmittedDispatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Frictionless apply flow: no documents, no payment, manual approval —
        // so createApplication stays pending_review (not auto-approved).
        AppSetting::query()->updateOrCreate(['key' => 'membership.require_documents'], ['value_bool' => false]);
        AppSetting::query()->updateOrCreate(['key' => 'membership.requires_payment'], ['value_bool' => false]);
        AppSetting::query()->updateOrCreate(['key' => 'membership.requires_approval'], ['value_bool' => true]);
        Settings::flushCache();
    }

    private function freeType(): MembershipType
    {
        return MembershipType::factory()->create([
            'is_active' => true,
            'payment_mode' => 'free',
            'default_renewal_charge' => 0,
            'auto_approve' => false,
        ]);
    }

    public function test_complete_profile_dispatches_submitted_event(): void
    {
        Event::fake([MembershipRequestSubmitted::class]);

        $user = User::factory()->create(['is_member' => false]);
        $type = $this->freeType();

        app(RegistrationService::class)->completeProfile(
            user: $user,
            membershipTypeId: $type->id,
            fieldValues: [],
            documentData: [],
            acceptTerms: true,
            phone: '98'.fake()->unique()->numerify('########'),
        );

        Event::assertDispatched(
            MembershipRequestSubmitted::class,
            fn (MembershipRequestSubmitted $event) => $event->membershipRequest->user_id === $user->id
        );
    }

    public function test_create_application_dispatches_submitted_event(): void
    {
        Event::fake([MembershipRequestSubmitted::class]);

        $user = User::factory()->create(['is_member' => false]);
        $type = $this->freeType();

        app(MembershipApplicationService::class)->createApplication(
            user: $user,
            membershipTypeId: $type->id,
            fieldValues: [],
            documentData: [],
            acceptTerms: true,
            phone: '98'.fake()->unique()->numerify('########'),
        );

        Event::assertDispatched(
            MembershipRequestSubmitted::class,
            fn (MembershipRequestSubmitted $event) => $event->membershipRequest->user_id === $user->id
        );
    }

    public function test_complete_profile_creates_in_app_notification_end_to_end(): void
    {
        // No Event::fake — exercise the real listener (auto-discovered,
        // ShouldQueue but sync queue in tests) so the in-app Notification row
        // is actually written and surfaced to the applicant on web.
        $user = User::factory()->create(['is_member' => false]);
        $type = $this->freeType();

        app(RegistrationService::class)->completeProfile(
            user: $user,
            membershipTypeId: $type->id,
            fieldValues: [],
            documentData: [],
            acceptTerms: true,
            phone: '98'.fake()->unique()->numerify('########'),
        );

        $notification = Notification::query()
            ->where('type', 'membership_request_submitted')
            ->where('user_id', $user->id)
            ->first();

        $this->assertNotNull($notification, 'A membership_request_submitted notification must be created for the applicant.');
        $this->assertSame('/dashboard/profile', $notification->link);
    }
}
