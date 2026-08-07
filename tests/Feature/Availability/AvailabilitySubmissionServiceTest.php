<?php

namespace Tests\Feature\Availability;

use App\Events\Availability\AvailabilitySubmitted;
use App\Models\AvailabilityAuditLog;
use App\Models\AvailabilityNetwork;
use App\Models\AvailabilityNetworkField;
use App\Models\AvailabilitySubmission;
use App\Models\User;
use App\Services\Availability\AvailabilitySubmissionService;
use App\Services\Availability\Exceptions\OwnerNotEligibleException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AvailabilitySubmissionServiceTest extends TestCase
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
     * Seed an approved business_listings row for the given user. FK-constrained
     * columns (user_id, district_id) need real rows to exist first — mirrors
     * BusinessSourceResolverTest::test_generic_source_finds_active_listing_and_maps_fields.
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

    public function test_first_submit_creates_a_pending_row_snapshotted_from_the_listing(): void
    {
        $network = $this->makePublishedNetwork();
        $owner = User::factory()->create();
        $this->seedActiveListing($owner, 7);

        $submission = (new AvailabilitySubmissionService)->submitForOwner(
            $network,
            $owner->id,
            true,
            ['stock_note_en' => 'Two vials', 'unknown_key' => 'dropped'],
        );

        $this->assertInstanceOf(AvailabilitySubmission::class, $submission);
        $submission->refresh(); // reflect DB defaults (is_published) + confirm persistence
        $this->assertSame('pending', $submission->status);
        $this->assertFalse($submission->is_published);
        $this->assertNull($submission->is_available);
        $this->assertNull($submission->custom_fields);
        $this->assertSame('City Pharmacy', $submission->business_name);
        $this->assertSame(7, $submission->district_id);
        $this->assertSame($owner->id, $submission->user_id);
        $this->assertNotNull($submission->submitted_at);

        $this->assertSame([
            'is_available' => true,
            'custom_fields' => ['stock_note_en' => 'Two vials'],
        ], $submission->pending);

        $this->assertDatabaseCount('availability_submissions', 1);

        $audit = AvailabilityAuditLog::query()->where('submission_id', $submission->id)->first();
        $this->assertNotNull($audit);
        $this->assertSame('submit', $audit->action);
        $this->assertSame('member', $audit->actor_type);
        $this->assertSame($owner->id, $audit->actor_id);
    }

    public function test_second_submit_updates_the_same_row_and_logs_an_edit(): void
    {
        $network = $this->makePublishedNetwork();
        $owner = User::factory()->create();
        $this->seedActiveListing($owner, 7);

        $service = new AvailabilitySubmissionService;

        $first = $service->submitForOwner($network, $owner->id, true, ['stock_note_en' => 'Two vials']);
        $second = $service->submitForOwner($network, $owner->id, false, ['stock_note_en' => 'Out of stock']);

        $this->assertSame($first->id, $second->id);
        $this->assertDatabaseCount('availability_submissions', 1);

        $this->assertSame([
            'is_available' => false,
            'custom_fields' => ['stock_note_en' => 'Out of stock'],
        ], $second->fresh()->pending);

        $this->assertSame(2, AvailabilityAuditLog::query()->where('submission_id', $first->id)->count());
        $lastAction = AvailabilityAuditLog::query()
            ->where('submission_id', $first->id)
            ->orderByDesc('id')
            ->value('action');
        $this->assertSame('edit', $lastAction);
    }

    public function test_submission_dispatches_availability_submitted_event(): void
    {
        Event::fake([AvailabilitySubmitted::class]);

        $network = $this->makePublishedNetwork();
        $owner = User::factory()->create();
        $this->seedActiveListing($owner, 7);

        $submission = (new AvailabilitySubmissionService)->submitForOwner(
            $network,
            $owner->id,
            true,
            ['stock_note_en' => 'Two vials'],
        );

        Event::assertDispatched(
            AvailabilitySubmitted::class,
            fn (AvailabilitySubmitted $event) => $event->submission->id === $submission->id,
        );
    }

    public function test_owner_without_an_active_listing_is_not_eligible(): void
    {
        $network = $this->makePublishedNetwork();
        $owner = User::factory()->create();
        // No business_listings row for this owner at all.

        $this->expectException(OwnerNotEligibleException::class);

        (new AvailabilitySubmissionService)->submitForOwner($network, $owner->id, true, []);
    }

    public function test_draft_network_rejects_submission(): void
    {
        $network = AvailabilityNetwork::factory()->create([
            'status' => 'draft',
            'business_source' => 'business_listings',
        ]);
        $owner = User::factory()->create();
        $this->seedActiveListing($owner, 7);

        $this->expectException(OwnerNotEligibleException::class);
        $this->expectExceptionMessage('network not accepting submissions');

        (new AvailabilitySubmissionService)->submitForOwner($network, $owner->id, true, []);
    }
}
