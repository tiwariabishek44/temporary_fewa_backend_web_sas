<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Cms\RemovalRequestTable;
use App\Models\AdminUser;
use App\Models\DeviceToken;
use App\Models\Permission;
use App\Models\RemovalRequest;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RemovalRequestTableTest extends TestCase
{
    use RefreshDatabase;

    private function admin(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $admin->permissions()->attach(
            collect($permissions)
                ->map(fn ($name) => Permission::where('name', $name)->value('id'))
                ->filter()
        );

        return $admin;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_view_permission_is_required(): void
    {
        $admin = $this->admin([]); // no permissions

        Livewire::actingAs($admin, 'admin')
            ->test(RemovalRequestTable::class)
            ->assertForbidden();
    }

    public function test_lists_and_filters_by_type(): void
    {
        $admin = $this->admin(['cms.removal-requests.view']);

        RemovalRequest::create(['type' => 'account', 'name' => 'AcctGuy', 'phone' => '9811110000', 'reason' => 'x']);
        RemovalRequest::create(['type' => 'data', 'name' => 'DataGal', 'phone' => '9822220000', 'reason' => 'y']);

        Livewire::actingAs($admin, 'admin')
            ->test(RemovalRequestTable::class)
            ->assertSee('AcctGuy')
            ->assertSee('DataGal')
            ->set('filterType', 'account')
            ->assertSee('AcctGuy')
            ->assertDontSee('DataGal');
    }

    public function test_matches_user_by_phone(): void
    {
        $admin = $this->admin(['cms.removal-requests.view']);
        $user = User::factory()->create(['phone' => '9833330000', 'name' => 'Matched Person']);
        $request = RemovalRequest::create(['type' => 'account', 'name' => 'Req', 'phone' => '9833330000', 'reason' => 'z']);

        $component = Livewire::actingAs($admin, 'admin')->test(RemovalRequestTable::class);
        $matched = $component->instance()->matchedUserFor($request->fresh());

        $this->assertNotNull($matched);
        $this->assertSame($user->id, $matched->id);
    }

    public function test_anonymize_action_runs_action_and_completes_request(): void
    {
        $admin = $this->admin(['cms.removal-requests.view', 'cms.removal-requests.manage']);
        $user = User::factory()->create(['phone' => '9844440000', 'email' => 'a@b.com', 'is_active' => true]);
        DeviceToken::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $request = RemovalRequest::create(['type' => 'account', 'name' => 'Req', 'phone' => '9844440000', 'reason' => 'gone']);

        Livewire::actingAs($admin, 'admin')
            ->test(RemovalRequestTable::class)
            ->call('anonymize', $request->id);

        $request->refresh();
        $user->refresh();

        $this->assertSame('completed', $request->status);
        $this->assertSame($user->id, $request->matched_user_id);
        $this->assertSame($admin->id, $request->handled_by);
        $this->assertNotNull($request->handled_at);

        $this->assertNull($user->phone);
        $this->assertTrue($user->trashed());
        $this->assertSame(0, DeviceToken::where('user_id', $user->id)->where('is_active', true)->count());
    }

    public function test_deactivate_action_requires_manage_permission(): void
    {
        $admin = $this->admin(['cms.removal-requests.view']); // view only
        $user = User::factory()->create(['phone' => '9855550000']);
        $request = RemovalRequest::create(['type' => 'data', 'name' => 'Req', 'phone' => '9855550000', 'reason' => 'hide']);

        Livewire::actingAs($admin, 'admin')
            ->test(RemovalRequestTable::class)
            ->call('deactivatePublicData', $request->id)
            ->assertForbidden();

        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_set_status_records_audit_fields(): void
    {
        $admin = $this->admin(['cms.removal-requests.view', 'cms.removal-requests.manage']);
        $request = RemovalRequest::create(['type' => 'account', 'name' => 'Req', 'phone' => '9866660000', 'reason' => 'r']);

        Livewire::actingAs($admin, 'admin')
            ->test(RemovalRequestTable::class)
            ->call('setStatus', $request->id, 'rejected');

        $request->refresh();
        $this->assertSame('rejected', $request->status);
        $this->assertSame($admin->id, $request->handled_by);
        $this->assertNotNull($request->handled_at);
    }
}
