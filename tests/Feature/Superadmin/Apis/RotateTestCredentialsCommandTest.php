<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Models\Tenant;
use App\Models\TenantTestCredential;
use Database\Seeders\ApiTesterTestTenantSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class RotateTestCredentialsCommandTest extends TestCase
{
    use RefreshTwoDatabases;

    /** @var array<int, string> */
    private array $createdTenantDbs = [];

    protected function tearDown(): void
    {
        foreach ($this->createdTenantDbs as $dbName) {
            try {
                DB::connection('central')->statement("DROP DATABASE IF EXISTS `{$dbName}`");
            } catch (\Throwable) {
            }
        }
        $this->createdTenantDbs = [];
        parent::tearDown();
    }

    public function test_rotation_changes_token_and_writes_audit_row(): void
    {
        // Provision the tenant DB first so ApiTesterTestTenantSeeder's call to
        // TesterCredentialSeeder::seedFor() can tenancy()->initialize() without
        // hitting "Unknown database".
        $tenant = Tenant::create([
            'id' => 'api-test-tenant',
            'name' => 'API Test Tenant',
            'slug' => 'api-test',
            'status' => 'active',
            'is_system' => true,
            'admin_email' => 'admin@test.fewaoms.com',
            'admin_name' => 'Admin',
        ]);
        $tenant->domains()->create(['domain' => 'test.fewaoms.com']);

        $manager = $tenant->database()->manager();
        $dbName  = $tenant->database()->getName();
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

        // Seeder finds the existing tenant by domain and seeds credentials.
        (new ApiTesterTestTenantSeeder())->run();

        $beforeTokens = TenantTestCredential::where('tenant_id', $tenant->id)
            ->pluck('token_encrypted', 'label')->all();

        $this->artisan('apis:rotate-test-credentials')->assertExitCode(0);

        $afterTokens = TenantTestCredential::where('tenant_id', $tenant->id)
            ->pluck('token_encrypted', 'label')->all();

        foreach ($beforeTokens as $label => $before) {
            $this->assertNotSame(
                $before,
                $afterTokens[$label],
                "Token for {$label} should have rotated"
            );
        }

        $this->assertDatabaseHas('tenant_secret_audits', [
            'tenant_id' => $tenant->id,
            'action' => 'tester_credentials_rotated',
        ]);
    }
}
