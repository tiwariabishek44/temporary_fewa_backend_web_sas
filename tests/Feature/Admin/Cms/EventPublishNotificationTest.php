<?php

namespace Tests\Feature\Admin\Cms;

use App\Events\EventPublished;
use App\Events\NewsPublished;
use App\Events\NoticePublished;
use App\Listeners\SendEventPublishedNotification;
use App\Livewire\Admin\Cms\EventForm;
use App\Livewire\Admin\Cms\NewsForm;
use App\Livewire\Admin\Cms\NoticeForm;
use App\Models\AdminUser;
use App\Models\Event as EventModel;
use App\Models\Notification;
use App\Models\Role;
use App\Services\Notifications\NotificationDispatcher;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Mockery;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Proves the Event publish → FCM push + in-app notification wiring mirrors the
 * proven News/Notice flow: publishing an event via EventForm fires
 * EventPublished (only on the draft→published transition), and its listener
 * dispatches an in-app + push notification. The News/Notice cases below are
 * kept as parity guards — they document that those flows already worked and
 * would catch a regression that silently unwires any of the three.
 */
class EventPublishNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_publishing_event_via_form_dispatches_event(): void
    {
        $superadmin = $this->makeSuperAdmin();
        Event::fake([EventPublished::class]);

        Livewire::actingAs($superadmin, 'admin')
            ->test(EventForm::class)
            ->set('titleEn', 'Annual General Meeting')
            ->set('summaryEn', 'Members gather for the AGM')
            ->set('bodyEn', '<p>Full agenda inside.</p>')
            ->set('startsAt', Carbon::now()->addDays(10)->format('Y-m-d\TH:i'))
            ->call('savePublished')
            ->assertHasNoErrors();

        Event::assertDispatched(EventPublished::class);

        $this->assertDatabaseHas('events', [
            'title_en' => 'Annual General Meeting',
            'publish_status' => 'published',
        ]);
    }

    public function test_saving_event_as_draft_does_not_dispatch_event(): void
    {
        $superadmin = $this->makeSuperAdmin();
        Event::fake([EventPublished::class]);

        Livewire::actingAs($superadmin, 'admin')
            ->test(EventForm::class)
            ->set('titleEn', 'Draft Workshop')
            ->set('summaryEn', 'Not published yet')
            ->set('bodyEn', '<p>Draft body.</p>')
            ->set('startsAt', Carbon::now()->addDays(10)->format('Y-m-d\TH:i'))
            ->call('saveDraft')
            ->assertHasNoErrors();

        Event::assertNotDispatched(EventPublished::class);

        $this->assertDatabaseHas('events', [
            'title_en' => 'Draft Workshop',
            'publish_status' => 'draft',
        ]);
    }

    public function test_republishing_already_published_event_does_not_redispatch(): void
    {
        $superadmin = $this->makeSuperAdmin();
        Event::fake([EventPublished::class]);

        // Already published — re-saving via the form must not re-notify members.
        $event = EventModel::factory()->published()->create([
            'title_en' => 'Existing Meetup',
        ]);

        Livewire::actingAs($superadmin, 'admin')
            ->test(EventForm::class, ['event' => $event])
            ->set('summaryEn', 'Edited summary')
            ->set('bodyEn', '<p>Edited body.</p>')
            ->call('savePublished')
            ->assertHasNoErrors();

        Event::assertNotDispatched(EventPublished::class);
    }

    public function test_event_listener_dispatches_in_app_and_push_notification(): void
    {
        $event = EventModel::factory()->published()->create([
            'title_en' => 'Health Camp',
            'title_ne' => 'स्वास्थ्य शिविर',
            'summary_en' => 'Free checkups for members',
            'summary_ne' => 'सदस्यहरूका लागि निःशुल्क जाँच',
        ]);

        $dispatcher = Mockery::mock(NotificationDispatcher::class);
        $dispatcher->shouldReceive('dispatch')
            ->once()
            ->withArgs(function (array $payload) use ($event): bool {
                return ($payload['type'] ?? null) === 'event_published'
                    && (($payload['channel_mask'] ?? 0) & NotificationDispatcher::CHANNEL_PUSH) !== 0
                    && (($payload['channel_mask'] ?? 0) & NotificationDispatcher::CHANNEL_IN_APP) !== 0
                    && ($payload['broadcast'] ?? null) === true
                    && ($payload['link'] ?? null) === "/events/{$event->id}"
                    && str_starts_with($payload['title_en'] ?? '', 'Event: ')
                    && ($payload['body_en'] ?? null) === 'Free checkups for members';
            })
            ->andReturn(new Notification);

        (new SendEventPublishedNotification($dispatcher))->handle(new EventPublished($event));
    }

    public function test_event_listener_falls_back_to_body_excerpt_without_summary(): void
    {
        $event = EventModel::factory()->published()->create([
            'title_en' => 'Cleanup Drive',
            'summary_en' => null,
            'summary_ne' => null,
            'body_en' => '<p>Join us to keep the city clean this weekend.</p>',
        ]);

        $dispatcher = Mockery::mock(NotificationDispatcher::class);
        $dispatcher->shouldReceive('dispatch')
            ->once()
            ->withArgs(function (array $payload): bool {
                // strip_tags + Str::limit excerpt of the body, mirroring News.
                return ($payload['body_en'] ?? null) === 'Join us to keep the city clean this weekend.';
            })
            ->andReturn(new Notification);

        (new SendEventPublishedNotification($dispatcher))->handle(new EventPublished($event));
    }

    // --- Parity guards: News/Notice already wire publish → notification. ---

    public function test_publishing_news_via_form_dispatches_event(): void
    {
        $superadmin = $this->makeSuperAdmin();
        Event::fake([NewsPublished::class]);

        Livewire::actingAs($superadmin, 'admin')
            ->test(NewsForm::class)
            ->set('titleEn', 'Fresh Headline')
            ->set('summaryEn', 'Summary')
            ->set('bodyEn', '<p>Body</p>')
            ->call('savePublished')
            ->assertHasNoErrors();

        Event::assertDispatched(NewsPublished::class);
    }

    public function test_publishing_notice_via_form_dispatches_event(): void
    {
        $superadmin = $this->makeSuperAdmin();
        Event::fake([NoticePublished::class]);

        Livewire::actingAs($superadmin, 'admin')
            ->test(NoticeForm::class)
            ->set('titleEn', 'Urgent Maintenance')
            ->set('bodyEn', '<p>Maintenance window</p>')
            ->call('savePublished')
            ->assertHasNoErrors();

        Event::assertDispatched(NoticePublished::class);
    }

    private function makeSuperAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true]);
        $role = Role::query()->where('name', 'superadmin')->firstOrFail();
        $admin->roles()->attach($role);

        return $admin;
    }
}
