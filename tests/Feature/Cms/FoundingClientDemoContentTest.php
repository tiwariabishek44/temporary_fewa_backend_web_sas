<?php

namespace Tests\Feature\Cms;

use App\Models\AboutPage;
use App\Models\AboutPageFaq;
use App\Models\AboutPageMotto;
use App\Models\AboutPageValue;
use App\Models\Associate;
use App\Models\AssociateType;
use App\Models\HomePage;
use App\Models\HomePageStat;
use App\Support\Content\FoundingClientDemoContent;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Covers the de-branding writer behind the
 * 2026_07_17_120000_debrand_founding_client_demo_content tenant migration.
 *
 * The migration itself no-ops unless tenancy is initialized (it runs per-tenant
 * under tenants:migrate), so — exactly as the GuestCtaDefault precedent does —
 * the logic is exercised directly against the support class here, against this
 * suite's own tenant connection.
 */
class FoundingClientDemoContentTest extends TestCase
{
    use RefreshDatabase;

    private function seedBrandedHomePage(): HomePage
    {
        return HomePage::factory()->create([
            'president_name_en' => 'Ganesh Prasad Shrestha',
            'president_name_ne' => 'गणेश प्रसाद श्रेष्ठ',
        ]);
    }

    public function test_it_scrubs_the_seeded_real_president_name_from_an_existing_tenant(): void
    {
        $page = $this->seedBrandedHomePage();

        FoundingClientDemoContent::debrandCurrentTenant();

        $page = $page->fresh();
        $this->assertSame('President Name', $page->president_name_en);
        $this->assertSame('अध्यक्षको नाम', $page->president_name_ne);

        // The real individual's name must be gone from the tenant entirely.
        $this->assertSame(
            0,
            HomePage::query()->where('president_name_en', 'Ganesh Prasad Shrestha')->count()
        );
        $this->assertSame(
            0,
            HomePage::query()->where('president_name_ne', 'गणेश प्रसाद श्रेष्ठ')->count()
        );
    }

    public function test_it_writes_through_to_the_canonical_json_base(): void
    {
        $page = $this->seedBrandedHomePage();

        FoundingClientDemoContent::debrandCurrentTenant();

        // Proves the write went into the JSON base (not a doomed attempt at the
        // read-only generated column) and that the untouched locale survived.
        $this->assertSame(
            ['en' => 'President Name', 'ne' => 'अध्यक्षको नाम'],
            $page->fresh()->translations('president_name')
        );
    }

    public function test_it_replaces_liquor_associate_names_and_logo_alts(): void
    {
        $type = AssociateType::factory()->create();

        foreach ([
            ['Kathmandu Distillers', 'काठमाडौँ डिस्टिलर्स', 'Partner Organization One', 'साझेदार संस्था एक'],
            ['Valley Spirits', 'भ्याली स्पिरिट्स', 'Partner Organization Two', 'साझेदार संस्था दुई'],
            ['Everest Imports', 'एभरेस्ट इम्पोर्ट्स', 'Partner Organization Three', 'साझेदार संस्था तीन'],
        ] as [$oldEn, $oldNe, $newEn, $newNe]) {
            $associate = Associate::factory()->create([
                'associate_type_id' => $type->id,
                'name_en' => $oldEn,
                'name_ne' => $oldNe,
                'logo_alt_en' => $oldEn.' logo',
                'logo_alt_ne' => $oldNe.' लोगो',
            ]);

            FoundingClientDemoContent::debrandCurrentTenant();

            $associate = $associate->fresh();
            $this->assertSame($newEn, $associate->name_en);
            $this->assertSame($newNe, $associate->name_ne);
            $this->assertSame('Partner organization logo', $associate->logo_alt_en);
            $this->assertSame('साझेदार संस्थाको लोगो', $associate->logo_alt_ne);
        }
    }

