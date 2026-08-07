<?php

namespace Tests\Unit\Services\Admin;

use App\Models\AppSetting;
use App\Models\Member;
use App\Models\Notification;
use App\Models\SmsBatch;
use App\Models\User;
use App\Services\Admin\AdminDashboardService;
use App\Support\Settings\Settings;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AdminDashboardServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Settings::all() memoizes in the array cache driver, which is NOT
        // rolled back between tests — flush so module state never leaks.
        Settings::flushCache();
    }

    private function enableModule(string $key, bool $on = true): void
    {
        AppSetting::query()->updateOrCreate(['key' => "modules.{$key}"], ['value_bool' => $on]);
        Settings::flushCache();
    }

    public function test_it_returns_expected_keys(): void
    {
        $data = (new AdminDashboardService)->data();

        foreach ([
            'dashboardError', 'totalMembers', 'totalUsers', 'membershipRequests',
            'boardMembers', 'supportTickets', 'membersAddedThisMonth',
            'usersRegisteredThisMonth', 'membershipGrowth', 'recentMembers',
            'recentNotices', 'recentTickets', 'paymentsEnabled', 'thisYearInvoices',
            'thisYearPayments', 'lastYearInvoices', 'lastYearPayments',
            'invoiceMonthly', 'paymentMonthly', 'commChannels', 'projectsEnabled',
        ] as $key) {
            $this->assertArrayHasKey($key, $data, "missing dashboard key: {$key}");
        }

        $this->assertFalse($data['dashboardError']);
        $this->assertIsArray($data['membershipGrowth']);
        $this->assertCount(12, $data['membershipGrowth'], 'membership growth must span 12 months');
    }

    public function test_it_returns_real_member_and_user_counts_not_fakes(): void
    {
        Member::factory()->count(3)->create();   // each spins up its own User
        User::factory()->count(2)->create();     // 2 extra non-member users

        $data = (new AdminDashboardService)->data();

        $this->assertSame(3, $data['totalMembers']);
        $this->assertSame(User::count(), $data['totalUsers']);
        $this->assertSame(3, $data['membersAddedThisMonth']);
        $this->assertGreaterThanOrEqual(5, $data['totalUsers']);
    }

    public function test_payment_metrics_are_gated_by_the_payments_module(): void
    {
        // config default_install for payments is false → disabled out of the box.
        $data = (new AdminDashboardService)->data();

        $this->assertFalse($data['paymentsEnabled']);
        $this->assertSame(0, $data['thisYearInvoices']);
        $this->assertSame(0, $data['thisYearPayments']);
        $this->assertSame([], $data['invoiceMonthly']);
        $this->assertSame([], $data['paymentMonthly']);

        $this->enableModule('payments');
        $data = (new AdminDashboardService)->data();

        $this->assertTrue($data['paymentsEnabled']);
        $this->assertCount(12, $data['invoiceMonthly']);
        $this->assertCount(12, $data['paymentMonthly']);
    }

    public function test_communication_channels_respect_installed_modules(): void
    {
        Notification::factory()->count(4)->create();
        SmsBatch::factory()->create(['sent_count' => 10]);

        // Defaults: chats=on, admin_mailbox=on, bulk_sms=off.
        $data = (new AdminDashboardService)->data();
        $keys = collect($data['commChannels'])->pluck('key');

        $this->assertTrue($keys->contains('notifications'), 'notifications is a core channel and must always show');
        $this->assertTrue($keys->contains('chat'), 'chats module is enabled by default');
        $this->assertFalse($keys->contains('sms'), 'bulk_sms is disabled by default — hide the SMS channel');

        $notifications = collect($data['commChannels'])->firstWhere('key', 'notifications');
        $this->assertSame(4, $notifications['count'], 'notifications channel must reflect real count');

        // Turn SMS on → the channel appears with the real sent total.
        $this->enableModule('bulk_sms');
        $data = (new AdminDashboardService)->data();
        $sms = collect($data['commChannels'])->firstWhere('key', 'sms');

        $this->assertNotNull($sms, 'enabling bulk_sms must surface the SMS channel');
        $this->assertSame(10, $sms['count']);
    }
}
