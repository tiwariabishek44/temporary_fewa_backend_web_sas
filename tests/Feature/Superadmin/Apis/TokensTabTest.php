<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Livewire\Superadmin\System\Apis\Tabs\TokensTab;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use App\Models\TenantTestCredential;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TokensTabTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, string> */
    private array $createdTenantDbs = [];

    protected function tearDown(): void
    {
        // Drop any tenant databases we provisioned during the test so the
        // next process starts clean. Done before parent tearDown so the
        // central connection is still alive.
        foreach ($this->createdTenantDbs as $dbName) {
            try {
                DB::connection('central')->statement("DROP DATABASE IF EXISTS `{$dbName}`");
            } catch (\Throwable $e) {
                // best-effort cleanup
            }
        }
        $this->createdTenantDbs = [];

        parent::tearDown();
    }

    public function test_seed_action_seeds_credentials_for_picked_tenant(): void
    {
        [$admin, $tenant] = $this->signInWithPreferredTenantWithDb('tok-seed', 'tok-seed.test', 'tok-seed');

        Livewire::test(TokensTab::class)
            ->call('seed')
            ->assertDispatched('toast');

        $this->assertSame(3, TenantTestCredential::where('tenant_id', $tenant->id)->count());
    }

    public function test_render_uses_resolver_tenant_not_config(): void
    {
        [$admin, $tenant] = $this->signInWithPreferredTenant('tok-render', 'tok-render.test', 'tok-render');

        TenantTestCredential::create([
            'tenant_id' => $tenant->id,
            'label' => 'Staff',
            'username' => 'tester-staff@tok-render.test',
            'token_encrypted' => 'fake-token-value',
            'last_rotated_at' => now(),
            'is_default' => true,
        ]);

        Livewire::test(TokensTab::class)
            ->assertSee('tok-render.test')
            ->assertSee('Staff');
    }

    /**
     * Creates a tenant WITH a provisioned database (schema dump loaded).
     * Required by tests that call seed(), which goes through
     * TesterCredentialSeeder::seedFor() → tenancy()->initialize().
     *
     * @return array{0: SuperadminUser, 1: Tenant}
     */
    private function signInWithPreferredTenantWithDb(string $id, string $domain, string $slug): array
    {
        $tenant = Tenant::create([
            'id' => $id,
            'name' => ucfirst($id),
            'slug' => $slug,
            'status' => 'active',
            'is_system' => true,
            'admin_email' => "admin@{$slug}.test",
            'admin_name' => 'Admin '.$slug,
        ]);
        $tenant->domains()->create(['domain' => $domain]);

        // Provision the real tenant database. The TenantCreated event has no
        // listeners registered in this app (ProvisionTenantJob owns the
        // lifecycle in production), so we must create it explicitly. Load
        // the pre-built schema dump for speed (~50 ms instead of running
        // 170+ tenant migrations).
        $manager = $tenant->database()->manager();
        $dbName = $tenant->database()->getName();
        if (! $manager->databaseExists($dbName)) {
            $manager->createDatabase($tenant);
        }
        $this->createdTenantDbs[] = $dbName;

        $schemaPath = database_path('schema/tenant-schema.sql');
        if (file_exists($schemaPath)) {
            $tenant->run(function () use ($schemaPath) {
                if (! Schema::hasTable('migrations')) {
                    DB::unprepared(file_get_contents($schemaPath));
                }
            });
        }

        $admin = $this->makeAdmin($tenant);

        return [$admin, $tenant];
    }

    /**
     * Creates a tenant WITHOUT a provisioned tenant DB — only the central
     * tenant row + domain + tenant_test_credentials are needed for the
     * render-path test.
     *
     * @return array{0: SuperadminUser, 1: Tenant}
     */
    private function signInWithPreferredTenant(string $id, string $domain, string $slug): array
    {
        $tenant = Tenant::create([
            'id' => $id,
            'name' => ucfirst($id),
            'slug' => $slug,
            'status' => 'active',
            'is_system' => true,
            'admin_email' => "admin@{$slug}.test",
            'admin_name' => 'Admin '.$slug,
        ]);
        $tenant->domains()->create(['domain' => $domain]);

        $admin = $this->makeAdmin($tenant);

        return [$admin, $tenant];
    }

    private function makeAdmin(Tenant $tenant): SuperadminUser
    {
        $admin = SuperadminUser::create([
            'name' => 'A',
            'email' => 'a+'.uniqid().'@fewaoms.test',
            'password' => bcrypt('x'),
            'is_active' => true,
            'preferred_api_tester_tenant_id' => $tenant->id,
        ]);
        $this->actingAs($admin, 'superadmin');

        return $admin;
    }
}
