<?php

namespace Tests\Unit\Models;

use App\Models\RemovalRequest;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RemovalRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_a_removal_request_with_casts_and_defaults(): void
    {
        $r = RemovalRequest::create([
            'type' => 'account',
            'name' => 'Ram',
            'phone' => '9800000001',
            'email' => null,
            'reason' => 'No longer use the app',
        ]);

        $this->assertSame('account', $r->type);
        $this->assertSame('pending', $r->status);
        $this->assertNotNull($r->submitted_at);
        $this->assertInstanceOf(\Illuminate\Support\Carbon::class, $r->submitted_at);
    }

    public function test_matched_user_relation_resolves(): void
    {
        $user = \App\Models\User::factory()->create();

        $r = RemovalRequest::create([
            'type' => 'data',
            'name' => 'Sita',
            'phone' => '9800000002',
            'reason' => 'Hide my listing',
            'matched_user_id' => $user->id,
        ]);

        $this->assertTrue($r->matchedUser->is($user));
    }
}
