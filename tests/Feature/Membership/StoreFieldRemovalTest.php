<?php

namespace Tests\Feature\Membership;

use App\Http\Requests\Api\V1\Me\UpdateProfileRequest;
use App\Livewire\Admin\Invoices\InvoiceTable;
use App\Livewire\Admin\Membership\RequestTable;
use App\Models\AdminUser;
use App\Models\District;
use App\Models\IdCardTemplate;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Province;
use App\Models\RegistrationField;
use App\Models\User;
use App\Services\Admin\LocationAnalyticsService;
use App\Services\IdCards\IssueService;
use App\Services\Members\MemberDirectoryService;
use App\Services\Membership\RegistrationService;
use App\Services\PublicSite\MembersDirectory;
use App\Services\Registration\RegistrationFieldService;
use Database\Seeders\PaymentMethodSeeder;
use Database\Seeders\RegistrationFieldSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Regression net for the removal of the legacy "store" fields
 * (`users.user_name/user_address/user_lat/user_lng` and the same four on
 * `membership_requests`).
 *
 * Each test pins something the drop could break SILENTLY or fleet-wide.
 *
 * NOTE ON THE APPROACH: these drive the SERVICES and Livewire components rather
 * than `getJson('/api/v1/...')`. Tenant API/web routes 404 in this harness
 * regardless of this change (no tenant host is bound — `MemberListTest` 404s on an
 * unmodified `main` too), so an HTTP status assertion here would prove nothing.
 * The services are also where the danger actually lives: the eager-load `select`s
 * and `orWhere(...)` search clauses that name a dropped column throw
 * "SQLSTATE[42S22] Unknown column" — a hard 500, not a null.
 */
class StoreFieldRemovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    // ── schema ──────────────────────────────────────────────────────────────

    public function test_the_store_columns_are_gone_and_their_backups_survive(): void
    {
        foreach (['users', 'membership_requests'] as $table) {
            foreach (['user_name', 'user_address', 'user_lat', 'user_lng'] as $column) {
                $this->assertFalse(
                    Schema::hasColumn($table, $column),
                    "{$table}.{$column} must be dropped"
                );
            }
        }

        // The backup tables are the recovery artefact — down() restores the column
        // DATA from them. They must never be dropped.
        foreach ([
            'user_store_fields_backup',
            'membership_request_store_fields_backup',
            'store_removal_idcard_backup',
            'store_removal_regfield_backup',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "{$table} must exist");
        }
    }

    // ── the 500 risk: every query that referenced a dropped column ──────────

    public function test_the_member_directory_still_builds_and_omits_the_dropped_keys(): void
    {
        [, $user] = $this->activeMember();
        $member = Member::query()->where('user_id', $user->id)->firstOrFail();

        $service = app(MemberDirectoryService::class);

        // list() eager-loads `user:id,name,...` — the select that would 500. Scope
        // assertions to OUR member (not global counts) so a suite-wide isolation
        // leak can't turn "the query runs" into a flaky count mismatch.
        $ids = fn (array $filters): array => collect($service->list($filters, 'en')->items())
            ->pluck('id')->all();

        $this->assertContains($member->id, $ids([]));

        // The SEARCH path used to `orWhere('user_name'|'user_address', 'like', …)`
        // against both `users` and `membership_requests`; the applicant is still
        // found by name, and a nonsense term matches nothing of ours.
        $this->assertContains($member->id, $ids(['q' => 'Sita']));
        $this->assertNotContains($member->id, $ids(['q' => 'zzz-no-such-member']));

        // directory() carries its own eager-load select — building it at all is
        // the 500 guard.
        $this->assertGreaterThanOrEqual(1, $service->directory('en')['total_members']);

        $payload = $service->transformMember($member, 'en');

        foreach (['user_name', 'user_address', 'user_lat', 'user_lng'] as $key) {
            $this->assertArrayNotHasKey($key, $payload, "the API payload must not expose {$key}");
        }
        $this->assertSame('Sita Rana', $payload['name']);
    }

    public function test_the_public_members_directory_still_builds(): void
    {
        $this->activeMember();

        // What the public /members page renders. Its eager-loads named
        // membership_requests.user_name / user_address explicitly.
        $groups = app(MembersDirectory::class)->fullDirectory('en')['membership_groups'];

        $this->assertNotEmpty($groups);
        $members = collect($groups)->flatMap(fn (array $g): iterable => $g['members']);
        $this->assertNotEmpty($members);

        foreach (['user_name', 'user_address'] as $key) {
            $this->assertArrayNotHasKey($key, $members->first());
        }

        $this->assertNotEmpty(app(MembersDirectory::class)->membershipGlance('en'));
    }

    public function test_the_admin_search_queries_still_run(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(PaymentMethodSeeder::class);

        [$type, $user] = $this->activeMember();
        $request = $this->approvedRequest($type, $user);

        $request->invoices()->create([
            'member_id' => null,
            'payment_method_id' => PaymentMethod::firstOrFail()->id,
            'amount_npr' => 1800,
            'status' => Invoice::STATUS_ISSUED,
            'invoice_type' => 'initial',
            'issued_at' => now(),
            'reference_no' => 'INV-2025-00010',
        ]);

        $admin = AdminUser::factory()->create(['is_active' => true]);
        $admin->permissions()->attach(Permission::query()->where('name', 'invoices.view')->value('id'));

        // Both used to filter on membership_requests.user_name. A dropped column in a
        // `where(...)` throws "Unknown column" — rendering these at all proves the
        // rewritten search SQL runs, and the applicant is still findable by name.
        Livewire::actingAs($admin, 'admin')
            ->test(RequestTable::class)
            ->set('search', 'Sita')
            ->assertOk()
            ->assertSee('Sita Rana');

        Livewire::actingAs($admin, 'admin')
            ->test(InvoiceTable::class)
            ->set('search', 'Sita')
            ->assertOk()
            ->assertSee('INV-2025-00010');
    }

    // ── the bug this removal actually fixes ─────────────────────────────────

    public function test_a_membership_application_no_longer_demands_a_store_name(): void
    {
        // The real blocker that stopped political-party and cooperative applicants
        // registering: RegistrationFieldService marks EVERY active field assigned to
        // the membership type as `required`, and the seeded manifest shipped
        // "Store/Business Name" + "Store Address" as active fields.
        (new RegistrationFieldSeeder)->run();

        $codes = RegistrationField::query()->where('is_active', true)->pluck('code');
        $this->assertNotContains('user_name', $codes);
        $this->assertNotContains('user_address', $codes);

        $type = MembershipType::factory()->create([
            'code_numeric' => '11',
            'default_renewal_charge' => 0,
            'auto_approve' => true,
        ]);

        $this->assertSame([], app(RegistrationFieldService::class)->validateFieldValues([], $type->id));

        $applicant = User::factory()->create(['is_member' => false]);

        $request = app(RegistrationService::class)->completeProfile(
            user: $applicant,
            membershipTypeId: $type->id,
            fieldValues: [],
            documentData: [],
            acceptTerms: true,
            phone: '9800000123',
        );

        $this->assertSame($applicant->id, $request->user_id);
        $this->assertSame('pending_review', $request->status);
    }

    public function test_the_profile_api_no_longer_accepts_the_dropped_fields(): void
    {
        // Mobile still PATCHes user_lat/user_lng (LocationPromptCubit). With the
        // rules gone, Laravel drops the unknown keys from validated() and the
        // controller never writes them — a 200, not a 422. Deliberately NOT a
        // `prohibited` rule, which WOULD 422 every shipped app.
        $rules = (new UpdateProfileRequest)->rules();

        foreach (['user_name', 'user_address', 'user_lat', 'user_lng'] as $key) {
            $this->assertArrayNotHasKey($key, $rules);
        }

        $this->assertArrayHasKey('name', $rules);
        $this->assertArrayHasKey('phone', $rules);
    }

    // ── must NOT regress: the district choropleth is lat/lng-independent ────

    public function test_the_district_choropleth_still_works(): void
    {
        // memberCoordinates() (the GPS pin layer) died with users.user_lat. The
        // choropleth joins members.district_id -> districts.code and never touched
        // lat/lng — it must keep working exactly as before.
        [, $user] = $this->activeMember();

        $province = Province::query()->create(['name_en' => 'Lumbini Province', 'name_ne' => 'लुम्बिनी']);
        $district = District::query()->create([
            'province_id' => $province->id,
            'name_en' => 'Rolpa',
            'name_ne' => 'रोल्पा',
            'code' => 'ROLPA',
            'is_active' => true,
        ]);

        Member::query()->where('user_id', $user->id)->update([
            'district_id' => $district->id,
            'province_id' => $province->id,
        ]);

        $service = app(LocationAnalyticsService::class);

        $this->assertSame(1, $service->memberCountsByDistrict()['ROLPA'] ?? null);
        $this->assertSame(1, $service->totalMembersWithLocation());
        $this->assertTrue(
            $service->districtAnalytics()->contains(
                fn ($row): bool => $row->code === 'ROLPA' && (int) $row->member_count === 1
            ),
            'the district choropleth must still count members'
        );

        $this->assertFalse(
            method_exists(LocationAnalyticsService::class, 'memberCoordinates'),
            'memberCoordinates() read users.user_lat/user_lng and must be gone'
        );
    }

    // ── Rolpali's printed ID card ───────────────────────────────────────────

    public function test_the_printed_card_temporary_address_slot_reads_the_custom_field(): void
    {
        // The अ.ठेगाना slot on institutional-portrait-v2 used to bind
        // `column:latestMembershipRequest.user_address`. That column is gone, and an
        // unresolvable `column:` path degrades to a BLANK token rather than erroring
        // — it would quietly start printing empty cards to real members. The slot now
        // binds `custom:temporary_address`; this proves it resolves real data.
        [$type, $user] = $this->activeMember();
        $member = Member::query()->where('user_id', $user->id)->firstOrFail();

        $field = RegistrationField::query()->create([
            'code' => 'temporary_address',
            'field_type' => 'text',
            'label_en' => 'Temporary Address',
            'label_ne' => 'अस्थायी ठेगाना',
            'is_active' => true,
            'order_index' => 10,
        ]);

        $request = $this->approvedRequest($type, $user, ['temporary_address' => 'Ward 5, Rolpa']);
        $request->fieldValues()->create([
            'registration_field_id' => $field->id,
            'value' => 'Ward 5, Rolpa',
        ]);

        $template = IdCardTemplate::query()->create([
            'name' => 'Institutional Portrait v2',
            'slug' => 'institutional-portrait-v2',
            'preset_key' => 'institutional-portrait-v2',
            'layout_key' => 'institutional-portrait-v2',
            'is_default' => true,
            'options_json' => [
                'fields' => [
                    ['token' => 'temporary_address', 'source' => 'custom:temporary_address', 'label_ne' => 'अ.ठेगाना'],
                ],
            ],
        ]);

        $this->assertSame('Ward 5, Rolpa', $this->applySlotMap($template, $member)['temporary_address']);
    }

    // ── helpers ─────────────────────────────────────────────────────────────

    /**
     * @return array{0: MembershipType, 1: User}
     */
    private function activeMember(): array
    {
        $type = MembershipType::factory()->create([
            'name_en' => 'Regular',
            'name_ne' => 'नियमित',
            'code_numeric' => '11',
            'order_index' => 1,
        ]);

        $user = User::factory()->create([
            'name' => 'Sita Rana',
            'is_member' => true,
            'is_active' => true,
        ]);

        Member::factory()
            ->for($user)
            ->for($type, 'membershipType')
            ->create([
                'member_code' => '110250001',
                'is_active' => true,
                'is_public' => true,
                'suspended_at' => null,
            ]);

        return [$type, $user];
    }

    /**
     * @param  array<string, mixed>  $customFieldValues
     */
    private function approvedRequest(MembershipType $type, User $user, array $customFieldValues = []): MembershipRequest
    {
        return $user->membershipRequests()->create([
            'membership_type_id' => $type->id,
            'name' => 'Sita Rana',
            'phone' => '9800000000',
            'email' => $user->email,
            'status' => 'approved',
            'payment_status' => 'paid',
            'submitted_at' => now(),
            'custom_field_values' => $customFieldValues,
        ]);
    }

    /**
     * Drive IssueService's private slot-map resolver exactly as card issuing does.
     *
     * @return array<string, mixed>
     */
    private function applySlotMap(IdCardTemplate $template, Member $member): array
    {
        $ref = new \ReflectionMethod(IssueService::class, 'applyFieldSlotMap');
        $ref->setAccessible(true);

        return $ref->invokeArgs(app(IssueService::class), [$template, [], 'member', $member->id]);
    }
}
