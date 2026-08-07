<?php

namespace Tests\Feature\Files;

use App\Models\Tenant;
use App\Support\Tenancy\SignedFileToken;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SignedFileControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);
    }

    public function test_signed_token_serves_private_file_inside_tenant_context(): void
    {
        $t = Tenant::create([
            'id' => '88888888-8888-8888-8888-888888888888',
            'name' => 'Sf', 'slug' => 'sf',
            'admin_email' => 'a@sf.test', 'admin_name' => 'Sf Admin',
        ]);
        // Point the tenant at the pre-migrated test DB so DatabaseTenancyBootstrapper
        // can switch connections without needing a real per-tenant database.
        $t->setInternal('db_name', config('database.connections.mysql.database'));
        $t->save();
        tenancy()->initialize($t);
        try {
            Storage::disk('private')->put('certificates/c1.pdf', 'PDF-BYTES');
        } finally {
            tenancy()->end();
        }

        $token = SignedFileToken::issue($t->id, 'private', 'certificates/c1.pdf', ttl: 60);
        $resp = $this->get("/files/signed/{$token}");

        $resp->assertOk();
        $body = $resp->streamedContent() ?: $resp->getContent();
        $this->assertSame('PDF-BYTES', $body);
    }

    public function test_invalid_token_returns_403(): void
    {
        $this->get('/files/signed/garbage')->assertForbidden();
    }

    public function test_expired_token_returns_403(): void
    {
        $tok = SignedFileToken::issue('aaaa', 'private', 'p.pdf', ttl: -1);
        $this->get("/files/signed/{$tok}")->assertForbidden();
    }

    public function test_path_traversal_attempt_returns_403(): void
    {
        $tok = \App\Support\Tenancy\SignedFileToken::issue('aaaa', 'private', '../etc/passwd', ttl: 60);
        $this->get("/files/signed/{$tok}")->assertForbidden();
    }

    public function test_unknown_disk_returns_403(): void
    {
        $tok = \App\Support\Tenancy\SignedFileToken::issue('aaaa', 'evil', 'a.pdf', ttl: 60);
        $this->get("/files/signed/{$tok}")->assertForbidden();
    }
}
