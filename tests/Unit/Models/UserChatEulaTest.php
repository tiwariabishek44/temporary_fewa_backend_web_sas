<?php

namespace Tests\Unit\Models;

use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * AC-UGC-4 — User::hasAcceptedChatEula() must reflect whether the user has
 * accepted the CURRENT versioned zero-tolerance chat EULA. A null acceptance
 * (never accepted) or a stale version (a newer EULA has been published) both
 * mean "not accepted" so the gate re-prompts.
 */
class UserChatEulaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['chat.eula.current_version' => 1]);
    }

    public function test_never_accepted_user_has_not_accepted(): void
    {
        $user = User::factory()->create([
            'chat_eula_version' => null,
            'chat_eula_accepted_at' => null,
        ]);

        $this->assertFalse($user->hasAcceptedChatEula());
    }

    public function test_user_at_current_version_has_accepted(): void
    {
        $user = User::factory()->create([
            'chat_eula_version' => 1,
            'chat_eula_accepted_at' => now(),
        ]);

        $this->assertTrue($user->hasAcceptedChatEula());
    }

    public function test_user_above_current_version_has_accepted(): void
    {
        $user = User::factory()->create([
            'chat_eula_version' => 2,
            'chat_eula_accepted_at' => now(),
        ]);

        $this->assertTrue($user->hasAcceptedChatEula());
    }

    public function test_stale_version_means_not_accepted_after_version_bump(): void
    {
        $user = User::factory()->create([
            'chat_eula_version' => 1,
            'chat_eula_accepted_at' => now(),
        ]);

        $this->assertTrue($user->hasAcceptedChatEula());

        // A newer zero-tolerance EULA is published — the prior acceptance is now stale.
        config(['chat.eula.current_version' => 2]);

        $this->assertFalse($user->fresh()->hasAcceptedChatEula());
    }

    public function test_accepted_at_is_cast_to_datetime(): void
    {
        $user = User::factory()->create([
            'chat_eula_version' => 1,
            'chat_eula_accepted_at' => now(),
        ]);

        $this->assertInstanceOf(\Illuminate\Support\Carbon::class, $user->fresh()->chat_eula_accepted_at);
    }
}
