<?php

namespace Tests\Feature\Chat;

use App\Http\Controllers\Api\V1\Chat\EulaController;
use App\Models\User;
use Illuminate\Http\Request;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * AC-UGC-4 — the EULA state + acceptance endpoints.
 *
 * Exercised at the controller level (instantiated directly, given a Request
 * with a resolved user) so the tests do not depend on tenant-context route
 * resolution. Proves the same behaviour the routes expose:
 *   - GET  /api/v1/chats/eula        → current state, must_accept flag
 *   - POST /api/v1/chats/eula/accept → records version + timestamp
 */
class ChatEulaControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'chat.eula.current_version' => 1,
            'chat.eula.url' => 'https://example.test/eula',
        ]);
    }

    private function requestFor(User $user, array $body = []): Request
    {
        $request = Request::create('/api/v1/chats/eula', 'POST', $body);
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    public function test_state_reports_must_accept_for_new_user(): void
    {
        $user = User::factory()->create([
            'chat_eula_version' => null,
            'chat_eula_accepted_at' => null,
        ]);

        $response = (new EulaController)->show($this->requestFor($user));
        $payload = json_decode($response->getContent(), true)['data'];

        $this->assertSame(1, $payload['current_version']);
        $this->assertNull($payload['accepted_version']);
        $this->assertNull($payload['accepted_at']);
        $this->assertTrue($payload['must_accept']);
        $this->assertSame('https://example.test/eula', $payload['url']);
    }

    public function test_accept_records_version_and_timestamp(): void
    {
        $user = User::factory()->create([
            'chat_eula_version' => null,
            'chat_eula_accepted_at' => null,
        ]);

        $response = (new EulaController)->accept($this->requestFor($user));
        $payload = json_decode($response->getContent(), true)['data'];

        $this->assertSame(1, $payload['current_version']);
        $this->assertSame(1, $payload['accepted_version']);
        $this->assertNotNull($payload['accepted_at']);
        $this->assertFalse($payload['must_accept']);

        $fresh = $user->fresh();
        $this->assertSame(1, $fresh->chat_eula_version);
        $this->assertNotNull($fresh->chat_eula_accepted_at);
        $this->assertTrue($fresh->hasAcceptedChatEula());
    }

    public function test_state_reports_must_accept_again_after_version_bump(): void
    {
        $user = User::factory()->create([
            'chat_eula_version' => null,
            'chat_eula_accepted_at' => null,
        ]);

        (new EulaController)->accept($this->requestFor($user));
        $this->assertFalse($user->fresh()->hasAcceptedChatEula() === false);

        // Publish v2 — the user must re-accept.
        config(['chat.eula.current_version' => 2]);

        $response = (new EulaController)->show($this->requestFor($user->fresh()));
        $payload = json_decode($response->getContent(), true)['data'];

        $this->assertSame(2, $payload['current_version']);
        $this->assertSame(1, $payload['accepted_version']);
        $this->assertTrue($payload['must_accept']);
    }
}
