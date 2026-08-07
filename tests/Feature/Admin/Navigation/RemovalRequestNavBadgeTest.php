<?php

namespace Tests\Feature\Admin\Navigation;

use App\Models\RemovalRequest;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The admin "Removal requests" nav link carries a pending-count badge. This is
 * the durable, mail-independent signal that a new request needs attention
 * (production runs MAIL_MAILER=log, so the email heads-up is unreliable).
 *
 * The badge value is computed inline in layouts/dashboard.blade.php as
 * `RemovalRequest::where('status', STATUS_PENDING)->count()`. The full-page
 * HTTP render (`GET /admin`) does not resolve a tenant context in this test
 * harness (it 404s — same limitation hit by AdminSidebarTest), so we assert the
 * exact count expression the blade evaluates rather than scraping the markup.
 */
class RemovalRequestNavBadgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_count_reflects_only_pending_requests(): void
    {
        // 2 pending + 1 completed + 1 rejected → badge count must be exactly 2.
        RemovalRequest::create(['type' => 'account', 'name' => 'A', 'phone' => '9811110001', 'reason' => 'x']);
        RemovalRequest::create(['type' => 'data', 'name' => 'B', 'phone' => '9811110002', 'reason' => 'y']);
        RemovalRequest::create(['type' => 'account', 'name' => 'C', 'phone' => '9811110003', 'reason' => 'z', 'status' => RemovalRequest::STATUS_COMPLETED]);
        RemovalRequest::create(['type' => 'data', 'name' => 'D', 'phone' => '9811110004', 'reason' => 'w', 'status' => RemovalRequest::STATUS_REJECTED]);

        $badgeCount = RemovalRequest::query()
            ->where('status', RemovalRequest::STATUS_PENDING)
            ->count();

        $this->assertSame(2, $badgeCount);
    }

    public function test_pending_count_is_zero_when_nothing_pending(): void
    {
        RemovalRequest::create(['type' => 'account', 'name' => 'C', 'phone' => '9811110005', 'reason' => 'z', 'status' => RemovalRequest::STATUS_REJECTED]);

        $badgeCount = RemovalRequest::query()
            ->where('status', RemovalRequest::STATUS_PENDING)
            ->count();

        $this->assertSame(0, $badgeCount);
    }
}
