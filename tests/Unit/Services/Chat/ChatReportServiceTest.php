<?php

namespace Tests\Unit\Services\Chat;

use App\Models\ChatMessage;
use App\Models\ChatMessageReport;
use App\Models\User;
use App\Services\Chat\ChatReportService;
use App\Services\Chat\ChatService;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * AC-UGC-2 (Apple Guideline 1.2 — report content). Verifies the report
 * create + idempotency semantics at the service layer for BOTH a
 * message-scoped report and a user-scoped report, plus the participant
 * authorization guard and self-report rejection.
 *
 * The ACTIONS on a report (delete message / ban user) are a SEPARATE clause —
 * this test only covers report + persist + pending status.
 */
class ChatReportServiceTest extends TestCase
{
    use RefreshDatabase;

    private function dmWithMessage(): array
    {
        $reporter = User::factory()->create();
        $author = User::factory()->create();
        $chat = app(ChatService::class)->createDm('user', $reporter->id, 'user', $author->id);
        /** @var ChatMessage $message */
        $message = $chat->messages()->create([
            'sender_type' => 'user',
            'sender_user_id' => $author->id,
            'body' => 'offensive thing',
        ]);

        return [$reporter, $author, $chat, $message];
    }

    // --- report a message ------------------------------------------------

    public function test_report_message_creates_pending_row(): void
    {
        [$reporter, , $chat, $message] = $this->dmWithMessage();

        $report = app(ChatReportService::class)->reportMessage($reporter, $chat, $message, 'spam');

        $this->assertSame(ChatMessageReport::STATUS_PENDING, $report->status);
        $this->assertDatabaseHas('chat_message_reports', [
            'chat_id' => $chat->id,
            'chat_message_id' => $message->id,
            'reporter_user_id' => $reporter->id,
            'reason' => 'spam',
            'status' => ChatMessageReport::STATUS_PENDING,
            'reported_user_id' => null,
        ]);
    }

    public function test_report_message_is_idempotent_per_reporter_and_message(): void
    {
        [$reporter, , $chat, $message] = $this->dmWithMessage();
        $service = app(ChatReportService::class);

        $first = $service->reportMessage($reporter, $chat, $message, 'spam');
        $second = $service->reportMessage($reporter, $chat, $message, 'abuse');

        // Same row returned, second reason does NOT overwrite the first.
        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, ChatMessageReport::query()
            ->where('chat_message_id', $message->id)
            ->where('reporter_user_id', $reporter->id)
            ->count());
    }

    public function test_report_message_rejects_non_participant(): void
    {
        [, , $chat, $message] = $this->dmWithMessage();
        $outsider = User::factory()->create();

        $this->expectException(ValidationException::class);
        try {
            app(ChatReportService::class)->reportMessage($outsider, $chat, $message, 'spam');
        } finally {
            $this->assertSame(0, ChatMessageReport::query()->count());
        }
    }

    // --- report a user ---------------------------------------------------

    public function test_report_user_creates_row_with_reported_user_and_null_message(): void
    {
        $reporter = User::factory()->create();
        $reported = User::factory()->create();

        $report = app(ChatReportService::class)->reportUser($reporter, $reported, 'harassment', null);

        $this->assertSame(ChatMessageReport::STATUS_PENDING, $report->status);
        $this->assertNull($report->chat_message_id);
        $this->assertSame($reported->id, $report->reported_user_id);
        $this->assertDatabaseHas('chat_message_reports', [
            'reporter_user_id' => $reporter->id,
            'reported_user_id' => $reported->id,
            'chat_message_id' => null,
            'reason' => 'harassment',
            'status' => ChatMessageReport::STATUS_PENDING,
        ]);
    }

    public function test_report_user_is_idempotent_while_pending(): void
    {
        $reporter = User::factory()->create();
        $reported = User::factory()->create();
        $service = app(ChatReportService::class);

        $first = $service->reportUser($reporter, $reported, 'spam', null);
        $second = $service->reportUser($reporter, $reported, 'abuse', null);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, ChatMessageReport::query()
            ->where('reporter_user_id', $reporter->id)
            ->where('reported_user_id', $reported->id)
            ->count());
    }

    public function test_report_user_rejects_self_report(): void
    {
        $reporter = User::factory()->create();

        $this->expectException(ValidationException::class);
        try {
            app(ChatReportService::class)->reportUser($reporter, $reporter, 'spam', null);
        } finally {
            $this->assertSame(0, ChatMessageReport::query()->count());
        }
    }
}
