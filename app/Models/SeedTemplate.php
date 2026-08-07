<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SeedTemplate extends Model
{
    protected $connection = 'central';

    protected $table = 'seed_templates';

    protected $fillable = [
        'name',
        'description',
        'is_default',
        'config',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'config' => 'array',
    ];

    /**
     * Resolve the seeder list for this template, falling back to the default
     * provisioning seeders when none are configured.
     *
     * @return array<int, class-string>
     */
    public function seeders(): array
    {
        $config = $this->config ?? [];
        $seeders = $config['seeders'] ?? [];

        if (! is_array($seeders) || $seeders === []) {
            return self::defaultSeederList();
        }

        return array_values(array_filter($seeders, fn ($s) => is_string($s) && class_exists($s)));
    }

    public static function default(): ?self
    {
        return self::on('central')->where('is_default', true)->orderBy('id')->first();
    }

    /**
     * The seeders the platform falls back to when no template is selected
     * and no template is marked as default. Mirrors the historical list
     * embedded in `ProvisionTenantJob::runSeeders()`.
     *
     * @return array<int, class-string>
     */
    public static function defaultSeederList(): array
    {
        // Production-safe defaults: only seed infrastructure that the app
        // can't function without. DocumentType / RegistrationField are
        // intentionally NOT here — admins create them through the settings
        // UI and assign each to membership types via for_membership_type_ids.
        // Demo/branded content (StaticPages, SeoMeta, PaymentMethod) and
        // dictionary content (BannerSlot) are also omitted; opt back in
        // with a custom SeedTemplate.
        //
        // NOT the place for content a tenant must have UNCONDITIONALLY: this
        // list is a fallback that seeders() skips entirely once a template
        // names its own seeders, and availableSeeders() below is what such a
        // template can choose from. Anything that has to run for every tenant
        // regardless of template belongs in ProvisionTenantJob as its own
        // step — see stepSeedIdCardDefault() and stepSeedUnits().
        return [
            \Database\Seeders\RolesAndPermissionsSeeder::class,
            \Database\Seeders\AppSettingsSeeder::class,
            \Database\Seeders\ThemeSettingsSeeder::class,
            \Database\Seeders\NepalAdministrativeDivisionsSeeder::class,
        ];
    }

    /**
     * The full catalogue of seeders an operator may include in a template.
     * Returns class strings that actually exist on disk so the form does
     * not list dead options.
     *
     * @return array<int, class-string>
     */
    public static function availableSeeders(): array
    {
        $candidates = [
            \Database\Seeders\RolesAndPermissionsSeeder::class,
            \Database\Seeders\AppSettingsSeeder::class,
            \Database\Seeders\ThemeSettingsSeeder::class,
            \Database\Seeders\DocumentTypeSeeder::class,
            \Database\Seeders\RegistrationFieldSeeder::class,
            \Database\Seeders\BannerSlotSeeder::class,
            \Database\Seeders\SeoMetaSeeder::class,
            \Database\Seeders\NepalAdministrativeDivisionsSeeder::class,
            \Database\Seeders\StaticPagesSeeder::class,
            \Database\Seeders\PaymentMethodSeeder::class,
            \Database\Seeders\MembershipTypeSeeder::class,
            \Database\Seeders\PriceCategorySeeder::class,
            \Database\Seeders\NewsAndNoticesSeeder::class,
            \Database\Seeders\BoardMembersSeeder::class,
        ];

        return array_values(array_filter($candidates, fn ($s) => class_exists($s)));
    }
}
