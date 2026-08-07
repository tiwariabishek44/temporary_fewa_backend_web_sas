<?php

namespace Tests\Feature\Availability;

use App\Events\Availability\AvailabilityApproved;
use App\Events\Availability\AvailabilityRejected;
use App\Events\Availability\AvailabilitySubmitted;
use App\Listeners\NotifyAdminsOnAvailabilitySubmitted;
use App\Listeners\NotifyOwnerOnAvailabilityApproved;
use App\Listeners\NotifyOwnerOnAvailabilityRejected;
use App\Models\AvailabilityNetwork;
use App\Models\AvailabilitySubmission;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Mockery;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AvailabilityNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function makeSubmission(?User $owner = null): AvailabilitySubmission
    {
        $owner ??= User::factory()->create();
        $network = AvailabilityNetwork::factory()->create();

        return AvailabilitySubmission::factory()->create([
            'network_id' => $network->id,
            'user_id' => $owner->id,
            'business_name' => 'City Pharmacy',
            'status' => 'pending',
        ]);
    }

    public function test_approved_notifies_owner_with_in_app_and_push_channels(): void
    {
        $spy = Mockery::spy(NotificationDispatcher::class);
        $this->app->instance(NotificationDispatcher::class, $spy);

        $owner = User::factory()->create();
        $submission = $this->makeSubmission($owner);

        (new NotifyOwnerOnAvailabilityApproved($spy))->handle(new AvailabilityApproved($submission));

        $spy->shouldHaveReceived('dispatch')->once()->withArgs(
            fn (array $payload) => $payload['user_id'] === $owner->id
                && $payload['type'] === 'availability_approved'
                && $payload['link'] === '/you/availability'
                && ($payload['channel_mask'] & NotificationDispatcher::CHANNEL_PUSH)
                && ($payload['channel_mask'] & NotificationDispatcher::CHANNEL_IN_APP)
        );
    }

    public function test_approved_skips_dispatch_when_submission_has_no_owner(): void
    {
        $spy = Mockery::spy(NotificationDispatcher::class);
        $this->app->instance(NotificationDispatcher::class, $spy);

        $submission = $this->makeSubmission();
        $submission->forceFill(['user_id' => null]);

        (new NotifyOwnerOnAvailabilityApproved($spy))->handle(new AvailabilityApproved($submission));

        $spy->shouldNotHaveReceived('dispatch');
    }

    public function test_rejected_notifies_owner_with_reason_in_body(): void
    {
        $spy = Mockery::spy(NotificationDispatcher::class);
        $this->app->instance(NotificationDispatcher::class, $spy);

        $owner = User::factory()->create();
        $submission = $this->makeSubmission($owner);

        (new NotifyOwnerOnAvailabilityRejected($spy))->handle(
            new AvailabilityRejected($submission, 'Photo missing')
        );

        $spy->shouldHaveReceived('dispatch')->once()->withArgs(
            fn (array $payload) => $payload['user_id'] === $owner->id
                && $payload['type'] === 'availability_rejected'
                && str_contains($payload['body_en'], 'Photo missing')
                && $payload['link'] === '/you/availability'
                && ($payload['channel_mask'] & NotificationDispatcher::CHANNEL_PUSH)
        );
    }

    public function test_submitted_notifies_admins_via_targeted_recipients(): void
    {
        $spy = Mockery::spy(NotificationDispatcher::class);
        $this->app->instance(NotificationDispatcher::class, $spy);

        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        $submission = $this->makeSubmission();

        (new NotifyAdminsOnAvailabilitySubmitted($spy))->handle(new AvailabilitySubmitted($submission));

        $spy->shouldHaveReceived('dispatch')->once()->withArgs(
            fn (array $payload) => $payload['type'] === 'availability_submission_pending'
                && in_array($admin->id, $payload['target_user_ids'] ?? [], true)
                && ($payload['audience_filters']['include_admins'] ?? false) === true
                && str_contains($payload['link'], 'admin/availability/networks/'.$submission->network_id.'/submissions')
        );
    }

    public function test_submitted_skips_dispatch_when_no_admins_exist(): void
    {
        $spy = Mockery::spy(NotificationDispatcher::class);
        $this->app->instance(NotificationDispatcher::class, $spy);

        $submission = $this->makeSubmission();

        (new NotifyAdminsOnAvailabilitySubmitted($spy))->handle(new AvailabilitySubmitted($submission));

        $spy->shouldNotHaveReceived('dispatch');
    }
}
