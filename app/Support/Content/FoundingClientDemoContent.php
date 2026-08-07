<?php

declare(strict_types=1);

namespace App\Support\Content;

use App\Models\AboutPageFaq;
use App\Models\AboutPageMotto;
use App\Models\AboutPageValue;
use App\Models\Associate;
use App\Models\HomePage;
use App\Models\HomePageStat;
use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * De-brands the founding client's (LAK — a liquor association) demo content out
 * of the CMS rows that `StaticPagesSeeder` planted on every tenant.
 *
 * ## Why this exists
 *
 * `StaticPagesSeeder` ran for every provisioned tenant and seeded the founding
 * client's own copy: liquor associate names, a "Responsible Distribution" motto,
 * distribution/retailer wording — and, most importantly, a REAL NAMED INDIVIDUAL
 * as the president of every tenant's home page. That name is personal data of a
 * person with no relationship to any other tenant, so removing it is a privacy
 * fix, not a cosmetic one.
 *
 * The seeder itself has been de-branded for FUTURE tenants, but its `exists()`
 * guards mean already-provisioned tenants keep the old rows forever. This class
 * is the remediation for those EXISTING tenants and is driven by a tenant data
 * migration.
 *
 * ## Targeting strategy: surgical, not blind
 *
 * Every replacement is keyed on the EXACT string the old seeder wrote. A tenant
 * that has since edited the field through the CMS no longer matches and is left
 * completely untouched — we only ever reclaim rows still holding the verbatim
 * seeded value. This also makes the whole operation idempotent for free: after
 * the first pass nothing matches the old value, so re-running is a no-op.
 *
 * ## Why models and not a bulk query-builder update
 *
 * Every `_en`/`_ne` column below is a **STORED GENERATED** column derived from a
 * canonical JSON base (`president_name = {"en": ..., "ne": ...}`). MySQL rejects
 * a direct write to a generated column, so `Model::where(...)->update([...])`
 * and `DB::table(...)->update([...])` would BOTH fail — they bypass the model
 * and thus `HasTranslatableJson`, which is what routes a `president_name_en`
 * write into the JSON base. We therefore fetch and `save()` each row so the
 * trait's `setAttribute()` router runs. Matching (`where('president_name_en',
 * ...)`) is still done on the generated column, which is real and indexed.
 *
 * @see HasTranslatableJson
 */
class FoundingClientDemoContent
{
    /**
     * The verbatim old-seeder value → de-branded replacement, per model and
     * per generated suffix column.
     *
     * The replacement values are copied verbatim from the de-branded
     * `StaticPagesSeeder`, so a migrated tenant and a freshly-provisioned tenant
     * converge on byte-identical content.
     *
     * @return array<class-string<Model>, array<string, array<string, string>>>
     */
    public static function replacements(): array
    {
        return [
            HomePage::class => [
                // PRIVACY: a real, named individual seeded as every tenant's president.
                'president_name_en' => [
                    'Ganesh Prasad Shrestha' => 'President Name',
                ],
                'president_name_ne' => [
                    'गणेश प्रसाद श्रेष्ठ' => 'अध्यक्षको नाम',
                ],
            ],

            HomePageStat::class => [
                'description_en' => [
                    'Active retailers' => 'Active members',
                ],
                'description_ne' => [
                    'सक्रिय खुद्रा व्यवसाय' => 'सक्रिय सदस्य',
                ],
            ],

            Associate::class => [
                'name_en' => [
                    'Kathmandu Distillers' => 'Partner Organization One',
                    'Valley Spirits' => 'Partner Organization Two',
                    'Everest Imports' => 'Partner Organization Three',
                ],
                'name_ne' => [
                    'काठमाडौँ डिस्टिलर्स' => 'साझेदार संस्था एक',
                    'भ्याली स्पिरिट्स' => 'साझेदार संस्था दुई',
                    'एभरेस्ट इम्पोर्ट्स' => 'साझेदार संस्था तीन',
                ],
                'logo_alt_en' => [
                    'Kathmandu Distillers logo' => 'Partner organization logo',
                    'Valley Spirits logo' => 'Partner organization logo',
                    'Everest Imports logo' => 'Partner organization logo',
                ],
                'logo_alt_ne' => [
                    'काठमाडौँ डिस्टिलर्स लोगो' => 'साझेदार संस्थाको लोगो',
                    'भ्याली स्पिरिट्स लोगो' => 'साझेदार संस्थाको लोगो',
                    'एभरेस्ट इम्पोर्ट्स लोगो' => 'साझेदार संस्थाको लोगो',
                ],
            ],

            AboutPageMotto::class => [
                'title_en' => [
                    'Responsible Distribution' => 'Responsible Operations',
                ],
                'title_ne' => [
                    'जिम्मेवार वितरण' => 'जिम्मेवार संचालन',
                ],
                'description_en' => [
                    'We advocate for policies and practices that keep distribution safe, traceable, and compliant.' => 'We advocate for policies and practices that keep our members’ operations safe, traceable, and compliant.',
                ],
                'description_ne' => [
                    'हाम्रा अभ्यासहरू सुरक्षित, ट्रेसयोग्य र अनुपालनमा राख्न नीति तथा मापदण्डमा जोड दिन्छौं।' => 'सदस्यहरूको संचालन सुरक्षित, ट्रेसयोग्य र अनुपालनमा राख्न नीति तथा मापदण्डमा जोड दिन्छौं।',
                ],
            ],

            AboutPageValue::class => [
                'value_en' => [
                    'Transparency in pricing and distribution' => 'Transparency in pricing and services',
                    'Ethical partnership with suppliers and retailers' => 'Ethical partnership with members and suppliers',
                ],
                'value_ne' => [
                    'मूल्य र वितरणमा पारदर्शिता' => 'मूल्य र सेवामा पारदर्शिता',
                    'आपूर्तिकर्ता र खुद्राविक्रेतासँग नैतिक साझेदारी' => 'सदस्य र आपूर्तिकर्तासँग नैतिक साझेदारी',
                ],
            ],

            AboutPageFaq::class => [
                'answer_en' => [
                    'Licensed distributors and retailers within the Kathmandu region are eligible to apply subject to documentation.' => 'Eligible individuals and organizations may apply subject to the required documentation and the association’s membership criteria.',
                ],
                'answer_ne' => [
                    'काठमाडौँ क्षेत्रमा रहेका लाइसेन्स प्राप्त वितरक र खुद्राविक्रेता आवश्यक कागजातसहित सदस्यता आवेदन दिन योग्य छन्।' => 'योग्य व्यक्ति तथा संस्थाहरूले आवश्यक कागजात र संघको सदस्यता मापदण्ड अनुसार आवेदन दिन सक्छन्।',
                ],
            ],
        ];
    }

    /**
     * Rewrite every still-seeded founding-client value on the CURRENTLY
     * CONNECTED tenant database.
     *
     * Safe to call repeatedly: the second pass matches nothing.
     *
     * @return int the number of field-level replacements applied
     */
    public static function debrandCurrentTenant(): int
    {
        $applied = 0;

        foreach (self::replacements() as $modelClass => $columns) {
            /** @var Model $probe */
            $probe = new $modelClass;
            $schema = Schema::connection($probe->getConnectionName());
            $table = $probe->getTable();

            // A tenant may legitimately lack the table (module never installed,
            // or the migration replays on a partially-built DB).
            if (! $schema->hasTable($table)) {
                continue;
            }

            foreach ($columns as $column => $pairs) {
                if (! $schema->hasColumn($table, $column)) {
                    continue;
                }

                foreach ($pairs as $old => $new) {
                    $rows = $modelClass::query()->where($column, (string) $old)->get();

                    foreach ($rows as $row) {
                        // Routed into the JSON base by HasTranslatableJson; a
                        // bulk ->update() here would hit the read-only
                        // generated column and throw.
                        $row->{$column} = $new;
                        $row->save();
                        $applied++;
                    }
                }
            }
        }

        return $applied;
    }
}
