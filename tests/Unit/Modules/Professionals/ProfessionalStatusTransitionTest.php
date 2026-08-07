<?php

namespace Tests\Unit\Modules\Professionals;

use App\Models\AdminUser;
use App\Models\Notification;
use App\Models\Professional;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Professionals\ProfessionalApprovalService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Mockery;
use Tests\TestCase;

class ProfessionalStatusTransitionTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_to_approved_allowed(): void
    {
        $this->bindDispatcher();
        $user = User::factory()->create();
        $pro = Professional::factory()->create(['user_id' => $user->id]);
        app(ProfessionalApprovalService::class)->approve($pro, AdminUser::factory()->create());
        $this->assertSame(Professional::STATUS_APPROVED, $pro->fresh()->status);
    }

    public function test_pending_to_rejected_allowed(): void
    {
        $this->bindDispatcher();
        $user = User::factory()->create();
        $pro = Professional::factory()->create(['user_id' => $user->id]);
        app(ProfessionalApprovalService::class)->reject($pro, AdminUser::factory()->create(), 'docs missing');
        $this->assertSame(Professional::STATUS_REJECTED, $pro->fresh()->status);
    }

    private function bindDispatcher(): void
    {
        $m = Mockery::mock(NotificationDispatcher::class);
        $m->shouldReceive('dispatch')->andReturn(new Notification());
        $this->app->instance(NotificationDispatcher::class, $m);
    }
}
