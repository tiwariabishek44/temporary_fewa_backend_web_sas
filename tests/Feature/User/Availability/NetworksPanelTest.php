<?php

namespace Tests\Feature\User\Availability;

use App\Livewire\User\Availability\NetworksPanel;
use App\Models\AdminUser;
use App\Models\AvailabilityNetwork;
use App\Models\AvailabilityNetworkField;
use App\Models\AvailabilitySubmission;
use App\Models\User;
use App\Services\Availability\AvailabilitySubmissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Covers Phase 2 Tasks 5 + 6: the owner-facing "/you/availability" Livewire
 * panel (list joinable networks + status) and its submit/update modal.
 */
class NetworksPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    private function makePublishedNetwork(string $fieldKey = 'stock_note_en', bool $required = true): AvailabilityNetwork
    {
        $network = AvailabilityNetwork::factory()->create([
            'status' => 'published',
            'business_source' => 'business_listings',
        ]);

        AvailabilityNetworkField::factory()->create([
            'network_id' => $network->id,
            'key' => $fieldKey,
            'type' => 'text',
            'is_required' => $required,
            'sort_order' => 10,
        ]);

        return $network->fresh();
    }

    /**
     * Seed an approved business_listings row for the given user. FK-constrained
     * columns (user_id, district_id) need real rows to exist first — mirrors
     * AvailabilitySubmissionServiceTest::seedActiveListing.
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

    // ---- Task 5: list + status --------------------------------------------

    public function test_unauthenticated_access_is_blocked(): void
    {
        Livewire::test(NetworksPanel::class)->assertStatus(401);
    }

    public function test_lists_a_joinable_network_with_not_submitted_status(): void
    {
        $network = $this->makePublishedNetwork();
        $user = User::factory()->create();
        $this->seedActiveListing($user);
        $this->actingAs($user, 'web');

        Livewire::test(NetworksPanel::class)
            ->assertSee($network->title_en)
            ->assertSee(__('availability.owner_status_none'));
    }

    public function test_shows_pending_status_after_a_submission(): void
    {
        $network = $this->makePublishedNetwork();
        $user = User::factory()->create();
        $this->seedActiveListing($user);
        (new AvailabilitySubmissionService)->submitForOwner($network, $user->id, true, ['stock_note_en' => 'In stock']);
        $this->actingAs($user, 'web');

        Livewire::test(NetworksPanel::class)
            ->assertSee($network->title_en)
            ->assertSee(__('availability.owner_status_pending'));
    }

    public function test_network_without_an_approved_listing_is_not_listed(): void
    {
        $network = $this->makePublishedNetwork();
        $user = User::factory()->create();
        // No business_listings row for this user — not eligible for this source.
        $this->actingAs($user, 'web');

        Livewire::test(NetworksPanel::class)->assertDontSee($network->title_en);
    }

    // ---- Task 6: submit / update modal -------------------------------------

    public function test_submit_creates_a_pending_submission(): void
    {
        $network = $this->makePublishedNetwork('stock_note_en');
        $user = User::factory()->create();
        $this->seedActiveListing($user);
        $this->actingAs($user, 'web');

        Livewire::test(NetworksPanel::class)
            ->call('openForm', $network->id)
            ->set('available', true)
            ->set('custom_fields.stock_note_en', 'Two vials')
            ->call('submit')
            ->assertHasNoErrors();

        $submission = AvailabilitySubmission::query()->where('network_id', $network->id)->first();
        $this->assertNotNull($submission);
        $this->assertSame('pending', $submission->status);
        $this->assertSame([
            'is_available' => true,
            'custom_fields' => ['stock_note_en' => 'Two vials'],
        ], $submission->pending);
    }

    public function test_submit_without_required_field_fails_validation_and_does_not_write(): void
    {
        $network = $this->makePublishedNetwork('stock_note_en');
        $user = User::factory()->create();
        $this->seedActiveListing($user);
        $this->actingAs($user, 'web');

        Livewire::test(NetworksPanel::class)
            ->call('openForm', $network->id)
            ->set('available', true)
            ->call('submit')
            ->assertHasErrors('custom_fields.stock_note_en');

        $this->assertDatabaseCount('availability_submissions', 0);
    }

    public function test_editing_an_approved_submission_creates_a_new_pending_while_published_stays(): void
    {
        $network = $this->makePublishedNetwork('stock_note_en');
        $user = User::factory()->create();
        $this->seedActiveListing($user);

        $submission = (new AvailabilitySubmissionService)->submitForOwner(
            $network,
            $user->id,
            true,
            ['stock_note_en' => 'Two vials'],
        );
        $admin = AdminUser::factory()->create();
        (new AvailabilitySubmissionService)->approve($submission->fresh(), $admin);

        $this->actingAs($user, 'web');

        Livewire::test(NetworksPanel::class)
            ->call('openForm', $network->id)
            ->set('available', false)
            ->set('custom_fields.stock_note_en', 'Out of stock')
            ->call('submit')
            ->assertHasNoErrors();

        $submission->refresh();
        $this->assertSame('pending', $submission->status);
        $this->assertTrue($submission->is_available); // published value untouched
        $this->assertSame(['stock_note_en' => 'Two vials'], $submission->custom_fields);
        $this->assertSame([
            'is_available' => false,
            'custom_fields' => ['stock_note_en' => 'Out of stock'],
        ], $submission->pending);
    }

    public function test_owner_without_approved_listing_cannot_open_or_submit(): void
    {
        $network = $this->makePublishedNetwork('stock_note_en');
        $user = User::factory()->create();
        // No listing seeded for this user — not eligible.
        $this->actingAs($user, 'web');

        Livewire::test(NetworksPanel::class)
            ->call('openForm', $network->id)
            ->assertSet('showForm', false);

        $this->assertDatabaseCount('availability_submissions', 0);
    }
}
