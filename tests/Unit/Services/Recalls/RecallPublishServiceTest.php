<?php

namespace Tests\Unit\Services\Recalls;

use App\Models\AppSetting;
use App\Models\RecallNotice;
use App\Services\Notifications\NotificationDispatcher;
use App\Services\Recalls\RecallPublishService;
use App\Support\Settings\Settings;
use Mockery;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class RecallPublishServiceTest extends TestCase
{
    use RefreshTwoDatabases;

    private function setScope(string $value): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'recall.audience_scope'],
            ['value_string' => $value, 'value_int' => null, 'value_bool' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }

    public function test_publish_transitions_status_and_snapshots_audience(): void
    {
        $this->setScope('members_only');
        $notice = RecallNotice::factory()->hasItems(2)->create(['status' => 'draft']);

        $dispatcher = Mockery::mock(NotificationDispatcher::class);
        $dispatcher->shouldReceive('dispatch')->once();
        $this->app->instance(NotificationDispatcher::class, $dispatcher);

        app(RecallPublishService::class)->publish($notice);

        $notice->refresh();
        $this->assertSame('published', $notice->status);
        $this->assertSame('members_only', $notice->audience_scope_at_publish);
        $this->assertNotNull($notice->published_at);
    }

    public function test_publish_creates_notification_pointing_at_recall(): void
    {
        $notice = RecallNotice::factory()->hasItems(1)->create(['status' => 'draft']);

        // The Notification model has no polymorphic columns. We identify the
        // notification for this recall via 'topic' (= "recall_notice") and
        // 'link' (= "/recalls/{id}").
        // Since the dispatcher is mocked, we verify the payload passed to dispatch()
        // contains the expected topic and link (rather than asserting DB state).
        $noticeId = $notice->id;
        $dispatcher = Mockery::mock(NotificationDispatcher::class);
        $dispatcher->shouldReceive('dispatch')
            ->once()
            ->withArgs(function (array $payload) use ($noticeId): bool {
                return ($payload['topic'] ?? null) === 'recall_notice'
                    && ($payload['link'] ?? null) === "/recalls/{$noticeId}";
            });
        $this->app->instance(NotificationDispatcher::class, $dispatcher);

        app(RecallPublishService::class)->publish($notice);
    }

    public function test_publish_rejects_notice_without_items(): void
    {
        $notice = RecallNotice::factory()->create(['status' => 'draft']);
        $this->app->instance(NotificationDispatcher::class, Mockery::mock(NotificationDispatcher::class));

        $this->expectException(\DomainException::class);
        app(RecallPublishService::class)->publish($notice);
    }

    public function test_publish_is_idempotent_for_already_published(): void
    {
        $notice = RecallNotice::factory()->published()->hasItems(1)->create();
        $original = $notice->published_at;

        $dispatcher = Mockery::mock(NotificationDispatcher::class);
        $dispatcher->shouldNotReceive('dispatch');
        $this->app->instance(NotificationDispatcher::class, $dispatcher);

        app(RecallPublishService::class)->publish($notice);

        $this->assertEquals(
            $original->toIso8601String(),
            $notice->fresh()->published_at->toIso8601String()
        );
    }

    public function test_withdraw_dispatches_in_app_only(): void
    {
        $notice = RecallNotice::factory()->published()->hasItems(1)->create();

        $dispatcher = Mockery::mock(NotificationDispatcher::class);
        $dispatcher->shouldReceive('dispatch')->once();
        $this->app->instance(NotificationDispatcher::class, $dispatcher);

        app(RecallPublishService::class)->withdraw($notice, 'corrected batch');

        $this->assertSame('withdrawn', $notice->fresh()->status);
        $this->assertNotNull($notice->fresh()->withdrawn_at);
        $this->assertSame('corrected batch', $notice->fresh()->withdrawn_reason);
    }
}
