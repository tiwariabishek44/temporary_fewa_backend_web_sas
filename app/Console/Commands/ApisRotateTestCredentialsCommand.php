<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\TenantSecretAudit;
use App\Models\TenantTestCredential;
use App\Models\User;
use Illuminate\Console\Command;

class ApisRotateTestCredentialsCommand extends Command
{
    protected $signature = 'apis:rotate-test-credentials
        {--tenant=test.fewaoms.com : Domain of the target tenant}';

    protected $description = 'Revoke and re-mint Sanctum tokens for API tester users';

    public function handle(): int
    {
        $domain = (string) $this->option('tenant');
        $tenant = Tenant::whereHas('domains', fn ($q) => $q->where('domain', $domain))->first();

        if (! $tenant) {
            $this->error("Tenant for domain {$domain} not found.");
            return self::FAILURE;
        }

        $rotated = 0;
        $creds = TenantTestCredential::where('tenant_id', $tenant->id)->get();

        tenancy()->initialize($tenant);
        try {
            foreach ($creds as $cred) {
                $user = User::where('email', $cred->username)->first();
                if (! $user) {
                    $this->warn("User {$cred->username} not found in tenant DB; skipping.");
                    continue;
                }

                $user->tokens()->delete();
                $newToken = $user->createToken('api-tester-'.strtolower($cred->label))->plainTextToken;

                $cred->update([
                    'token_encrypted' => $newToken,
                    'last_rotated_at' => now(),
                ]);

                $rotated++;
            }
        } finally {
            tenancy()->end();
        }

        TenantSecretAudit::create([
            'tenant_id' => $tenant->id,
            'secret_key' => 'tester_credentials',
            'action' => 'tester_credentials_rotated',
            'actor_id' => optional(auth('superadmin')->user())->id,
            'actor_type' => 'superadmin',
            'created_at' => now(),
        ]);

        $this->info("Rotated {$rotated} tester credentials for {$domain}.");
        return self::SUCCESS;
    }
}
