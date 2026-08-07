<?php

namespace Tests\Feature\Api\V1\Availability;

use App\Models\AppSetting;
use App\Models\AvailabilityNetwork;
use App\Models\AvailabilityNetworkField;
use App\Models\AvailabilitySubmission;
use App\Models\User;
use App\Services\Availability\AvailabilitySubmissionService;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Covers Phase 2 Task 7: the mobile/owner API counterpart to the
 * "/you/availability" Livewire panel — list joinable published networks +
 * submit/edit availability, both gated behind `auth:sanctum` +
 * `module:availability_networks`.
 */
class MyAvailabilityApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Pre-existing test infra (see MyBusinessListingApiTest): tenant API
        // routes are domain-restricted via PreventAccessFromCentralDomains +
        // InitializeTenancyByDomainOrSubdomain and the test host (`localhost`)
        // is in `tenancy.central_domains`. Skip the tenancy guards so route +
        // controller logic can run in isolation.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        // Enable the availability_networks module via the app_settings mirror
        // that CheckModuleEnabled reads (Settings::isModuleEnabled). Required
        // because the module's config default_install=false and there's no
        // tenant context in this test (tenancy middleware is skipped above),
        // so the gate fails closed without this row — same recipe as
        // MyBusinessListingFieldsPersistenceTest.
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.availability_networks'],
            ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null],
        );

        // Flush the tenant-scoped Settings cache so each test re-reads the
        // module-enable state fresh from the AppSetting it just wrote. Without
        // this, the cached enabledModules() map leaks across tests and the
        // module gate 403s every test after the first (see reference_settings_api).
        Settings::flushCache();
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
     * columns (user_id, district_id) need real rows first — mirrors
     * AvailabilitySubmissionServiceTest::seedActiveListing /
     * NetworksPanelTest::seedActiveListing.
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

    public function test_index_lists_a_joinable_network_with_not_submitted_status(): void
    {
        $network = $this->makePublishedNetwork();
        $user = User::factory()->create();
        $this->seedActiveListing($user);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/availability');

        $response->assertOk()
            ->assertJsonPath('data.items.0.network.id', $network->id)
            ->assertJsonPath('data.items.0.network.slug', $network->slug)
            ->assertJsonPath('data.items.0.status.status', 'none')
            ->assertJsonPath('data.items.0.status.available', null)
            ->assertJsonPath('data.items.0.fields.0.key', 'stock_note_en')
            ->assertJsonPath('data.items.0.fields.0.required', true);
    }

    public function test_index_omits_networks_without_an_approved_listing(): void
    {
        $this->makePublishedNetwork();
        $user = User::factory()->create();
        // No business_listings row for this user — not eligible for this source.

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/availability');

        $response->assertOk()->assertJsonCount(0, 'data.items');
    }

    public function test_index_reflects_pending_status_after_a_submission(): void
    {
        $network = $this->makePublishedNetwork();
        $user = User::factory()->create();
        $this->seedActiveListing($user);
        (new AvailabilitySubmissionService)->submitForOwner($network, $user->id, true, ['stock_note_en' => 'In stock']);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/availability');

        $response->assertOk()
            ->assertJsonPath('data.items.0.status.status', 'pending')
            ->assertJsonPath('data.items.0.status.available', true)
            ->assertJsonPath('data.items.0.status.custom_fields.stock_note_en', 'In stock');
    }

    public function test_store_creates_a_pending_submission(): void
    {
        $network = $this->makePublishedNetwork('stock_note_en');
        $user = User::factory()->create();
        $this->seedActiveListing($user);

        $response = $this->actingAs($user, 'sanctum')->postJson(
            '/api/v1/me/availability/'.$network->slug,
            ['available' => true, 'custom_fields' => ['stock_note_en' => 'Two vials']],
        );

        $response->assertOk()
            ->assertJsonPath('data.submission.status', 'pending')
            ->assertJsonPath('data.submission.available', true)
            ->assertJsonPath('data.submission.custom_fields.stock_note_en', 'Two vials');

        $submission = AvailabilitySubmission::query()->where('network_id', $network->id)->first();
        $this->assertNotNull($submission);
        $submission->refresh();
        $this->assertSame('pending', $submission->status);
        $this->assertSame([
            'is_available' => true,
            'custom_fields' => ['stock_note_en' => 'Two vials'],
        ], $submission->pending);
    }

    public function test_store_missing_required_field_returns_422(): void
    {
        $network = $this->makePublishedNetwork('stock_note_en');
        $user = User::factory()->create();
        $this->seedActiveListing($user);

        $response = $this->actingAs($user, 'sanctum')->postJson(
            '/api/v1/me/availability/'.$network->slug,
            ['available' => true],
        );

        $response->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('custom_fields.stock_note_en', $response->json('error.details') ?? []);
        $this->assertDatabaseCount('availability_submissions', 0);
    }

    public function test_store_without_approved_listing_returns_403(): void
    {
        $network = $this->makePublishedNetwork('stock_note_en', required: false);
        $user = User::factory()->create();
        // No listing seeded for this user — not eligible.

        $response = $this->actingAs($user, 'sanctum')->postJson(
            '/api/v1/me/availability/'.$network->slug,
            ['available' => true, 'custom_fields' => []],
        );

        $response->assertStatus(403)->assertJsonPath('error.code', 'OWNER_NOT_ELIGIBLE');
        $this->assertDatabaseCount('availability_submissions', 0);
    }

    public function test_unauthenticated_user_cannot_access_endpoints(): void
    {
        $network = $this->makePublishedNetwork('stock_note_en', required: false);

        $this->getJson('/api/v1/me/availability')->assertUnauthorized();
        $this->postJson('/api/v1/me/availability/'.$network->slug, ['available' => true])->assertUnauthorized();
    }
}
