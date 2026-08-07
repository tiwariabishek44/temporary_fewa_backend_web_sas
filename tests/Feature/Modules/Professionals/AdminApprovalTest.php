<?php

namespace Tests\Feature\Modules\Professionals;

use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\Professional;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class AdminApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([PreventAccessFromCentralDomains::class, InitializeTenancyByDomainOrSubdomain::class]);
        session()->start();
    }

    public function test_admin_can_approve(): void
    {
        $perm = Permission::firstOrCreate(
            ['name' => 'professionals.approve'],
            ['display_name' => 'Approve professionals', 'group' => 'professionals'],
        );
        $admin = AdminUser::factory()->create();
        $admin->permissions()->syncWithoutDetaching([$perm->id]);
        $user = User::factory()->create();
        $pro = Professional::factory()->create(['user_id' => $user->id]);

        $disp = Mockery::mock(NotificationDispatcher::class);
        $disp->shouldReceive('dispatch')->once()->andReturn(new \App\Models\Notification());
        $this->app->instance(NotificationDispatcher::class, $disp);

        Livewire::actingAs($admin, 'admin')
            ->test(\App\Livewire\Admin\Professionals\ProfessionalShow::class, ['id' => $pro->id])
            ->call('approve')
            ->assertHasNoErrors();

        $this->assertSame(Professional::STATUS_APPROVED, $pro->fresh()->status);
    }
}
