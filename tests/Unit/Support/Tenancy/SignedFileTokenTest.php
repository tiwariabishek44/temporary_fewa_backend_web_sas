<?php

namespace Tests\Unit\Support\Tenancy;

use App\Models\Tenant;
use App\Support\Tenancy\SignedFileToken;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SignedFileTokenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);
    }

    public function test_round_trip_succeeds(): void
    {
        $t = Tenant::create([
            'id' => '77777777-7777-7777-7777-777777777777',
            'name' => 'Sign', 'slug' => 'sign',
            'admin_email' => 'a@s.test', 'admin_name' => 'Sign Admin',
        ]);
        $token = SignedFileToken::issue($t->id, 'private', 'certificates/1.pdf', actorId: 5, ttl: 60);
        $payload = SignedFileToken::verify($token);
        $this->assertSame($t->id, $payload['tenant_id']);
        $this->assertSame('private', $payload['disk']);
        $this->assertSame('certificates/1.pdf', $payload['path']);
        $this->assertSame(5, $payload['actor_id']);
    }

    public function test_expired_token_throws(): void
    {
        $token = SignedFileToken::issue('aaaa', 'private', 'p.pdf', ttl: -1);
        $this->expectExceptionMessage('expired');
        SignedFileToken::verify($token);
    }

    public function test_tampered_token_throws(): void
    {
        $token = SignedFileToken::issue('bbbb', 'private', 'p.pdf', ttl: 60);
        $this->expectExceptionMessage('signature');
        SignedFileToken::verify($token . 'x');
    }
}
