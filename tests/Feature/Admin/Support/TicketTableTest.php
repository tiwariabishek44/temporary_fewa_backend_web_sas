<?php

namespace Tests\Feature\Admin\Support;

use App\Livewire\Admin\Support\TicketTable;
use App\Models\AdminUser;
use App\Models\Permission;
use App\Models\SupportTicket;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class TicketTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_admin_tickets_are_visible_by_default(): void
    {
        $this->actingAsAdminWithPermissions();

        $memberUser = User::factory()->create();

        SupportTicket::query()->create([
            'reference' => 'ST-'.Str::upper(Str::random(6)),
            'user_id' => $memberUser->id,
            'member_id' => null,
            'assigned_admin_id' => null,
            'subject' => 'Renewal assistance',
            'category' => SupportTicket::CATEGORY_GENERAL,
            'status' => SupportTicket::STATUS_PENDING_ADMIN,
        ]);

        Livewire::test(TicketTable::class)
            ->assertSet('status', SupportTicket::STATUS_PENDING_ADMIN)
            ->assertSee('Renewal assistance')
            ->assertSee(__('support.statuses.'.SupportTicket::STATUS_PENDING_ADMIN));
    }

    public function test_status_badges_use_locale_translations(): void
    {
        app()->setLocale('ne');

        $this->actingAsAdminWithPermissions();

        $memberUser = User::factory()->create();

        SupportTicket::query()->create([
            'reference' => 'ST-'.Str::upper(Str::random(6)),
            'user_id' => $memberUser->id,
            'member_id' => null,
            'assigned_admin_id' => null,
            'subject' => 'POS समस्या',
            'category' => SupportTicket::CATEGORY_TECHNICAL,
            'status' => SupportTicket::STATUS_PENDING_ADMIN,
        ]);

        Livewire::test(TicketTable::class)
            ->set('status', 'all')
            ->assertSee(__('support.filters.all'))
            ->assertSee(__('support.statuses.'.SupportTicket::STATUS_PENDING_ADMIN))
            ->assertDontSee('Pending admin');
    }

    private function actingAsAdminWithPermissions(): AdminUser
    {
        $admin = AdminUser::factory()->create();

        $permission = Permission::query()->firstOrCreate(
            ['name' => 'support.tickets.manage'],
            [
                'display_name' => 'Manage support tickets',
                'group' => 'support',
            ],
        );

        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
