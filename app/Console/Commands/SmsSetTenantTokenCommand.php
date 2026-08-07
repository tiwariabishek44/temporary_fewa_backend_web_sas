<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;

/**
 * Set (or --forget) a single tenant's Fewatech Teams SMS bearer token, stored
 * in the encrypted per-tenant secret store as `sms.fewatech.token`.
 *
 * This is the operational primitive for the Aakash -> Fewatech rollout: each
 * SMS-using tenant is a separate Fewatech Teams client with its own wallet +
 * token (minted on the Teams platform), and that token must be present as this
 * tenant secret BEFORE the gateway swap deploys, or SMS fails for the tenant
 * (SmsConfigOverrideProvider overlays the secret onto config('sms.fewatech.token'),
 * and FewatechTeamsSmsClient throws InvalidCredentialsException with no token).
 *
 * The same secret is otherwise set self-serve via the admin Integrations screen
 * (App\Livewire\Admin\Settings\IntegrationsSettingsForm); this command is the
 * headless equivalent for the deploy runner / a superadmin, so tenants can be
 * provisioned in bulk without an admin login.
 *
 * Idempotent: re-running with the same token reports "no change". The token is
 * never echoed back in full (only a masked preview). Prefer --stdin on shared
 * infrastructure so the secret never lands in argv / shell history / process
 * listings.
 *
 * Usage:
 *   php artisan sms:set-tenant-token lak tsk_live_xxxxxxxxxxxxxxxx
 *   printf %s "$TOKEN" | php artisan sms:set-tenant-token lak --stdin
 *   php artisan sms:set-tenant-token lak --forget
 */
class SmsSetTenantTokenCommand extends Command
{
    protected $signature = 'sms:set-tenant-token
        {tenant : Tenant slug or id (tenant keys are UUIDs)}
        {token? : The tsk_live_... bearer token (omit and pass --stdin to read it from standard input)}
        {--stdin : Read the token from STDIN instead of the argument}
        {--forget : Remove the tenant SMS token secret instead of setting it}';

    protected $description = 'Set (or --forget) a tenant\'s Fewatech Teams SMS token secret. Idempotent — safe to re-run.';

    private const SECRET_KEY = 'sms.fewatech.token';

    public function handle(): int
    {
        $tenantRef = (string) $this->argument('tenant');

        $tenant = $this->resolveTenant($tenantRef);
        if ($tenant === null) {
            $this->error("No tenant found for '{$tenantRef}' (tried slug then id).");

            return self::FAILURE;
        }

        $label = $tenant->slug ?? (string) $tenant->id;

        if ((bool) $this->option('forget')) {
            if (! $tenant->hasSecret(self::SECRET_KEY)) {
                $this->info("No change — tenant '{$label}' has no SMS token set.");

                return self::SUCCESS;
            }

            $tenant->forgetSecret(self::SECRET_KEY);
            $this->info("Removed SMS token for tenant '{$label}'.");

            return self::SUCCESS;
        }

        $token = $this->resolveToken();
        if ($token === null || $token === '') {
            $this->error('No token provided. Pass it as an argument or via --stdin.');

            return self::FAILURE;
        }

        if (! str_starts_with($token, 'tsk_live_') || strlen($token) < 12) {
            $this->error('Token does not look like a Fewatech Teams token (expected "tsk_live_" prefix, >= 12 chars). Refusing to store it.');

            return self::FAILURE;
        }

        if ($tenant->getSecret(self::SECRET_KEY) === $token) {
            $this->info(sprintf("No change — tenant '%s' already has this token (%s).", $label, $this->mask($token)));

            return self::SUCCESS;
        }

        $tenant->setSecret(self::SECRET_KEY, $token);

        $this->info(sprintf("Set SMS token %s for tenant '%s' (id %s).", $this->mask($token), $label, $tenant->id));

        return self::SUCCESS;
    }

    private function resolveToken(): ?string
    {
        if ((bool) $this->option('stdin')) {
            $raw = file_get_contents('php://stdin');

            return $raw === false ? null : trim($raw);
        }

        $arg = $this->argument('token');

        return $arg === null ? null : trim((string) $arg);
    }

    private function resolveTenant(string $ref): ?Tenant
    {
        if ($ref === '') {
            return null;
        }

        // Slug first (the normal operator handle), then fall back to the primary
        // key. Tenant keys are UUID strings, so match by key directly rather
        // than guarding on ctype_digit (which would never match a UUID).
        return Tenant::query()->where('slug', $ref)->first()
            ?? Tenant::query()->whereKey($ref)->first();
    }

    /**
     * Show only the prefix + last 2 chars so logs never leak the full token.
     */
    private function mask(string $token): string
    {
        $length = strlen($token);
        if ($length <= 6) {
            return str_repeat('*', $length);
        }

        return substr($token, 0, 9).str_repeat('*', max(0, $length - 11)).substr($token, -2);
    }
}
