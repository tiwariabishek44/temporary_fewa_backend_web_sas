<?php

namespace App\Providers;

use App\Support\Settings\Settings;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * Applies admin-configurable mail settings on top of the env defaults.
 *
 * Reads `mail.*` keys from {@see Settings} (AppSetting-backed) and the
 * write-only password from the per-tenant secret store. Any setting that is
 * not present leaves the underlying config (and therefore the env fallback)
 * untouched, so a fresh install with no AppSetting rows behaves exactly like
 * before this provider existed.
 *
 * Closes T13-001 follow-up: ops can now rotate SMTP credentials from the
 * admin UI without editing env/.env.production.
 */
class MailConfigOverrideProvider extends ServiceProvider
{
    public function boot(): void
    {
        try {
            $this->applyOverrides();
        } catch (Throwable) {
            // Never let a settings-table issue prevent boot. Mail still works
            // off of env defaults; this provider is purely additive.
        }
    }

    private function applyOverrides(): void
    {
        $mailer = Settings::get('mail.mailer');
        if (filled($mailer)) {
            config(['mail.default' => $mailer]);
        }

        $host = Settings::get('mail.host');
        if (filled($host)) {
            config(['mail.mailers.smtp.host' => $host]);
        }

        $port = Settings::get('mail.port');
        if ($port !== null && $port !== '') {
            config(['mail.mailers.smtp.port' => (int) $port]);
        }

        $encryption = Settings::get('mail.encryption');
        if (filled($encryption)) {
            // "null" string from the dropdown means "no encryption".
            config([
                'mail.mailers.smtp.encryption' => $encryption === 'null' ? null : $encryption,
            ]);
        }

        $username = Settings::get('mail.username');
        if (filled($username)) {
            config(['mail.mailers.smtp.username' => $username]);
        }

        $fromAddress = Settings::get('mail.from_address');
        if (filled($fromAddress)) {
            config(['mail.from.address' => $fromAddress]);
        }

        $fromName = Settings::get('mail.from_name');
        if (filled($fromName)) {
            config(['mail.from.name' => $fromName]);
        }

        // Password lives in the per-tenant secret store (same pattern as the
        // FCM service-account credential). Falls back to env-supplied
        // password if no secret has been written.
        $tenant = function_exists('tenant') ? tenant() : null;
        if ($tenant !== null && method_exists($tenant, 'getSecret')) {
            $password = $tenant->getSecret('mail.password');
            if (filled($password)) {
                config(['mail.mailers.smtp.password' => $password]);
            }
        }
    }
}
