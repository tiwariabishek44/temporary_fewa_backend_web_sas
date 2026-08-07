<?php

namespace App\Services\Superadmin\ApiTester;

use App\Models\Tenant;
use App\Models\TenantSecretAudit;
use App\Models\TenantTestCredential;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Seeds three tester users (Superadmin/Staff/Member) with fresh Sanctum
 * tokens into a tenant's database, and upserts the corresponding
 * tenant_test_credentials rows on the central DB.
 *
 * Per-tenant deterministic emails (`tester-<role>@<tenant-slug>.test`)
 * prevent collisions when the same superadmin seeds multiple tenants.
 *
 * Called by:
 *   - database/seeders/ApiTesterTestTenantSeeder.php (artisan path,
 *     test.fewaoms.com only)
 *   - The Livewire "Seed tester users" action on the Tokens tab
 *     (TokensTab — added in Task 6) for an arbitrary picked tenant
 */
class TesterCredentialSeeder
{
    /** @var array<int, array{label: string, role: string}> */
    private const USERS = [
        ['label' => 'Superadmin', 'role' => 'admin'],
        ['label' => 'Staff',      'role' => 'staff'],
        ['label' => 'Member',     'role' => 'member'],
    ];

    /**
     * Seed the three tester users into the given tenant, rotating tokens.
     * Returns the number of credential rows touched (always count(USERS)).
     */
    public function seedFor(Tenant $tenant): int
    {
        tenancy()->initialize($tenant);
        try {
            foreach (self::USERS as $u) {
                $this->ensureTesterUser($tenant, $u);
            }
        } finally {
            tenancy()->end();
        }

        TenantSecretAudit::log(
            tenant: $tenant,
            key: 'tester_credentials',
            action: 'tester_credentials_seeded',
            actorId: optional(auth('superadmin')->user())->id,
            actorType: 'superadmin',
        );

        return count(self::USERS);
    }

    /**
     * @param  array{label: string, role: string}  $u
     */
    private function ensureTesterUser(Tenant $tenant, array $u): void
    {
        $email = sprintf('tester-%s@%s.test', $u['role'], $tenant->slug);

        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => 'API Tester — '.$u['label'],
                'password' => bcrypt(Str::random(32)),
            ]
        );

        // is_admin / is_member / is_active are not mass-assignable — set the
        // tester's role flags explicitly, and only on first creation so a
        // re-run does not re-stamp an existing account (matches firstOrCreate's
        // create-only semantics for these attributes).
        if ($user->wasRecentlyCreated) {
            $user->forceFill([
                'is_admin' => $u['role'] === 'admin',
                'is_member' => $u['role'] === 'member',
                'is_active' => true,
            ])->save();
        }

        // Always rotate tokens on every call so callers get a fresh, working
        // bearer immediately. Idempotency applies to the User/Credential row
        // shape, not the secret material.
        $user->tokens()->delete();
        $token = $user->createToken('api-tester-'.strtolower($u['label']))->plainTextToken;

        TenantTestCredential::updateOrCreate(
            ['tenant_id' => $tenant->id, 'label' => $u['label']],
            [
                'username' => $email,
                'token_encrypted' => $token,
                'last_rotated_at' => now(),
                'is_default' => $u['label'] === 'Staff',
            ]
        );
    }
}