    public function test_it_replaces_the_liquor_motto_stat_value_and_faq_copy(): void
    {
        $about = AboutPage::factory()->create();

        $stat = HomePageStat::factory()->create([
            'home_page_id' => HomePage::factory()->create()->id,
            'description_en' => 'Active retailers',
            'description_ne' => 'सक्रिय खुद्रा व्यवसाय',
        ]);

        $motto = AboutPageMotto::factory()->create([
            'about_page_id' => $about->id,
            'title_en' => 'Responsible Distribution',
            'title_ne' => 'जिम्मेवार वितरण',
            'description_en' => 'We advocate for policies and practices that keep distribution safe, traceable, and compliant.',
            'description_ne' => 'हाम्रा अभ्यासहरू सुरक्षित, ट्रेसयोग्य र अनुपालनमा राख्न नीति तथा मापदण्डमा जोड दिन्छौं।',
        ]);

        $value = AboutPageValue::query()->create([
            'about_page_id' => $about->id,
            'value_en' => 'Transparency in pricing and distribution',
            'value_ne' => 'मूल्य र वितरणमा पारदर्शिता',
            'order_index' => 10,
        ]);

        $faq = AboutPageFaq::factory()->create([
            'about_page_id' => $about->id,
            'answer_en' => 'Licensed distributors and retailers within the Kathmandu region are eligible to apply subject to documentation.',
            'answer_ne' => 'काठमाडौँ क्षेत्रमा रहेका लाइसेन्स प्राप्त वितरक र खुद्राविक्रेता आवश्यक कागजातसहित सदस्यता आवेदन दिन योग्य छन्।',
        ]);

        FoundingClientDemoContent::debrandCurrentTenant();

        $this->assertSame('Active members', $stat->fresh()->description_en);
        $this->assertSame('सक्रिय सदस्य', $stat->fresh()->description_ne);

        $this->assertSame('Responsible Operations', $motto->fresh()->title_en);
        $this->assertSame('जिम्मेवार संचालन', $motto->fresh()->title_ne);
        $this->assertSame(
            'We advocate for policies and practices that keep our members’ operations safe, traceable, and compliant.',
            $motto->fresh()->description_en
        );

        $this->assertSame('Transparency in pricing and services', $value->fresh()->value_en);
        $this->assertSame('मूल्य र सेवामा पारदर्शिता', $value->fresh()->value_ne);

        $this->assertSame(
            'Eligible individuals and organizations may apply subject to the required documentation and the association’s membership criteria.',
            $faq->fresh()->answer_en
        );
        $this->assertSame(
            'योग्य व्यक्ति तथा संस्थाहरूले आवश्यक कागजात र संघको सदस्यता मापदण्ड अनुसार आवेदन दिन सक्छन्।',
            $faq->fresh()->answer_ne
        );
    }

    public function test_re_running_is_a_no_op(): void
    {
        $page = $this->seedBrandedHomePage();

        $first = FoundingClientDemoContent::debrandCurrentTenant();
        $this->assertGreaterThan(0, $first);

        $afterFirst = $page->fresh()->updated_at;

        $second = FoundingClientDemoContent::debrandCurrentTenant();

        $this->assertSame(0, $second, 'Re-running must match nothing and write nothing.');
        $this->assertSame('President Name', $page->fresh()->president_name_en);
        $this->assertEquals($afterFirst, $page->fresh()->updated_at, 'A no-op pass must not bump timestamps.');
    }

    public function test_it_leaves_tenant_customised_content_untouched(): void
    {
        // A tenant that already replaced the seeded demo copy with its own must
        // not be clobbered — the where() targets only the verbatim seeded value.
        $page = HomePage::factory()->create([
            'president_name_en' => 'Our Own Elected Chairperson',
            'president_name_ne' => 'हाम्रो अध्यक्ष',
        ]);

        $applied = FoundingClientDemoContent::debrandCurrentTenant();

        $this->assertSame(0, $applied);
        $this->assertSame('Our Own Elected Chairperson', $page->fresh()->president_name_en);
        $this->assertSame('हाम्रो अध्यक्ष', $page->fresh()->president_name_ne);
    }

    public function test_no_replacement_target_reintroduces_a_known_bad_string(): void
    {
        $bad = [
            'Ganesh Prasad Shrestha',
            'गणेश प्रसाद श्रेष्ठ',
            'Kathmandu Distillers',
            'Valley Spirits',
            'Everest Imports',
            'Responsible Distribution',
        ];

        foreach (FoundingClientDemoContent::replacements() as $columns) {
            foreach ($columns as $pairs) {
                foreach ($pairs as $new) {
                    foreach ($bad as $needle) {
                        $this->assertStringNotContainsString($needle, $new);
                    }
                }
            }
        }
    }
}
