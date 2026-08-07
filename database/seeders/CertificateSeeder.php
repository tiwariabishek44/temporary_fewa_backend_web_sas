<?php

namespace Database\Seeders;

use App\Models\CertificateTemplate;
use App\Models\CertificateTemplateField;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class CertificateSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $template = CertificateTemplate::query()->updateOrCreate(
                ['slug' => 'membership-certificate'],
                [
                    'name' => 'Membership Certificate (Default)',
                    'is_default' => true,
                    'width' => 1600,
                    'height' => 1200,
                    // This seeder runs for EVERY tenant DB (tenancy.seeder_parameters
                    // → DatabaseSeeder → here), so any organization name written
                    // below is stamped onto all 28 tenants' certificates. It used to
                    // ship the founding client's brand — 'मदिरा व्यवसायी संघ, काठमाडौं'
                    // in left.title_ne and 'शाखा काठमाडौं' ("Kathmandu Branch") in
                    // center.tagline_ne — plus the SaaS VENDOR's name in center.heading_*.
                    // All of it printed on other tenants' issued certificates.
                    //
                    // The identity slots are left EMPTY on purpose: Certificates\Renderer
                    // resolves a blank center heading through Settings::orgName(), so each
                    // tenant's certificate carries its OWN name. Do not reintroduce a
                    // literal here — a tenant admin sets its name in Settings, not in code.
                    'header_config' => [
                        'zones' => [
                            'left' => [
                                'title_ne' => '',
                                'subtitle_ne' => '',
                            ],
                            'center' => [
                                'heading_ne' => '',
                                'heading_en' => '',
                                'tagline_ne' => '',
                            ],
                            'right' => [
                                'watermark' => true,
                            ],
                        ],
                    ],
                    'title_config' => [
                        'text_ne' => 'सदस्यता प्रमाण-पत्र',
                        'font_family' => 'NotoSansDevanagari',
                        'size' => 96,
                        'weight' => 700,
                        'gradient' => ['#2E7D32', '#C49B2A', '#795548'],
                    ],
                    'body_config' => [
                        'statement_ne' => 'उपरोक् व्यक्ति/फर्म/कम्पनीलाई यस महासंघको विधान बमोजिम सामान्य सदस्यताको प्रमाण-पत्र प्रदान गरिएको छ।',
                        'line_style' => 'dotted',
                    ],
                    'footer_config' => [
                        'signatures' => [
                            'left' => [
                                'label_ne' => 'सदस्यको हस्ताक्षर',
                            ],
                            'center' => [
                                'label_ne' => 'महासचिव',
                            ],
                            'right' => [
                                'label_ne' => 'अध्यक्ष',
                            ],
                        ],
                        'divider_color' => '#B08968',
                    ],
                    'options_json' => [
                        'background_color' => '#FFFFFF',
                        'border_color' => '#B08968',
                        'statement_alignment' => 'center',
                        'pattern_variant' => 'ribbon-crest',
                    ],
                ]
            );

            $fieldSeeds = [
                [
                    'key' => 'entity_name',
                    'label_ne' => 'व्यक्ति/फर्म वा कम्पनीको नाम',
                    'label_en' => 'Name of Person/Firm/Company',
                    'placeholder_ne' => '.................................',
                    'type' => CertificateTemplateField::TYPE_TEXT_LINE,
                    'order_index' => 1,
                ],
                [
                    'key' => 'address',
                    'label_ne' => 'ठेगाना',
                    'label_en' => 'Registered address',
                    'placeholder_ne' => '.................................',
                    'type' => CertificateTemplateField::TYPE_TEXT_LINE,
                    'order_index' => 2,
                ],
                [
                    'key' => 'proprietor_name',
                    'label_ne' => 'प्रमुख संचालकको नाम',
                    'label_en' => 'Proprietor / Operator',
                    'placeholder_ne' => '.................................',
                    'type' => CertificateTemplateField::TYPE_TEXT_LINE,
                    'order_index' => 3,
                ],
                [
                    'key' => 'issue_date',
                    'label_ne' => 'जारी मिति',
                    'label_en' => 'Issue Date',
                    'type' => CertificateTemplateField::TYPE_DATE,
                    'order_index' => 4,
                    'is_required' => true,
                ],
            ];

            $existingKeys = $template->fields()->pluck('key')->all();

            foreach ($fieldSeeds as $index => $fieldSeed) {
                CertificateTemplateField::query()->updateOrCreate(
                    [
                        'template_id' => $template->id,
                        'key' => $fieldSeed['key'],
                    ],
                    [
                        'label_ne' => Arr::get($fieldSeed, 'label_ne'),
                        'label_en' => Arr::get($fieldSeed, 'label_en'),
                        'placeholder_en' => Arr::get($fieldSeed, 'placeholder_en'),
                        'placeholder_ne' => Arr::get($fieldSeed, 'placeholder_ne'),
                        'type' => Arr::get($fieldSeed, 'type', CertificateTemplateField::TYPE_TEXT_LINE),
                        'is_required' => Arr::get($fieldSeed, 'is_required', true),
                        'order_index' => Arr::get($fieldSeed, 'order_index', $index + 1),
                    ]
                );
            }

            // Remove stale fields if they were previously seeded and no longer present.
            $retain = collect($fieldSeeds)->pluck('key')->all();
            CertificateTemplateField::query()
                ->where('template_id', $template->id)
                ->whereNotIn('key', $retain)
                ->delete();

            // Ensure slug uniqueness and default enforcement (only one default).
            if ($template->is_default) {
                CertificateTemplate::query()
                    ->where('id', '!=', $template->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }
        });
    }
}
