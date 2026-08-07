<?php

namespace App\Services\Tenancy;

use App\Models\Tenant;
use App\Support\Tenancy\TenantPaths;
use Illuminate\Support\Facades\Storage;

class TenantSetupStatus
{
    /**
     * @return array{admin_user: bool, fcm_secret: bool, branding_logo: bool, brand_colors: bool}
     */
    public function checklist(Tenant $tenant): array
    {
        $brandingLogoExists = false;

        // The branding-logo probe needs the tenant filesystem context, but this
        // runs from a `saved` observer that also fires on the very first
        // Tenant::create() — while status is still 'provisioning' and the tenant
        // DB does NOT yet exist. Initializing tenancy there fails mid-bootstrap
        // (DatabaseTenancyBootstrapper can't reach the missing DB), and because
        // stancl flips Tenancy::$initialized to true *before* running the
        // bootstrappers, the paired end() still fires revert() —
        // FilesystemTenancyBootstrapper::revert() then reads its never-populated
        // originalPaths and raises "Undefined array key local/private/public".
        // In a web request Laravel promotes that warning to an ErrorException,
        // 500-ing the whole Tenant::create() and stranding the tenant at
        // 'provisioning' with no domain/job/logs. So only enter the tenant
        // context once the DB is actually there; before that the logo is
        // absent by definition.
        if ($this->tenantDatabaseExists($tenant)) {
            try {
                tenancy()->initialize($tenant);
                $brandingLogoExists = Storage::disk('public')->exists(TenantPaths::brandingLogo());
            } catch (\Throwable $e) {
                // If tenancy can't initialize (e.g., missing DB in tests), treat as missing.
                $brandingLogoExists = false;
            } finally {
                tenancy()->end();
            }
        }

        // Read branding directly from the raw attribute to bypass the getBranding()
        // fallback defaults (which would make brand_colors incorrectly true for fresh tenants).
        $rawBranding = $tenant->getAttribute('branding');
        $rawBranding = is_array($rawBranding) ? $rawBranding : [];

        return [
            'admin_user'    => filled($tenant->admin_email),
            'fcm_secret'    => $tenant->hasSecret('fcm.service_account_json'),
            'branding_logo' => $brandingLogoExists,
            'brand_colors'  => filled(($rawBranding['primary_color'] ?? null)),
        ];
    }

    public function isComplete(Tenant $tenant): bool
    {
        return ! in_array(false, $this->checklist($tenant), true);
    }

    /**
     * Whether this tenant's database has been created yet. Used to gate the
     * tenancy-initializing branding probe so it never runs before the DB
     * exists (see checklist()). Mirrors ProvisionTenantJob::stepCreateDb.
     */
    private function tenantDatabaseExists(Tenant $tenant): bool
    {
        try {
            $config = $tenant->database();

            return $config->manager()->databaseExists($config->getName());
        } catch (\Throwable $e) {
            return false;
        }
    }
}
