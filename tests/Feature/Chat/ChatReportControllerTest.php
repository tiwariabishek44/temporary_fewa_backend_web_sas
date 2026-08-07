<?php

namespace Tests\Feature\Chat;

use App\Http\Controllers\Api\V1\Chat\ChatReportController;
use App\Http\Requests\Api\V1\Chat\StoreMessageReportRequest;
use App\Http\Requests\Api\V1\Chat\StoreUserReportRequest;
use App\Models\ChatMessage;
use App\Models\ChatMessageReport;
use App\Models\User;
use App\Services\Chat\ChatService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * AC-UGC-2 — the report endpoints, exercised at the controller level
 * (instantiated directly with a validated FormRequest carrying a resolved
 * user) so the tests do not depend on tenant-context route resolution — the
 * same approach as ChatEulaControllerTest. Proves the behaviour the routes
 * expose (report message / report user, idempotency, participant 404,
 * self-report 422).
 */
class ChatReportControllerTest extends TestCase
{
    use RefreshDatabase;

    private function controller(): ChatReportController
    {
        return app(ChatReportController::class);
    }

    /**
     * Build + validate a StoreMessageReportRequest with a resolved user.
     */
    private function messageRequest(User $user, array $body): StoreMessageReportRequest
    {
        $request = StoreMessageReportRequest::create('/', 'POST', $body);
        $request->setUserResolver(fn () => $user);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->validateResolved();

        return $request;
    }

    private function userRequest(User $user, array $body): StoreUserReportRequest
    {
        $request = StoreUserReportRequest::create('/', 'POST', $body);
        $request->setUserResolver(fn () => $user);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->validateResolved();

        return $request;
    }

    private function dmWithMessage(): array
    {
        $reporter = User::factory()->create();
        $author = User::factory()->create();
        $chat = app(ChatService::class)->createDm('user', $reporter->id, 'user', $author->id);
        /** @var ChatMessage $message */
        $message = $chat->messages()->create([
            'sender_type' => 'user',
            'sender_user_id' => $author->id,
            'body' => 'bad message',
        ]);

        return [$reporter, $author, $chat, $message];
    }

    public function test_report_message_returns_201_pending_report(): void
    {
        [$reporter, , $chat, $message] = $this->dmWithMessage();

        $response = $this->controller()->storeMessage(
            $this->messageRequest($reporter, ['reason' => 'spam', 'category' => 'spam']),
            $chat,
            $message,
        );

        $this->assertSame(201, $response->getStatusCode());
        $data = json_decode($response->getContent(), true)['data']['report'];
        $this->assertSame('pending', $data['status']);
        $this->assertSame($message->id, $data['chat_message_id']);
        // Category prefixed onto the reason.
        $this->assertStringContainsString('[spam]', $data['reason']);
    }

    public function test_report_message_is_idempotent(): void
    {
        [$reporter, , $chat, $message] = $this->dmWithMessage();

        $first = $this->controller()->storeMessage($this->messageRequest($reporter, ['reason' => 'a']), $chat, $message);
        $second = $this->controller()->storeMessage($this->messageRequest($reporter, ['reason' => 'b']), $chat, $message);

        $firstId = json_decode($first->getContent(), true)['data']['report']['id'];
        $secondId = json_decode($second->getContent(), true)['data']['report']['id'];

        $this->assertSame($firstId, $secondId);
        $this->assertSame(1, ChatMessageReport::query()->where('chat_message_id', $message->id)->count());
    }

    public function test_report_message_404_for_non_participant(): void
    {
        [, , $chat, $message] = $this->dmWithMessage();
        $outsider = User::factory()->create();

        $response = $this->controller()->storeMessage($this->messageRequest($outsider, ['reason' => 'x']), $chat, $message);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame(0, ChatMessageReport::query()->count());
    }

    public function test_report_user_returns_201_with_reported_user(): void
    {
        $reporter = User::factory()->create();
        $reported = User::factory()->create();

        $response = $this->controller()->storeUser(
            $this->userRequest($reporter, ['user_id' => $reported->id, 'reason' => 'harassment'])
        );

        $this->assertSame(201, $response->getStatusCode());
        $data = json_decode($response->getContent(), true)['data']['report'];
        $this->assertSame('pending', $data['status']);
        $this->assertSame($reported->id, $data['reported_user_id']);
        $this->assertNull($data['chat_message_id']);
    }

    public function test_report_user_rejects_self_report_at_request_validation(): void
    {
        $reporter = User::factory()->create();

        // BaseApiRequest::failedValidation wraps validation in a 422 envelope
        // HttpResponseException (the same shape the route returns to the client).
        try {
            $this->userRequest($reporter, ['user_id' => $reporter->id, 'reason' => 'x']);
            $this->fail('Expected a validation failure for a self-report.');
        } catch (HttpResponseException $e) {
            $this->assertSame(422, $e->getResponse()->getStatusCode());
            $body = json_decode($e->getResponse()->getContent(), true);
            $this->assertArrayHasKey('user_id', $body['error']['details']);
        }

        $this->assertSame(0, ChatMessageReport::query()->count());
    }

    public function test_report_message_requires_reason(): void
    {
        [$reporter, , , ] = $this->dmWithMessage();

        try {
            $this->messageRequest($reporter, []); // no reason
            $this->fail('Expected a validation failure for a missing reason.');
        } catch (HttpResponseException $e) {
            $this->assertSame(422, $e->getResponse()->getStatusCode());
            $body = json_decode($e->getResponse()->getContent(), true);
            $this->assertArrayHasKey('reason', $body['error']['details']);
        }
    }
}
