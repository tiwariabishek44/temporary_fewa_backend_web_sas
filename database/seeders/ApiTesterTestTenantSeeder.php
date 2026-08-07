<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Services\Superadmin\ApiTester\TesterCredentialSeeder;
use Illuminate\Database\Seeder;

/**
 * Thin shell seeder for the test.fewaoms.com tenant.
 *
 * Ensures the api-test-tenant (is_system=true) exists with its domain, then
 * delegates the actual user / token / credential / audit work to
 * TesterCredentialSeeder so the same logic is reused by the API tester UI's
 * "Seed tester users" action (Task 6).
 */
class ApiTesterTestTenantSeeder extends Seeder
{
    private const DOMAIN = 'test.fewaoms.com';

    public function run(): void
    {
        $tenant = $this->ensureTenant();
        $tenant->update(['is_system' => true]);

        app(TesterCredentialSeeder::class)->seedFor($tenant);
    }

    private function ensureTenant(): Tenant
    {
        $tenant = Tenant::whereHas('domains', fn ($q) => $q->where('domain', self::DOMAIN))->first();
        if ($tenant) {
            return $tenant;
        }

        $tenant = Tenant::create([
            'id' => 'api-test-tenant',
            'name' => 'API Test Tenant',
            'slug' => 'api-test',
            'status' => 'active',
            'is_system' => true,
            'admin_email' => 'tester@test.fewaoms.com',
            'admin_name' => 'API Test Admin',
        ]);
        $tenant->domains()->create(['domain' => self::DOMAIN]);

        return $tenant;
    }
}
