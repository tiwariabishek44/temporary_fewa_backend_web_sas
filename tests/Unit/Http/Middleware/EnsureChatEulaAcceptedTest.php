<?php

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\EnsureChatEulaAccepted;
use App\Models\User;
use Illuminate\Http\Request;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * AC-UGC-4 — the chat-use gate. A user who has NOT accepted the current
 * zero-tolerance chat EULA is blocked from the chat surface with HTTP 403 and
 * error code CHAT_EULA_NOT_ACCEPTED. An accepted user passes through.
 *
 * Tested at the middleware level (not via the tenant API route) so it does not
 * depend on tenant-context route resolution.
 */
class EnsureChatEulaAcceptedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['chat.eula.current_version' => 1]);
    }

    private function requestForUser(?User $user): Request
    {
        $request = Request::create('/api/v1/chats', 'GET');
        $request->headers->set('Accept', 'application/json');
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    public function test_blocks_user_who_never_accepted(): void
    {
        $user = User::factory()->create([
            'chat_eula_version' => null,
            'chat_eula_accepted_at' => null,
        ]);

        $response = (new EnsureChatEulaAccepted)->handle(
            $this->requestForUser($user),
            fn () => response('OK')
        );

        $this->assertSame(403, $response->getStatusCode());
        $payload = json_decode($response->getContent(), true);
        $this->assertSame('CHAT_EULA_NOT_ACCEPTED', $payload['error']['code']);
    }

    public function test_blocks_user_with_stale_version(): void
    {
        $user = User::factory()->create([
            'chat_eula_version' => 1,
            'chat_eula_accepted_at' => now(),
        ]);

        // Publish a newer EULA — the prior acceptance is now stale.
        config(['chat.eula.current_version' => 2]);

        $response = (new EnsureChatEulaAccepted)->handle(
            $this->requestForUser($user),
            fn () => response('OK')
        );

        $this->assertSame(403, $response->getStatusCode());
        $payload = json_decode($response->getContent(), true);
        $this->assertSame('CHAT_EULA_NOT_ACCEPTED', $payload['error']['code']);
    }

    public function test_allows_user_who_accepted_current_version(): void
    {
        $user = User::factory()->create([
            'chat_eula_version' => 1,
            'chat_eula_accepted_at' => now(),
        ]);

        $response = (new EnsureChatEulaAccepted)->handle(
            $this->requestForUser($user),
            fn () => response('OK')
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('OK', $response->getContent());
    }
}
