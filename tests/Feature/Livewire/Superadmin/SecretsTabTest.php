<?php

namespace Tests\Feature\Livewire\Superadmin;

use App\Livewire\Superadmin\Tenants\SecretsTab;
use App\Models\Tenant;
use App\Models\TenantSecretAudit;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class SecretsTabTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);
    }

    public function test_uploading_fcm_json_stores_encrypted_and_audits(): void
    {
        $t = Tenant::create([
            'id' => '13131313-1313-1313-1313-131313131313',
            'name' => 'UI', 'slug' => 'ui',
            'admin_email' => 'a@u.test', 'admin_name' => 'UI Admin',
        ]);
        $json = '{"type":"service_account","project_id":"p"}';

        Livewire::test(SecretsTab::class, ['tenant' => $t])
            ->set('fcmJson', $json)
            ->set('fcmProjectId', 'p')
            ->call('saveFcm')
            ->assertHasNoErrors();

        $this->assertSame($json, $t->fresh()->getSecret('fcm.service_account_json'));
        $this->assertSame('p', $t->fresh()->getSecret('fcm.project_id'));
        $this->assertSame(2, TenantSecretAudit::query()->where('tenant_id', $t->id)->count());
    }

    public function test_view_does_not_show_decrypted_value(): void
    {
        $t = Tenant::create([
            'id' => '14141414-1414-1414-1414-141414141414',
            'name' => 'Hidden', 'slug' => 'hidden',
            'admin_email' => 'a@h.test', 'admin_name' => 'H Admin',
        ]);
        $t->setSecret('fcm.service_account_json', '{"hidden":"VERY_SECRET"}');

        Livewire::test(SecretsTab::class, ['tenant' => $t->fresh()])
            ->assertDontSee('VERY_SECRET')
            ->assertSee('Configured');
    }
}
