<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Livewire\Superadmin\System\Apis\ApisPage;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ApisPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_set_tenant_persists_preference(): void
    {
        [$admin, $current] = $this->signedIn('first', 'first.test', isSystem: true);
        $other = Tenant::create([
            'id' => 'second',
            'name' => 'Second',
            'slug' => 'second',
            'status' => 'active',
            'is_system' => true,
            'admin_email' => 'admin@second.test',
            'admin_name' => 'Admin Second',
        ]);
        $other->domains()->create(['domain' => 'second.test']);

        Livewire::test(ApisPage::class)
            ->call('setTenant', $other->id);

        $this->assertSame($other->id, $admin->fresh()->preferred_api_tester_tenant_id);
    }

    public function test_bearer_tokens_uses_resolved_tenant(): void
    {
        [$admin, $tenant] = $this->signedIn('strip-tenant', 'strip.test', isSystem: true);

        \App\Models\TenantTestCredential::create([
            'tenant_id' => $tenant->id,
            'label' => 'Staff',
            'username' => 'tester-staff@strip.test',
            'token_encrypted' => 'tok-12345',
            'last_rotated_at' => now(),
            'is_default' => true,
        ]);

        Livewire::test(ApisPage::class)
            ->assertSee('Staff')
            ->assertSee('strip.test');
    }

    public function test_rotate_from_header_dispatches_toast(): void
    {
        [$admin, $tenant] = $this->signedIn('rot', 'rot.test', isSystem: true);

        Livewire::test(ApisPage::class)
            ->call('rotateFromHeader')
            ->assertDispatched('toast');
    }

    private function signedIn(string $id, string $domain, bool $isSystem): array
    {
        $tenant = Tenant::create([
            'id' => $id,
            'name' => ucfirst($id),
            'slug' => $id,
            'status' => 'active',
            'is_system' => $isSystem,
            'admin_email' => "admin@{$domain}",
            'admin_name' => 'Admin '.$id,
        ]);
        $tenant->domains()->create(['domain' => $domain]);

        $admin = SuperadminUser::create([
            'name' => 'A',
            'email' => 'a+'.uniqid().'@fewaoms.test',
            'password' => bcrypt('x'),
            'is_active' => true,
            'preferred_api_tester_tenant_id' => $tenant->id,
        ]);
        $this->actingAs($admin, 'superadmin');

        return [$admin, $tenant];
    }
}
