<?php

namespace Database\Seeders;

use App\Models\LandingFaq;
use App\Models\LandingPage;
use App\Models\LandingPageSection;
use App\Models\LandingTestimonial;
use Illuminate\Database\Seeder;

class MarketingContentSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedSystemPages();
        $this->seedAboutContent();
        $this->seedContactContent();
        $this->seedTermsContent();
        $this->seedPrivacyContent();
        $this->seedTestimonials();
        $this->seedFaqs();

        $this->command?->info('Seeded marketing content (4 pages, testimonials, FAQs).');
    }

    private function seedSystemPages(): void
    {
        foreach ([
            ['about', 'About FewaOMS'],
            ['contact', 'Contact'],
            ['terms', 'Terms of service'],
            ['privacy', 'Privacy policy'],
        ] as [$slug, $title]) {
            LandingPage::query()->updateOrCreate(
                ['slug' => $slug],
                [
                    'title' => $title,
                    'is_published' => true,
                    'is_system' => true,
                    'sort_order' => 0,
                ],
            );
        }
    }

    private function seedAboutContent(): void
    {
        $page = LandingPage::query()->where('slug', 'about')->first();
        if (! $page) return;

        $this->replaceSections($page->id, [
            [
                'type' => LandingPageSection::TYPE_HERO,
                'sort_order' => 1,
                'content' => [
                    'title' => ['en' => 'Built for organizations that take members seriously', 'ne' => 'सदस्यलाई गम्भीर रूपमा लिने संस्थाहरूका लागि निर्मित'],
                    'body' => ['en' => 'FewaOMS is a multi-tenant platform for cooperatives, associations, and unions. Bilingual, isolated, and ready in minutes.', 'ne' => 'फेवाओएमएस सहकारी, संघ र युनियनका लागि बहु-संस्था प्लेटफर्म हो। द्विभाषी, स्वतन्त्र र मिनेटहरूमा तयार।'],
                ],
            ],
            [
                'type' => LandingPageSection::TYPE_FEATURES,
                'sort_order' => 2,
                'content' => [
                    'items' => [
                        [
                            'title' => ['en' => 'Member-first', 'ne' => 'सदस्य-केन्द्रित'],
                            'body' => ['en' => 'Membership lifecycle, requests, renewals, certificates — all in one place.', 'ne' => 'सदस्यता जीवनचक्र, अनुरोध, नवीकरण, प्रमाणपत्र — सबै एकै ठाउँमा।'],
                        ],
                        [
                            'title' => ['en' => 'Bilingual by design', 'ne' => 'डिजाइनदेखि नै द्विभाषी'],
                            'body' => ['en' => 'Every page, every notification, every certificate — English and Nepali.', 'ne' => 'हरेक पेज, हरेक सूचना, हरेक प्रमाणपत्र — अंग्रेजी र नेपाली।'],
                        ],
                        [
                            'title' => ['en' => 'Real isolation', 'ne' => 'वास्तविक स्वतन्त्रता'],
                            'body' => ['en' => 'Each organization has its own database and storage. Not row-level — actual walls.', 'ne' => 'हरेक संस्थाको आफ्नै डाटाबेस र भण्डारण।'],
                        ],
                    ],
                ],
            ],
            [
                'type' => LandingPageSection::TYPE_CTA,
                'sort_order' => 3,
                'content' => [
                    'title' => ['en' => 'Start your free trial', 'ne' => 'निःशुल्क परीक्षण सुरु गर्नुहोस्'],
                    'body' => ['en' => '14 days free. No credit card. Up and running in minutes.', 'ne' => '१४ दिन निःशुल्क। क्रेडिट कार्ड आवश्यक छैन।'],
                ],
            ],
        ]);
    }

    private function seedContactContent(): void
    {
        $page = LandingPage::query()->where('slug', 'contact')->first();
        if (! $page) return;

        $this->replaceSections($page->id, [
            [
                'type' => LandingPageSection::TYPE_TEXT,
                'sort_order' => 1,
                'content' => [
                    'title' => ['en' => 'Other ways to reach us', 'ne' => 'सम्पर्क गर्ने अन्य तरिकाहरू'],
                    'body' => ['en' => "Email: hello@fewaoms.com\nPhone: +977-1-4XXXXXX\nAddress: Kathmandu, Nepal", 'ne' => "इमेल: hello@fewaoms.com\nफोन: +९७७-१-४XXXXXX\nठेगाना: काठमाडौं, नेपाल"],
                ],
            ],
        ]);
    }

    private function seedTermsContent(): void
    {
        $page = LandingPage::query()->where('slug', 'terms')->first();
        if (! $page) return;

        $this->replaceSections($page->id, [
            [
                'type' => LandingPageSection::TYPE_TEXT,
                'sort_order' => 1,
                'content' => [
                    'title' => ['en' => 'Acceptance of terms', 'ne' => 'नियमहरूको स्वीकृति'],
                    'body' => ['en' => 'By using FewaOMS, you agree to these terms of service. This is placeholder copy — replace before launch.', 'ne' => 'फेवाओएमएस प्रयोग गरेर तपाईं यी नियमहरूमा सहमत हुनुहुन्छ। यो प्लेसहोल्डर हो — सुरुवात अघि प्रतिस्थापन गर्नुहोस्।'],
                ],
            ],
            [
                'type' => LandingPageSection::TYPE_TEXT,
                'sort_order' => 2,
                'content' => [
                    'title' => ['en' => 'Account responsibilities', 'ne' => 'खाता जिम्मेवारीहरू'],
                    'body' => ['en' => 'You are responsible for keeping your credentials safe and for all activity under your account.', 'ne' => 'तपाईं आफ्नो प्रमाणहरू सुरक्षित राख्न र खाता अन्तर्गतका सबै गतिविधिहरूको जिम्मेवार हुनुहुन्छ।'],
                ],
            ],
        ]);
    }

    private function seedPrivacyContent(): void
    {
        $page = LandingPage::query()->where('slug', 'privacy')->first();
        if (! $page) return;

        $this->replaceSections($page->id, [
            [
                'type' => LandingPageSection::TYPE_TEXT,
                'sort_order' => 1,
                'content' => [
                    'title' => ['en' => 'What we collect', 'ne' => 'हामी के सङ्कलन गर्छौं'],
                    'body' => ['en' => 'We collect the data you provide when signing up and using FewaOMS. Member data is stored in your isolated tenant database.', 'ne' => 'साइन अप र फेवाओएमएस प्रयोग गर्दा तपाईंले उपलब्ध गराउनुभएको डेटा हामी सङ्कलन गर्छौं। सदस्य डेटा तपाईंको स्वतन्त्र टेनेन्ट डाटाबेसमा भण्डारण हुन्छ।'],
                ],
            ],
            [
                'type' => LandingPageSection::TYPE_TEXT,
                'sort_order' => 2,
                'content' => [
                    'title' => ['en' => 'How we use it', 'ne' => 'कसरी प्रयोग गर्छौं'],
                    'body' => ['en' => 'To provide the service, communicate with you, and improve the platform. We do not sell data. This is placeholder copy — replace before launch.', 'ne' => 'सेवा उपलब्ध गराउन, सञ्चार गर्न र प्लेटफर्म सुधार गर्न। हामी डेटा बिक्री गर्दैनौं।'],
                ],
            ],
        ]);
    }

    private function seedTestimonials(): void
    {
        $rows = [
            [
                'name' => 'Sita Sharma',
                'organization' => 'Himalayan Cooperative',
                'role' => 'General Secretary',
                'quote' => 'FewaOMS replaced three spreadsheets, two WhatsApp groups, and a printed register. Renewals went from a week to an afternoon.',
                'sort_order' => 1,
                'is_active' => true,
            ],
            [
                'name' => 'Bikash Adhikari',
                'organization' => 'Pokhara Teachers Union',
                'role' => 'President',
                'quote' => 'Bilingual notifications meant our older members actually read what we sent. That alone justified the switch.',
                'sort_order' => 2,
                'is_active' => true,
            ],
            [
                'name' => 'Anjali Rai',
                'organization' => 'Nepal Women in Tech',
                'role' => 'Executive Director',
                'quote' => 'Setup in under an hour, with their team available throughout. The certificate generator alone saves us hours every month.',
                'sort_order' => 3,
                'is_active' => true,
            ],
        ];

        foreach ($rows as $row) {
            LandingTestimonial::query()->updateOrCreate(
                ['name' => $row['name'], 'organization' => $row['organization']],
                $row,
            );
        }
    }

    private function seedFaqs(): void
    {
        $rows = [
            [
                'question' => 'Is there really a 14-day free trial?',
                'answer' => 'Yes — you get full access to your trial plan for 14 days. No credit card required. After the trial, your tenant moves to active billing if you keep going, or pauses if you don\'t.',
                'category' => 'pricing',
                'sort_order' => 1,
            ],
            [
                'question' => 'Can I change plans later?',
                'answer' => 'Absolutely. Email us or use the in-app contact and the platform team will switch you. Plan changes take effect from the next billing period — no proration in this version.',
                'category' => 'pricing',
                'sort_order' => 2,
            ],
            [
                'question' => 'What happens to my data if I cancel?',
                'answer' => 'Your tenant is suspended (not deleted) when you stop paying. Data is kept for 30 days, then archived. Contact us to export anytime in that window.',
                'category' => 'pricing',
                'sort_order' => 3,
            ],
            [
                'question' => 'Do you support Nepali?',
                'answer' => 'Yes — every member-facing page, every notification, and every certificate is bilingual. Members can choose their language; admins can edit both.',
                'category' => 'general',
                'sort_order' => 4,
            ],
            [
                'question' => 'Is my data isolated from other organizations?',
                'answer' => 'Yes — each organization gets its own MySQL database, file storage, and queue. Not row-level filtering. Real database-level walls.',
                'category' => 'general',
                'sort_order' => 5,
            ],
        ];

        foreach ($rows as $row) {
            LandingFaq::query()->updateOrCreate(
                ['question' => $row['question']],
                $row + ['is_active' => true],
            );
        }
    }

    /**
     * Reset sections for a page so re-running the seeder doesn't duplicate.
     */
    private function replaceSections(int $pageId, array $sections): void
    {
        LandingPageSection::query()->where('page_id', $pageId)->delete();
        foreach ($sections as $section) {
            LandingPageSection::create(array_merge([
                'page_id' => $pageId,
                'is_visible' => true,
            ], $section));
        }
    }
}
