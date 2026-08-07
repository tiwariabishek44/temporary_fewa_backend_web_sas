<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Models\Tenant;
use App\Models\TenantSecretAudit;
use App\Models\TenantTestCredential;
use App\Models\User;
use App\Services\Superadmin\ApiTester\TesterCredentialSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TesterCredentialSeederTest extends TestCase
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

    public function test_seeds_three_credentials_for_a_tenant(): void
    {
        $tenant = $this->makeTenant('seed-a', 'seed-a.test', 'seed-a');

        $count = app(TesterCredentialSeeder::class)->seedFor($tenant);

        $this->assertSame(3, $count);

        $labels = TenantTestCredential::where('tenant_id', $tenant->id)
            ->pluck('label')->sort()->values()->all();

        $this->assertSame(['Member', 'Staff', 'Superadmin'], $labels);
    }

    public function test_emails_are_per_tenant_slug(): void
    {
        $tenant = $this->makeTenant('seed-b', 'seed-b.test', 'seed-b');

        app(TesterCredentialSeeder::class)->seedFor($tenant);

        $emails = TenantTestCredential::where('tenant_id', $tenant->id)
            ->pluck('username')->sort()->values()->all();

        $this->assertSame([
            'tester-admin@seed-b.test',
            'tester-member@seed-b.test',
            'tester-staff@seed-b.test',
        ], $emails);
    }

    public function test_is_idempotent(): void
    {
        $tenant = $this->makeTenant('seed-c', 'seed-c.test', 'seed-c');

        app(TesterCredentialSeeder::class)->seedFor($tenant);
        app(TesterCredentialSeeder::class)->seedFor($tenant);

        $this->assertSame(3, TenantTestCredential::where('tenant_id', $tenant->id)->count());

        tenancy()->initialize($tenant);
        $userCount = User::whereIn('email', [
            'tester-admin@seed-c.test',
            'tester-staff@seed-c.test',
            'tester-member@seed-c.test',
        ])->count();
        tenancy()->end();

        $this->assertSame(3, $userCount);
    }

    public function test_writes_audit_row(): void
    {
        $tenant = $this->makeTenant('seed-d', 'seed-d.test', 'seed-d');

        app(TesterCredentialSeeder::class)->seedFor($tenant);

        $this->assertSame(
            1,
            TenantSecretAudit::where('tenant_id', $tenant->id)
                ->where('action', 'tester_credentials_seeded')
                ->count()
        );
    }

    private function makeTenant(string $id, string $domain, string $slug): Tenant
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

        return $tenant;
    }
}
