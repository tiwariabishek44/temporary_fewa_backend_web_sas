<?php

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\EnsureNotChatBanned;
use App\Models\AdminUser;
use App\Models\User;
use App\Services\Chat\ChatModerationService;
use Illuminate\Http\Request;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * AC-UGC-6 — the chat-ban gate. A user who has been banned from the chat (UGC)
 * surface is blocked from every chat-USE route with HTTP 403 and error code
 * CHAT_ACCESS_BANNED. A non-banned user passes through.
 *
 * Tested at the middleware level (mirrors EnsureChatEulaAcceptedTest) so it does
 * not depend on tenant-context route resolution.
 */
class EnsureNotChatBannedTest extends TestCase
{
    use RefreshDatabase;

    private function requestForUser(?User $user): Request
    {
        $request = Request::create('/api/v1/chats', 'GET');
        $request->headers->set('Accept', 'application/json');
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    public function test_blocks_a_chat_banned_user(): void
    {
        $user = User::factory()->create();
        app(ChatModerationService::class)->banUser($user, AdminUser::factory()->create(), 'abuse');

        $response = (new EnsureNotChatBanned)->handle(
            $this->requestForUser($user->fresh()),
            fn () => response('OK')
        );

        $this->assertSame(403, $response->getStatusCode());
        $payload = json_decode($response->getContent(), true);
        $this->assertSame('CHAT_ACCESS_BANNED', $payload['error']['code']);
    }

    public function test_allows_a_non_banned_user(): void
    {
        $user = User::factory()->create();

        $response = (new EnsureNotChatBanned)->handle(
            $this->requestForUser($user),
            fn () => response('OK')
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('OK', $response->getContent());
    }

    public function test_allows_after_unban(): void
    {
        $user = User::factory()->create();
        $admin = AdminUser::factory()->create();
        $moderation = app(ChatModerationService::class);

        $moderation->banUser($user, $admin, 'abuse');
        $moderation->unbanUser($user->fresh());

        $response = (new EnsureNotChatBanned)->handle(
            $this->requestForUser($user->fresh()),
            fn () => response('OK')
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('OK', $response->getContent());
    }
}
