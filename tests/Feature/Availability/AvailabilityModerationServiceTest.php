<?php

namespace Tests\Feature\Availability;

use App\Events\Availability\AvailabilityApproved;
use App\Events\Availability\AvailabilityRejected;
use App\Models\AdminUser;
use App\Models\AvailabilityAuditLog;
use App\Models\AvailabilityNetwork;
use App\Models\AvailabilityNetworkField;
use App\Models\AvailabilitySubmission;
use App\Models\User;
use App\Services\Availability\AvailabilitySubmissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AvailabilityModerationServiceTest extends TestCase
{
    use RefreshDatabase;

    private function makePublishedNetwork(): AvailabilityNetwork
    {
        $network = AvailabilityNetwork::factory()->create([
            'status' => 'published',
            'business_source' => 'business_listings',
        ]);

        AvailabilityNetworkField::factory()->create([
            'network_id' => $network->id,
            'key' => 'stock_note_en',
            'type' => 'text',
            'is_required' => false,
            'sort_order' => 10,
        ]);

        return $network->fresh();
    }

    /**
     * Seed an approved business_listings row for the given user. Mirrors
     * AvailabilitySubmissionServiceTest::seedActiveListing so submitForOwner
     * (Task 2) can resolve an eligible owner to build a pending submission.
     */
    private function seedActiveListing(User $user, int $districtId = 7): int
    {
        if (! DB::table('provinces')->where('id', 1)->exists()) {
            DB::table('provinces')->insert([
                'id' => 1,
                'name' => json_encode(['en' => 'Test Province']),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (! DB::table('districts')->where('id', $districtId)->exists()) {
            DB::table('districts')->insert([
                'id' => $districtId,
                'province_id' => 1,
                'name' => json_encode(['en' => 'Test District']),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return DB::table('business_listings')->insertGetId([
            'user_id' => $user->id,
            'business_name' => 'City Pharmacy',
            'slug' => 'city-pharmacy-'.$user->id,
            'phone_primary' => '9800000000',
            'district_id' => $districtId,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Build a pending submission the way an owner would, via Task 2's
     * submitForOwner (rather than hand-rolling a row), so moderation tests
     * exercise the real two-version invariant end to end.
     */
    private function makePendingSubmission(
        AvailabilityNetwork $network,
        ?User $owner = null,
        bool $available = true,
        string $note = 'Two vials',
    ): AvailabilitySubmission {
        $owner ??= User::factory()->create();
        $this->seedActiveListing($owner, 7);

        return (new AvailabilitySubmissionService)->submitForOwner(
            $network,
            $owner->id,
            $available,
            ['stock_note_en' => $note],
        );
    }

    public function test_approve_promotes_pending_into_published_columns(): void
    {
        $network = $this->makePublishedNetwork();
        $submission = $this->makePendingSubmission($network, available: true, note: 'Two vials');
        $admin = AdminUser::factory()->create();

        $result = (new AvailabilitySubmissionService)->approve($submission, $admin);

        $this->assertSame($submission->id, $result->id);
        $result->refresh();

        $this->assertSame('approved', $result->status);
        $this->assertTrue($result->is_published);
        $this->assertTrue($result->is_available);
        $this->assertSame(['stock_note_en' => 'Two vials'], $result->custom_fields);
        $this->assertNull($result->pending);
        $this->assertSame($admin->id, $result->approved_by);
        $this->assertNotNull($result->approved_at);
        $this->assertNull($result->rejected_at);
        $this->assertNull($result->rejected_by);
        $this->assertNull($result->reject_reason);

        $audit = AvailabilityAuditLog::query()
            ->where('submission_id', $result->id)
            ->where('action', AvailabilityAuditLog::ACTION_APPROVE)
            ->first();
        $this->assertNotNull($audit);
        $this->assertSame(AvailabilityAuditLog::ACTOR_ADMIN, $audit->actor_type);
        $this->assertSame($admin->id, $audit->actor_id);
    }

    public function test_edit_after_approve_keeps_published_value_until_reapproved(): void
    {
        $network = $this->makePublishedNetwork();
        $owner = User::factory()->create();
        $submission = $this->makePendingSubmission($network, $owner, available: true, note: 'Two vials');
        $admin = AdminUser::factory()->create();

        $service = new AvailabilitySubmissionService;
        $approved = $service->approve($submission, $admin)->refresh();

        $this->assertTrue($approved->is_available);
        $this->assertSame(['stock_note_en' => 'Two vials'], $approved->custom_fields);

        // Owner edits again with different values — per the two-version
        // design this must only touch `pending`, leaving published as-is.
        $edited = $service->submitForOwner(
            $network,
            $owner->id,
            false,
            ['stock_note_en' => 'Out of stock'],
        )->refresh();

        $this->assertSame($submission->id, $edited->id);
        $this->assertSame('pending', $edited->status);
        $this->assertTrue($edited->is_available); // published unchanged
        $this->assertSame(['stock_note_en' => 'Two vials'], $edited->custom_fields); // published unchanged
        $this->assertSame([
            'is_available' => false,
            'custom_fields' => ['stock_note_en' => 'Out of stock'],
        ], $edited->pending);

        // Re-approving promotes the new pending values.
        $reapproved = $service->approve($edited, $admin)->refresh();

        $this->assertSame('approved', $reapproved->status);
        $this->assertFalse($reapproved->is_available);
        $this->assertSame(['stock_note_en' => 'Out of stock'], $reapproved->custom_fields);
        $this->assertNull($reapproved->pending);
    }

    public function test_reject_sets_reason_and_leaves_published_and_pending_untouched(): void
    {
        $network = $this->makePublishedNetwork();
        $submission = $this->makePendingSubmission($network, available: true, note: 'Two vials');
        $admin = AdminUser::factory()->create();

        $submission->refresh(); // capture originals from DB state (DB defaults reflected)
        $originalPending = $submission->pending;
        $originalAvailable = $submission->is_available;
        $originalCustomFields = $submission->custom_fields;
        $originalPublished = $submission->is_published;

        $result = (new AvailabilitySubmissionService)->reject($submission, $admin, 'Photo missing');
        $result->refresh();

        $this->assertSame('rejected', $result->status);
        $this->assertSame('Photo missing', $result->reject_reason);
        $this->assertSame($admin->id, $result->rejected_by);
        $this->assertNotNull($result->rejected_at);

        // Published columns and pending are untouched by rejection.
        $this->assertSame($originalAvailable, $result->is_available);
        $this->assertSame($originalCustomFields, $result->custom_fields);
        $this->assertSame($originalPublished, $result->is_published);
        $this->assertSame($originalPending, $result->pending);

        $audit = AvailabilityAuditLog::query()
            ->where('submission_id', $result->id)
            ->where('action', AvailabilityAuditLog::ACTION_REJECT)
            ->first();
        $this->assertNotNull($audit);
        $this->assertSame(AvailabilityAuditLog::ACTOR_ADMIN, $audit->actor_type);
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame(['reason' => 'Photo missing'], $audit->meta);
    }

    public function test_approve_dispatches_availability_approved_event(): void
    {
        Event::fake([AvailabilityApproved::class]);

        $network = $this->makePublishedNetwork();
        $submission = $this->makePendingSubmission($network);
        $admin = AdminUser::factory()->create();

        $result = (new AvailabilitySubmissionService)->approve($submission, $admin);

        Event::assertDispatched(
            AvailabilityApproved::class,
            fn (AvailabilityApproved $event) => $event->submission->id === $result->id,
        );
    }

    public function test_reject_dispatches_availability_rejected_event(): void
    {
        Event::fake([AvailabilityRejected::class]);

        $network = $this->makePublishedNetwork();
        $submission = $this->makePendingSubmission($network);
        $admin = AdminUser::factory()->create();

        $result = (new AvailabilitySubmissionService)->reject($submission, $admin, 'Needs more info');

        Event::assertDispatched(
            AvailabilityRejected::class,
            fn (AvailabilityRejected $event) => $event->submission->id === $result->id
                && $event->reason === 'Needs more info',
        );
    }
}
