<?php

namespace Database\Seeders;

use App\Models\Tenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;

class FirstTenantSeeder extends Seeder
{
    /**
     * Register the existing oms_20 database as Tenant #1.
     *
     * We must prevent stancl's TenantCreated event listeners from running
     * (CreateDatabase, MigrateDatabase, SeedDatabase) because the database
     * already exists with all tables and data.
     */
    public function run(): void
    {
        $existingDb = env('DB_DATABASE', 'oms_20');
        $slug = env('FIRST_TENANT_SLUG', 'org1');
        // For subdomain-based tenants, store just the subdomain part.
        // stancl/tenancy's InitializeTenancyBySubdomain extracts the
        // subdomain from the hostname and looks it up in the domains table.
        // For custom domains, store the full domain instead.
        $domain = $slug;

        if (Tenant::find($slug)) {
            $this->command?->info("Tenant '{$slug}' already exists. Skipping.");

            return;
        }

        // Temporarily disable TenantCreated listeners to prevent
        // CreateDatabase/MigrateDatabase/SeedDatabase from running.
        $existingListeners = Event::getRawListeners()[TenantCreated::class] ?? [];
        Event::forget(TenantCreated::class);

        try {
            $tenant = Tenant::create([
                'id' => $slug,
                'name' => env('FIRST_TENANT_NAME', 'Fewa OMS'),
                'slug' => $slug,
                'status' => 'active',
                'admin_email' => env('FIRST_TENANT_ADMIN_EMAIL', 'admin@fewaoms.com'),
                'admin_name' => env('FIRST_TENANT_ADMIN_NAME', 'Admin'),
                'tenancy_db_name' => $existingDb,
            ]);

            $tenant->domains()->create([
                'domain' => $domain,
                'is_primary' => true,
                'is_verified' => true,
                'ssl_status' => 'active',
            ]);

            $this->command?->info("Tenant '{$slug}' created, pointing to database '{$existingDb}' with domain '{$domain}'.");
        } finally {
            // Re-register the original listeners
            foreach ($existingListeners as $listener) {
                Event::listen(TenantCreated::class, $listener);
            }
        }
    }
}
