<?php

namespace Tests\Feature\Livewire\User;

use App\Http\Middleware\EnsureSessionTenantMatches;
use App\Livewire\User\Notifications\Feed;
use App\Models\Notification;
use App\Models\User;
use Livewire\Livewire;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class NotificationsFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_component_renders_notifications(): void
    {
        $user = User::factory()->create();

        Notification::factory()->create([
            'user_id' => $user->id,
            'title_en' => 'Welcome Notice',
            'body_en' => 'Your membership is active.',
            'sent_at' => now(),
        ]);

        $this->actingAs($user);

        Livewire::test(Feed::class)
            ->assertSee('Welcome Notice')
            ->assertSee('Your membership is active.');
    }

    public function test_component_surfaces_membership_request_submitted_notification(): void
    {
        // The registration-complete acknowledgement must be visible to the
        // member on the web in-app feed (you-page).
        $user = User::factory()->create();

        Notification::factory()->create([
            'user_id' => $user->id,
            'type' => 'membership_request_submitted',
            'title_en' => 'Application received',
            'body_en' => 'We have received your membership application.',
            'link' => '/dashboard/profile',
            'sent_at' => now(),
        ]);

        $this->actingAs($user);

        Livewire::test(Feed::class)
            ->assertSee('Application received')
            ->assertSee('We have received your membership application.');
    }

    public function test_notifications_page_renders_with_bell_in_dashboard_layout(): void
    {
        // Full-page render: guards against a 500 in the dashboard layout from
        // the new bell / web-push header markup (Livewire::test only renders the
        // fragment). Web-push config is absent here, so the opt-in control is
        // simply not injected — the bell + feed must still render fine.
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
            EnsureSessionTenantMatches::class,
        ]);

        $user = User::factory()->create();

        Notification::factory()->create([
            'user_id' => $user->id,
            'title_en' => 'Application received',
            'sent_at' => now(),
        ]);

        $this->actingAs($user, 'web')
            ->get(route('dashboard.notifications.index'))
            ->assertOk()
            ->assertSee('Application received');
    }

    public function test_mark_read_action_marks_notification(): void
    {
        $user = User::factory()->create();

        $notification = Notification::factory()->create([
            'user_id' => $user->id,
            'sent_at' => now(),
        ]);

        $this->actingAs($user);

        Livewire::test(Feed::class)
            ->call('markRead', $notification->id);

        $this->assertDatabaseHas('notification_reads', [
            'notification_id' => $notification->id,
            'user_id' => $user->id,
        ]);
    }
}
