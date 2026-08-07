<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\AppSetting;
use App\Models\BoardMember;
use App\Models\Domain;
use App\Models\Loan;
use App\Models\LoanRepaymentFrequency;
use App\Models\Member;
use App\Models\Poll;
use App\Models\PollOption;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Modules\ModuleRegistry;
use App\Support\Settings\Settings;
use Database\Seeders\ModuleSectorSeeder;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Uncapped page_size (audit fix #3).
 *
 * The four list endpoints below now clamp `?page_size=` to the house range
 * `max(5, min(page_size, 50))`, so a hostile/careless request can neither pull
 * an unbounded page nor request fewer than 5. The public Board endpoint is the
 * most important (unauthenticated).
 *
 * TENANCY: these endpoints live in routes/tenant-api.php and only resolve on a
 * request carrying a TENANT HOST. This test previously tried to sidestep that by
 * ->withoutMiddleware([InitializeTenancyByDomainOrSubdomain::class, ...]), which
 * is the WRONG class — routes/tenant.php attaches App\Http\Middleware\
 * InitializeTenancyByNestedHost, so the stock stancl middleware was never in the
 * pipeline and disabling it was a no-op. Every request 404'd and the clamp was
 * never exercised. Now it uses a real tenant + host-matching Domain like
 * RegisterPhoneNormalizationApiTest, so the real pipeline runs.
 *
 * Fixtures are created inside $tenant->run() ON PURPOSE — tenancy binds a
 * SEPARATE `tenant` PDO session for the request, while RefreshDatabase wraps the
 * test body's `mysql` session in an uncommitted transaction, so factory rows
 * would be invisible to the request (list endpoints would return 0 items and the
 * count assertions would be vacuous). See UpdatePasswordApiTest for the
 * rationale. Those writes COMMIT, so each test creates its own rows and the
 * count assertions are written to tolerate rows left by earlier tests.
 *
 * @group merge-gate
 *   Tenant-DB dependent — runs only against a provisioned test database at the
 *   merge gate (the local phpunit config points DB_* at an unreachable target).
 */
class PageSizeClampTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    private const HOST = 'pagesize.example.org';

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        ModuleRegistry::flush();

        $this->tenant = $this->createTestTenant('pagesize');

        Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => self::HOST,
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'active',
        ]);

        // Every endpoint below sits behind `module:<key>`, which delegates to
        // Settings::isModuleEnabled(). That composes TWO independent gates, and
        // BOTH must be satisfied or CheckModuleEnabled returns 403
        // module_unavailable before the clamp under test ever runs:
        //
        //  1. INSTALL state — app_settings `modules.<key>` (tenant DB). Seeded in
        //     the run() block below. board_members is included because
        //     /api/v1/board/members is gated on module:board_members; enabling
        //     only voting+loans left the public Board endpoint 403'ing.
        //  2. SECTOR gate — board_members/voting/loans are all
        //     default_install=false specialty modules, so isModuleEnabled() falls
        //     through to $tenant->sectorAllowsModule(), which reads the CENTRAL
        //     `module_sectors` pivot. CreatesTenant only runs SectorSeeder, so
        //     that pivot is empty and the gate denies everything regardless of
        //     install state. ModuleSectorSeeder populates it (mirrors
        //     tests/Feature/Tenant/AppStorePageTest's setUp convention).
        //
        // The seeder is instantiated directly rather than via $this->seed() so its
        // writes land inside this test's central-connection transaction — the same
        // reason CreatesTenant does it that way for SectorSeeder.
        (new ModuleSectorSeeder)->run();

        // Modules read via a boot-warmed process cache; enable + flush so the
        // gated endpoints don't 403. Inside run() so the settings land on the
        // tenant connection the request reads from.
        $this->tenant->run(function () {
            AppSetting::query()->updateOrCreate(['key' => 'modules.board_members'], ['value_bool' => true]);
            AppSetting::query()->updateOrCreate(['key' => 'modules.voting'], ['value_bool' => true]);
            AppSetting::query()->updateOrCreate(['key' => 'modules.loans'], ['value_bool' => true]);
            Settings::flushCache();
        });
    }

    private function url(string $path): string
    {
        return 'http://'.self::HOST.$path;
    }

    private function actingMember(string $email): Member
    {
        [$user, $member] = $this->tenant->run(function () use ($email) {
            $user = User::factory()->create(['email' => $email, 'is_member' => true, 'is_active' => true]);
            $member = Member::factory()->create(['user_id' => $user->id, 'is_active' => true]);

            return [$user, $member];
        });

        Sanctum::actingAs($user);

        return $member;
    }

    public function test_board_public_endpoint_clamps_page_size_and_emits_both_cursor_shapes(): void
    {
        $this->tenant->run(fn () => BoardMember::factory()->create([
            'is_active' => true,
            'publish_status' => 'published',
            'published_at' => now()->subDay(),
        ]));

        // Ceiling: 100000 -> 50.
        $this->getJson($this->url('/api/v1/board/members?page_size=100000'))
            ->assertOk()
            ->assertJsonPath('meta.page_size', 50)
            // Backward-compatible cursor meta (fix #2): both shapes present.
            ->assertJsonStructure([
                'data' => ['items'],
                'meta' => ['next_cursor', 'prev_cursor', 'cursors' => ['next', 'prev']],
            ]);

        // Floor: 1 -> 5.
        $this->getJson($this->url('/api/v1/board/members?page_size=1'))
            ->assertOk()
            ->assertJsonPath('meta.page_size', 5);

        // Default: absent -> 24.
        $this->getJson($this->url('/api/v1/board/members'))
            ->assertOk()
            ->assertJsonPath('meta.page_size', 24);
    }

    public function test_invoice_endpoint_clamps_page_size(): void
    {
        $this->actingMember('pagesize-invoice@example.com');

        // No invoices needed — perPage() reflects the clamped value regardless.
        $this->getJson($this->url('/api/v1/invoices?page_size=100000'))
            ->assertOk()
            ->assertJsonPath('meta.page_size', 50);
    }

    public function test_poll_endpoint_caps_returned_items_at_50(): void
    {
        $this->actingMember('pagesize-poll@example.com');

        // 51 broadcast (everyone-eligible) polls; a clamp to 50 means at most 50
        // come back on the first page. Without the clamp, page_size=100000 would
        // return all 51.
        $this->tenant->run(fn () => Poll::factory()->count(51)->create([
            'status' => Poll::STATUS_PUBLISHED,
            'audience_filters' => ['broadcast' => true],
            'published_at' => now()->subDay(),
        ])->each(fn (Poll $poll) => PollOption::factory()->count(2)->create(['poll_id' => $poll->id])));

        $this->getJson($this->url('/api/v1/polls?page_size=100000'))
            ->assertOk()
            ->assertJsonCount(50, 'data.items');
    }

    public function test_loan_endpoint_caps_returned_items_at_50(): void
    {
        $member = $this->actingMember('pagesize-loan@example.com');

        $this->tenant->run(function () use ($member) {
            $monthly = LoanRepaymentFrequency::firstOrCreate(
                ['interval_unit' => 'months', 'interval_count' => 1],
                ['name' => 'Monthly', 'is_active' => true, 'sort_order' => 10],
            );

            for ($i = 0; $i < 51; $i++) {
                Loan::create([
                    'member_id' => $member->id,
                    'user_id' => $member->user_id,
                    'principal_amount' => '50000.00',
                    'annual_interest_rate' => '12.0000',
                    'duration_months' => 10,
                    'loan_repayment_frequency_id' => $monthly->id,
                    'interval_unit' => 'months',
                    'interval_count' => 1,
                    'installment_amount' => '5279.10',
                    'total_interest_amount' => '2791.00',
                    'total_payable_amount' => '52791.00',
                    'total_paid_amount' => '0.00',
                    'outstanding_balance' => '52791.00',
                    'disbursement_date' => '2026-05-01',
                    'first_due_date' => '2026-06-01',
                    'status' => Loan::STATUS_ACTIVE,
                ]);
            }
        });

        $this->getJson($this->url('/api/v1/loans?page_size=100000'))
            ->assertOk()
            ->assertJsonCount(50, 'data.items');
    }
}
