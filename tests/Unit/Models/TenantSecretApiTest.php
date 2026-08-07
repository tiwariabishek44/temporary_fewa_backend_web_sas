<?php

namespace Tests\Unit\Models;

use App\Models\Tenant;
use App\Models\TenantSecretAudit;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantSecretApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Suppress stancl's TenantCreated pipeline (CreateDatabase job) so
        // tests don't need a real MySQL database per tenant.
        Event::fake([TenantCreated::class]);
    }

    private function tenant(): Tenant
    {
        return Tenant::create([
            'id' => '22222222-2222-2222-2222-222222222222',
            'name' => 'Beta',
            'slug' => 'beta',
            'admin_email' => 'admin@beta.test',
            'admin_name' => 'Beta Admin',
        ]);
    }

    public function test_set_and_get_secret_round_trips(): void
    {
        $t = $this->tenant();
        $t->setSecret('fcm.project_id', 'fewaoms-beta');
        $t->refresh();
        $this->assertSame('fewaoms-beta', $t->getSecret('fcm.project_id'));
    }

    public function test_set_secret_stores_encrypted_payload(): void
    {
        $t = $this->tenant();
        $t->setSecret('fcm.project_id', 'fewaoms-beta');
        // stancl VirtualColumn decodes the `data` JSON back to top-level virtual
        // attributes on retrieve, so secrets live at $t->secrets, not $t->data['secrets'].
        $raw = $t->refresh()->secrets['fcm.project_id'];
        $this->assertNotSame('fewaoms-beta', $raw);
        $this->assertSame('fewaoms-beta', Crypt::decryptString($raw));
    }

    public function test_has_secret_reports_presence(): void
    {
        $t = $this->tenant();
        $this->assertFalse($t->hasSecret('fcm.project_id'));
        $t->setSecret('fcm.project_id', 'x');
        $this->assertTrue($t->refresh()->hasSecret('fcm.project_id'));
    }

    public function test_forget_secret_removes_and_audits(): void
    {
        $t = $this->tenant();
        $t->setSecret('fcm.project_id', 'x');
        $t->forgetSecret('fcm.project_id');
        $this->assertFalse($t->refresh()->hasSecret('fcm.project_id'));
        $this->assertSame(2, TenantSecretAudit::query()->where('tenant_id', $t->id)->count());
    }

    public function test_get_secret_returns_null_when_missing(): void
    {
        $this->assertNull($this->tenant()->getSecret('does.not.exist'));
    }
}
