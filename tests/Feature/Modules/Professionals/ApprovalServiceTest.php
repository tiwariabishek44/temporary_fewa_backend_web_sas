<?php

namespace Tests\Feature\Modules\Professionals;

use App\Models\AdminUser;
use App\Models\Professional;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Professionals\ProfessionalApprovalService;
use Mockery;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ApprovalServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_approve_flips_status_and_records_admin(): void
    {
        $admin = AdminUser::factory()->create();
        $user = \App\Models\User::factory()->create();
        $pro = Professional::factory()->create(['user_id' => $user->id]);

        $dispatcher = Mockery::mock(NotificationDispatcher::class);
        $dispatcher->shouldReceive('dispatch')->once();
        $this->app->instance(NotificationDispatcher::class, $dispatcher);

        app(ProfessionalApprovalService::class)->approve($pro, $admin);

        $pro->refresh();
        $this->assertSame(Professional::STATUS_APPROVED, $pro->status);
        $this->assertSame($admin->id, $pro->approved_by);
        $this->assertNotNull($pro->approved_at);
    }

    public function test_reject_sets_reason(): void
    {
        $admin = AdminUser::factory()->create();
        $user = \App\Models\User::factory()->create();
        $pro = Professional::factory()->create(['user_id' => $user->id]);

        $dispatcher = Mockery::mock(NotificationDispatcher::class);
        $dispatcher->shouldReceive('dispatch')->once();
        $this->app->instance(NotificationDispatcher::class, $dispatcher);

        app(ProfessionalApprovalService::class)->reject($pro, $admin, 'License unverified');

        $pro->refresh();
        $this->assertSame(Professional::STATUS_REJECTED, $pro->status);
        $this->assertSame('License unverified', $pro->rejection_reason);
    }
}
