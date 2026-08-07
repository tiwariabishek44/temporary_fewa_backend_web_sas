<?php

namespace Database\Seeders;

use App\Models\AppSetting;
use App\Support\Settings\Settings;
use Illuminate\Database\Seeder;

class AppSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            'org.name_en' => ['value_string' => 'Fewa Organization Management System'],
            'org.name_ne' => ['value_string' => 'फेवा संगठन व्यवस्थापन प्रणाली'],
            'org.address_en' => ['value_string' => 'New Baneshwor, Kathmandu'],
            'org.address_ne' => ['value_string' => 'नयाँ बानेश्वर, काठमाडौं'],
            'org.phone' => ['value_string' => '+9779705834173'],
            'org.phone_primary' => ['value_string' => '+9779705834173'],
            'org.phone_secondary' => ['value_string' => null],
            'org.email' => ['value_string' => 'info@fewatech.com.np'],
            'org.social.facebook' => ['value_string' => null],
            'org.social.instagram' => ['value_string' => null],
            'org.social.youtube' => ['value_string' => null],
            'org.social.x' => ['value_string' => null],
            'org.social.tiktok' => ['value_string' => null],
            'org.signature.chief_secretary_path' => ['value_string' => null],
            'org.signature.president_path' => ['value_string' => null],
            'org.established_year' => ['value_int' => 1990],
            'i18n.default_locale' => ['value_string' => 'en'],
            'i18n.default_locale_web' => ['value_string' => 'en'],
            'i18n.default_locale_app' => ['value_string' => 'en'],
            'i18n.supported_locales' => ['value_json' => ['en', 'ne']],
            'renewal.invoice_days_before' => ['value_int' => 30],
            'renewal.reminder_days' => ['value_json' => [14, 3, 0]],
            'renewal.grace_days' => ['value_int' => 7],
            'renewal.auto_invoice_on_registration' => ['value_bool' => false],
            'features.enable_push' => ['value_bool' => true],
            'features.enable_sms' => ['value_bool' => false],
            'features.dashboard.show_notices' => ['value_bool' => true],
            'features.dashboard.show_news' => ['value_bool' => true],
            'features.dashboard.show_prices' => ['value_bool' => true],
            'features.dashboard.show_media' => ['value_bool' => true],
            'features.dashboard.show_downloads' => ['value_bool' => true],
            'features.dashboard.show_notifications' => ['value_bool' => true],
            'media.profile_default_path' => ['value_string' => 'placeholders/samle-profile-picture.jpeg'],
            'billing.invoice_auto_due_days' => ['value_int' => 7],
            'banners.allowed_slots' => ['value_json' => [
                'web_home_top',
                'web_notices_sidebar',
                'dashboard_top',
                'app_home_top',
            ]],
            'legal.privacy_url' => ['value_string' => '#'],
            'legal.terms_url' => ['value_string' => '#'],
            'auth.otp_channel' => ['value_string' => 'email'],
            'registration.google_enabled' => ['value_bool' => false],
            'registration.phone_required' => ['value_bool' => true],
            'registration.phone_verification_required' => ['value_bool' => false],
            'registration.profile_completion_required' => ['value_bool' => false],
            'membership.decoupled_registration' => ['value_bool' => true],
            'membership.allow_reapply' => ['value_bool' => true],
            'membership.require_documents' => ['value_bool' => true],
            'membership.auto_approve' => ['value_bool' => false],
            'membership.require_location' => ['value_bool' => false],
            'dashboard.featured_district' => ['value_string' => null],
            'membership.application_terms_text_en' => ['value_string' => null],
            'membership.application_terms_text_ne' => ['value_string' => null],
            // NOTE: do NOT seed `modules.chats` here. `chats` is a CORE module
            // (config/modules.php → default_install: true), and the app_settings
            // mirror has TOP authority in Settings::moduleInstalledState() — it
            // short-circuits before both the `tenant_module` pivot and the config
            // default. A seeded `modules.chats = false` therefore hard-disabled
            // chat for every tenant it touched, and no superadmin sector/module
            // toggle could override it (the superadmin UI writes `module_sector`
            // / `tenant_module`, not this mirror). Symptoms: chat absent from the
            // admin sidebar + /api/v1/chats/* 403. Fixed by
            // 2026_07_14_100000_reconcile_chats_module_mirror. Leaving the key
            // unseeded lets moduleInstalledState() fall through to the manifest.
            //
            // `fund_raiser` stays: its manifest default_install is ALSO false, so
            // the mirror agrees with the config default and gates nothing shut.
            'modules.fund_raiser' => ['value_bool' => false],
            'fundraiser.default_min_donation_npr' => ['value_int' => 100],
        ];

        // org.name_* identify the tenant. Default them to the organisation
        // entered when the tenant was created in the superadmin panel
        // (Tenant::name), not a shared placeholder. tenant() is null when
        // this seeder runs against the central database.
        $tenantName = tenant('name');
        if (is_string($tenantName) && $tenantName !== '') {
            $settings['org.name_en'] = ['value_string' => $tenantName];
            $settings['org.name_ne'] = ['value_string' => $tenantName];
        }

        // firstOrCreate, not updateOrCreate: this seeder supplies DEFAULTS.
        // It backfills newly-added keys on existing tenants, but must never
        // clobber a value an admin has since changed via the settings UI.
        foreach ($settings as $key => $values) {
            AppSetting::query()->firstOrCreate(['key' => $key], $values);
        }

        Settings::flushCache();
    }
}
