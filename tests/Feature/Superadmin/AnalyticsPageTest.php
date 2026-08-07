<?php

namespace Tests\Feature\Superadmin;

use App\Livewire\Superadmin\Analytics\AnalyticsPage;
use App\Models\SuperadminUser;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class AnalyticsPageTest extends TestCase
{
    use RefreshDatabase;

    protected $connectionsToTransact = ['mysql', 'central'];

    protected function setUp(): void
    {
        parent::setUp();

        $hosts = config('tenancy.central_domains', []);
        \URL::defaults(['centraldomain' => $hosts[0] ?? 'localhost']);

        $admin = SuperadminUser::create([
            'name' => 'Test Superadmin',
            'email' => 'super@test.local',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);
        Auth::guard('superadmin')->login($admin);
    }

    public function test_default_tab_is_overview(): void
    {
        Livewire::test(AnalyticsPage::class)
            ->assertSet('activeTab', 'overview');
    }

    public function test_switch_tab_updates_active_tab(): void
    {
        Livewire::test(AnalyticsPage::class)
            ->call('switchTab', 'usage')
            ->assertSet('activeTab', 'usage')
            ->call('switchTab', 'growth')
            ->assertSet('activeTab', 'growth')
            ->call('switchTab', 'tenants')
            ->assertSet('activeTab', 'tenants')
            ->call('switchTab', 'overview')
            ->assertSet('activeTab', 'overview');
    }

    public function test_default_range_is_30(): void
    {
        Livewire::test(AnalyticsPage::class)
            ->assertSet('rangeDays', 30);
    }

    public function test_set_range_accepts_valid_buckets(): void
    {
        $component = Livewire::test(AnalyticsPage::class);

        foreach ([7, 30, 90, 180, 365] as $days) {
            $component->call('setRange', $days)->assertSet('rangeDays', $days);
        }
    }

    public function test_set_range_rejects_invalid_value_and_resets_to_30(): void
    {
        Livewire::test(AnalyticsPage::class)
            ->call('setRange', 7)
            ->assertSet('rangeDays', 7)
            ->call('setRange', 99999)
            ->assertSet('rangeDays', 30);
    }

    public function test_set_range_rejects_zero_and_negative_values(): void
    {
        Livewire::test(AnalyticsPage::class)
            ->call('setRange', 90)
            ->assertSet('rangeDays', 90)
            ->call('setRange', 0)
            ->assertSet('rangeDays', 30)
            ->call('setRange', -10)
            ->assertSet('rangeDays', 30);
    }

    public function test_growth_series_length_matches_range(): void
    {
        $component = Livewire::test(AnalyticsPage::class);

        $component->call('setRange', 7);
        $rows = $component->instance()->growthSeries;
        $this->assertCount(7, $rows);

        $component->call('setRange', 90);
        $rows = $component->instance()->growthSeries;
        $this->assertCount(90, $rows);

        $component->call('setRange', 365);
        $rows = $component->instance()->growthSeries;
        $this->assertCount(365, $rows);
    }

    public function test_overview_renders_zeros_with_no_tenants(): void
    {
        $component = Livewire::test(AnalyticsPage::class);
        $overview = $component->instance()->overview;

        $this->assertSame(0, $overview['tenant_total']);
        $this->assertSame(0, $overview['tenant_active']);
        $this->assertSame(0, $overview['tenant_trial']);
        $this->assertSame(0, $overview['tenant_suspended']);
        $this->assertSame(0.0, $overview['mrr']);
        $this->assertSame(0.0, $overview['arr']);
        $this->assertSame(0.0, $overview['revenue_paid']);
        $this->assertSame(0, $overview['overdue_count']);
    }

    public function test_overview_aggregates_tenants_and_mrr(): void
    {
        // Plan: monthly 2500, yearly 24000
        $planId = DB::connection('central')->table('plans')->insertGetId([
            'name' => 'Test Plan',
            'slug' => 'test-plan',
            'price_monthly' => 2500,
            'price_yearly' => 24000,
            'currency' => 'NPR',
            'included_modules' => json_encode(['membership']),
            'is_active' => true,
            'is_public' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // 2 active tenants on monthly, 1 trial on yearly, 1 suspended
        $statuses = [
            ['acme1', 'active', 'monthly'],
            ['acme2', 'active', 'monthly'],
            ['acme3', 'trial', 'yearly'],
            ['acme4', 'suspended', 'monthly'],
        ];

        foreach ($statuses as [$id, $status, $cycle]) {
            DB::connection('central')->table('tenants')->insert([
                'id' => $id,
                'name' => ucfirst($id),
                'slug' => $id,
                'status' => $status,
                'admin_email' => $id . '@example.com',
                'admin_name' => 'Admin',
                'data' => json_encode([]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::connection('central')->table('tenant_subscriptions')->insert([
                'tenant_id' => $id,
                'plan_id' => $planId,
                'status' => $status === 'suspended' ? 'past_due' : ($status === 'trial' ? 'trial' : 'active'),
                'billing_cycle' => $cycle,
                'current_period_start' => now()->startOfMonth()->toDateString(),
                'current_period_end' => now()->endOfMonth()->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $overview = Livewire::test(AnalyticsPage::class)->instance()->overview;

        $this->assertSame(4, $overview['tenant_total']);
        $this->assertSame(2, $overview['tenant_active']);
        $this->assertSame(1, $overview['tenant_trial']);
        $this->assertSame(1, $overview['tenant_suspended']);
        // MRR = 2 active monthly (2500 each) + 1 trial yearly (24000/12) = 5000 + 2000 = 7000
        $this->assertSame(7000.0, $overview['mrr']);
        $this->assertSame(7000.0 * 12, $overview['arr']);
    }

    public function test_growth_series_counts_signup_requests_and_tenants(): void
    {
        DB::connection('central')->table('signup_requests')->insert([
            [
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'organization_name' => 'Acme',
                'admin_name' => 'Admin',
                'admin_email' => 'a@example.com',
                'chosen_subdomain' => 'acme',
                'verification_token' => str_repeat('a', 64),
                'status' => 'pending_verification',
                'expires_at' => now()->addDay(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'organization_name' => 'Beta',
                'admin_name' => 'Admin',
                'admin_email' => 'b@example.com',
                'chosen_subdomain' => 'beta',
                'verification_token' => str_repeat('b', 64),
                'status' => 'verified',
                'expires_at' => now()->addDay(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        DB::connection('central')->table('tenants')->insert([
            'id' => 'beta',
            'name' => 'Beta',
            'slug' => 'beta',
            'status' => 'active',
            'admin_email' => 'beta@example.com',
            'admin_name' => 'Admin',
            'data' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $component = Livewire::test(AnalyticsPage::class)->call('setRange', 7);
        $rows = $component->instance()->growthSeries;

        $today = now()->toDateString();
        $todayRow = collect($rows)->firstWhere('date', $today);

        $this->assertNotNull($todayRow);
        $this->assertSame(2, $todayRow['signup_requests']);
        $this->assertSame(1, $todayRow['tenants_created']);
    }
}
