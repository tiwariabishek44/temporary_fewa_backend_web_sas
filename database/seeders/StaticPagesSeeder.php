<?php

namespace Database\Seeders;

use App\Models\AboutPage;
use App\Models\AssociateType;
use App\Models\ContactPage;
use App\Models\HomePage;
use App\Models\PrivacyPolicyPage;
use App\Models\TermsPage;
use Illuminate\Database\Seeder;

class StaticPagesSeeder extends Seeder
{
    private const BANNER_PLACEHOLDER = 'placeholders/600_100_paceholder.png';

    public function run(): void
    {
        $this->seedHomePage();
        $this->seedAboutPage();
        $this->seedPrivacyPolicyPage();
        $this->seedTermsPage();
        $this->seedContactPage();
    }

    private function seedHomePage(): void
    {
        if (HomePage::query()->exists()) {
            return;
        }

        $page = HomePage::query()->create([
            'who_title_en' => 'Who We Are',
            'who_title_ne' => 'हाम्रो बारे',
            'who_subtitle_en' => 'Serving our member community',
            'who_subtitle_ne' => 'हाम्रो सदस्य समुदायको सेवामा',
            'who_description_en' => 'Our organization unites members, partners, and stakeholders to promote compliance, responsible operations, and stronger community impact.',
            'who_description_ne' => 'हाम्रो संगठनले सदस्य, साझेदार र सरोकारवालालाई एकै ठाउँमा ल्याई अनुपालन, जिम्मेवार संचालन र सामुदायिक प्रभाव बलियो बनाउँछ।',
            'who_image_path' => self::BANNER_PLACEHOLDER,
            'who_image_alt_en' => 'Association members',
            'who_image_alt_ne' => 'संघका सदस्यहरू',
            'president_title_en' => 'President Message',
            'president_title_ne' => 'अध्यक्षको सन्देश',
            'president_subtitle_en' => 'Dear friends and well-wishers,',
            'president_subtitle_ne' => 'प्रिय साथी र शुभेच्छुकहरू,',
            'president_body_en' => "Together we can keep the industry transparent, compliant, and member-first.\nThank you for supporting the association.",
            'president_body_ne' => "हामी सबै मिलेर उद्योगलाई पारदर्शी, नियमनअनुसार र सदस्यमुखी राख्न सक्छौं।\nसंघलाई निरन्तर समर्थन दिइरहनुभएकोमा धन्यवाद।",
            'president_photo_path' => self::BANNER_PLACEHOLDER,
            // Placeholder only — never seed a real, named individual here: this
            // row lands on every tenant's home page until an admin edits it.
            'president_name_en' => 'President Name',
            'president_name_ne' => 'अध्यक्षको नाम',
            'president_position_en' => 'President',
            'president_position_ne' => 'अध्यक्ष',
            'associates_title_en' => 'Our Associates',
            'associates_title_ne' => 'हाम्रो साझेदार',
            'associates_subtitle_en' => 'Trusted partners supporting our mission',
            'associates_subtitle_ne' => 'हाम्रो मिशनमा साथ दिने भरोसायुक्त साझेदार',
            'latest_news_title_en' => 'Latest News',
            'latest_news_title_ne' => 'नवीनतम समाचार',
            'latest_news_cta_en' => 'View all news',
            'latest_news_cta_ne' => 'सबै समाचार हेर्नुहोस्',
            'latest_news_limit' => 3,
            'is_published' => true,
        ]);

        $page->stats()->createMany([
            [
                'stat_value' => '245+',
                'description_en' => 'Active members',
                'description_ne' => 'सक्रिय सदस्य',
                'order_index' => 10,
                'is_active' => true,
            ],
            [
                'stat_value' => '38',
                'description_en' => 'Municipal wards served',
                'description_ne' => 'सेवा पुगेका वडा',
                'order_index' => 20,
                'is_active' => true,
            ],
            [
                'stat_value' => '12',
                'description_en' => 'Policy initiatives',
                'description_ne' => 'नीति पहलहरू',
                'order_index' => 30,
                'is_active' => true,
            ],
        ]);

        $page->banners()->createMany([
            [
                'title_en' => 'Compliance-first operations',
                'title_ne' => 'अनुपालन-केन्द्रित संचालन',
                'image_path' => self::BANNER_PLACEHOLDER,
                'image_alt_en' => 'Compliance banner',
                'image_alt_ne' => 'अनुपालन ब्यानर',
                'click_url' => null,
                'weight' => 100,
                'order_index' => 10,
                'is_active' => true,
            ],
            [
                'title_en' => 'Renewal portal launching soon',
                'title_ne' => 'नवीकरण पोर्टल छिट्टै सुरु हुँदैछ',
                'image_path' => self::BANNER_PLACEHOLDER,
                'image_alt_en' => 'Renewal portal teaser',
                'image_alt_ne' => 'नवीकरण पोर्टल टिजर',
                'click_url' => null,
                'weight' => 90,
                'order_index' => 20,
                'is_active' => true,
            ],
        ]);

        $this->seedAssociates();
    }

    private function seedAssociates(): void
    {
        if (AssociateType::query()->exists()) {
            return;
        }

        // Default "Partners" type, placed on the home page section (mirrors the
        // legacy behaviour where home associates rendered in the home section).
        $type = AssociateType::query()->create([
            'name_en' => 'Partners',
            'name_ne' => 'साझेदार',
            'description_en' => 'Trusted partners supporting our mission',
            'description_ne' => 'हाम्रो मिशनमा साथ दिने भरोसायुक्त साझेदार',
            'placement' => 'home_section',
            'is_active' => true,
            'order_index' => 100,
        ]);

        // Sector-neutral sample rows. These are demo placeholders every tenant is
        // expected to replace from the CMS — they must never carry the founding
        // client's (liquor) industry branding into another tenant's site.
        $type->associates()->createMany([
            [
                'name_en' => 'Partner Organization One',
                'name_ne' => 'साझेदार संस्था एक',
                'logo_path' => self::BANNER_PLACEHOLDER,
                'logo_alt_en' => 'Partner organization logo',
                'logo_alt_ne' => 'साझेदार संस्थाको लोगो',
                'link_url' => null,
                'order_index' => 10,
                'is_active' => true,
            ],
            [
                'name_en' => 'Partner Organization Two',
                'name_ne' => 'साझेदार संस्था दुई',
                'logo_path' => self::BANNER_PLACEHOLDER,
                'logo_alt_en' => 'Partner organization logo',
                'logo_alt_ne' => 'साझेदार संस्थाको लोगो',
                'link_url' => null,
                'order_index' => 20,
                'is_active' => true,
            ],
            [
                'name_en' => 'Partner Organization Three',
                'name_ne' => 'साझेदार संस्था तीन',
                'logo_path' => self::BANNER_PLACEHOLDER,
                'logo_alt_en' => 'Partner organization logo',
                'logo_alt_ne' => 'साझेदार संस्थाको लोगो',
                'link_url' => null,
                'order_index' => 30,
                'is_active' => true,
            ],
        ]);
    }

    private function seedAboutPage(): void
    {
        if (AboutPage::query()->exists()) {
            return;
        }

        $page = AboutPage::query()->create([
            'banner_title_en' => 'About Us',
            'banner_title_ne' => 'हाम्रो बारे',
            'banner_subtitle_en' => 'Get to know our organization',
            'banner_subtitle_ne' => 'हाम्रो संगठनका बारेमा जान्नुहोस्',
            'banner_image_path' => self::BANNER_PLACEHOLDER,
            'story_title_en' => 'Our Story',
            'story_title_ne' => 'हाम्रो कथा',
            'story_body_en' => 'Founded to unite and empower our members, the organization focuses on responsible operations, transparent management, and compliance support for all stakeholders.',
            'story_body_ne' => 'सदस्यहरूलाई एक जुट गरी सक्षम बनाउन र जिम्मेवार संचालन, पारदर्शी व्यवस्थापन तथा सबै सरोकारवालाको अनुपालन सहयोगमा केन्द्रित भई संगठन स्थापना गरिएको हो।',
            'story_image_path' => self::BANNER_PLACEHOLDER,
            'story_image_alt_en' => 'Association gathering',
            'story_image_alt_ne' => 'संघको गतिविधि',
        ]);

        $page->mottos()->createMany([
            [
                'title_en' => 'Responsible Operations',
                'title_ne' => 'जिम्मेवार संचालन',
                'description_en' => 'We advocate for policies and practices that keep our members’ operations safe, traceable, and compliant.',
                'description_ne' => 'सदस्यहरूको संचालन सुरक्षित, ट्रेसयोग्य र अनुपालनमा राख्न नीति तथा मापदण्डमा जोड दिन्छौं।',
                'order_index' => 10,
            ],
            [
                'title_en' => 'Member First',
                'title_ne' => 'सदस्य पहिलो',
                'description_en' => 'Every decision focuses on making membership simpler—from onboarding to renewals.',
                'description_ne' => 'दर्तादेखि नवीकरणसम्म सदस्यताको प्रक्रिया सरल बनाउने हाम्रो प्रमुख प्राथमिकता हो।',
                'order_index' => 20,
            ],
            [
                'title_en' => 'Community Impact',
                'title_ne' => 'समुदाय प्रभाव',
                'description_en' => 'We collaborate with government and partners to uplift the industry responsibly.',
                'description_ne' => 'सरकार र साझेदारहरूसँग सहकार्य गर्दै उद्योगलाई जिम्मेवारीपूर्वक उकास्छौं।',
                'order_index' => 30,
            ],
        ]);

        $page->values()->createMany([
            [
                'value_en' => 'Transparency in pricing and services',
                'value_ne' => 'मूल्य र सेवामा पारदर्शिता',
                'order_index' => 10,
            ],
            [
                'value_en' => 'Ethical partnership with members and suppliers',
                'value_ne' => 'सदस्य र आपूर्तिकर्तासँग नैतिक साझेदारी',
                'order_index' => 20,
            ],
            [
                'value_en' => 'Continuous learning and compliance support',
                'value_ne' => 'निरन्तर सिकाइ र अनुपालन सहयोग',
                'order_index' => 30,
            ],
        ]);

        $page->faqs()->createMany([
            [
                'question_en' => 'Who can apply for membership?',
                'question_ne' => 'सदस्यता को-कोले लिन सक्छ?',
                'answer_en' => 'Eligible individuals and organizations may apply subject to the required documentation and the association’s membership criteria.',
                'answer_ne' => 'योग्य व्यक्ति तथा संस्थाहरूले आवश्यक कागजात र संघको सदस्यता मापदण्ड अनुसार आवेदन दिन सक्छन्।',
                'order_index' => 10,
            ],
            [
                'question_en' => 'How do renewals work?',
                'question_ne' => 'नवीकरण कसरी हुन्छ?',
                'answer_en' => 'Renewal invoices are issued 30 days before expiry with reminders via SMS and push notifications.',
                'answer_ne' => 'नवीकरण इनभ्वाइस म्याद समाप्त हुनुभन्दा ३० दिन पहिले जारी हुन्छ र एसएमएस तथा पुष सूचनाबाट सम्झाइन्छ।',
                'order_index' => 20,
            ],
        ]);
    }

    private function seedPrivacyPolicyPage(): void
    {
        if (PrivacyPolicyPage::query()->exists()) {
            return;
        }

        $page = PrivacyPolicyPage::query()->create([
            'banner_title_en' => 'Privacy Policy',
            'banner_title_ne' => 'गोपनीयता नीति',
            'banner_subtitle_en' => 'How we collect, use, and protect member information.',
            'banner_subtitle_ne' => 'हामी सदस्यको जानकारी कसरी सङ्कलन, उपयोग र संरक्षण गर्छौं।',
            'banner_image_path' => self::BANNER_PLACEHOLDER,
        ]);

        $page->sections()->createMany([
            [
                'title_en' => 'Information We Collect',
                'title_ne' => 'हामीले सङ्कलन गर्ने जानकारी',
                'body_en' => 'Membership onboarding requires identity proofs, business documents, and compliance certificates that you submit securely through the portal.',
                'body_ne' => 'सदस्यता दर्ताका लागि तपाईंले पोर्टलमार्फत सुरक्षित रूपमा पेश गर्ने परिचय पत्र, व्यवसाय कागजात र अनुपालन प्रमाणहरू हामी सङ्कलन गर्छौं।',
                'order_index' => 10,
            ],
            [
                'title_en' => 'How Data Is Used',
                'title_ne' => 'डेटा कसरी प्रयोग हुन्छ',
                'body_en' => 'We use your data to process membership approvals, renewals, invoicing, and critical notices related to association governance.',
                'body_ne' => 'हामी तपाईंको डेटा सदस्यता स्वीकृति, नवीकरण, इनभ्वाइस र संघ सम्बन्धी महत्वपूर्ण सूचनाहरूका लागि प्रयोग गर्छौं।',
                'order_index' => 20,
            ],
            [
                'title_en' => 'Data Protection',
                'title_ne' => 'डेटा संरक्षण',
                'body_en' => 'Access to personal data is limited to authorized officers. Files are stored securely with role-based permissions.',
                'body_ne' => 'व्यक्तिगत डेटा पहुँच अधिकृत अधिकारीहरू सीमित छन्। फाइलहरू भूमिका-आधारित अनुमति सहित सुरक्षित रूपमा भण्डारण हुन्छन्।',
                'order_index' => 30,
            ],
        ]);
    }

    private function seedTermsPage(): void
    {
        if (TermsPage::query()->exists()) {
            return;
        }

        $page = TermsPage::query()->create([
            'banner_title_en' => 'Terms & Conditions',
            'banner_title_ne' => 'नियम र सर्तहरू',
            'banner_subtitle_en' => 'Membership obligations and platform usage rules.',
            'banner_subtitle_ne' => 'सदस्यता दायित्व र प्रणाली प्रयोगका नियमहरू।',
            'banner_image_path' => self::BANNER_PLACEHOLDER,
        ]);

        $page->sections()->createMany([
            [
                'title_en' => 'Membership Eligibility',
                'title_ne' => 'सदस्यता पात्रता',
                'body_en' => 'Applicants must maintain valid government licenses and adhere to the association’s compliance standards.',
                'body_ne' => 'आवेदकले वैध सरकारी लाइसेन्स राख्नुपर्छ र संघका अनुपालन मापदण्ड पालना गर्नुपर्छ।',
                'order_index' => 10,
            ],
            [
                'title_en' => 'Payment Terms',
                'title_ne' => 'भुक्तानी सर्तहरू',
                'body_en' => 'Invoices are payable within the stated due date. Late payments may incur penalties as decided by the board.',
                'body_ne' => 'इनभ्वाइस तोकिएको म्यादभित्र भुक्तानी गर्नुपर्छ। ढिला भुक्तानीमा बोर्डले तोकेको सजाय लाग्न सक्छ।',
                'order_index' => 20,
            ],
            [
                'title_en' => 'Platform Usage',
                'title_ne' => 'प्लेटफर्म प्रयोग',
                'body_en' => 'Admin and member accounts must be used personally. Sharing access or misusing data violates these terms.',
                'body_ne' => 'एडमिन र सदस्य खाता व्यक्तिगत रूपमा प्रयोग गर्नुपर्छ। पहुँच साझेदारी वा डेटा दुरुपयोग गर्नु यी नियमहरूको उल्लङ्घन हो।',
                'order_index' => 30,
            ],
        ]);
    }

    private function seedContactPage(): void
    {
        if (ContactPage::query()->exists()) {
            return;
        }

        $page = ContactPage::query()->create([
            'banner_title_en' => 'Contact Us',
            'banner_title_ne' => 'सम्पर्क गर्नुहोस्',
            'banner_subtitle_en' => 'We are here to support members and partners.',
            'banner_subtitle_ne' => 'हामी सदस्य र साझेदारलाई सहयोग गर्न तयार छौं।',
            'banner_image_path' => self::BANNER_PLACEHOLDER,
            'intro_title_en' => 'Reach Out Anytime',
            'intro_title_ne' => 'जबसुकै सम्पर्क गर्नुहोस्',
            'intro_body_en' => 'Use the details below or submit the form and our team will respond soon.',
            'intro_body_ne' => 'तलका विवरण प्रयोग गर्नुहोस् वा फारम भरेर पठाउनुहोस्, हाम्रो टोली चाँडै जवाफ दिन्छ।',
            'form_heading_en' => 'Tell us your concern',
            'form_heading_ne' => 'तपाईंको समस्या बताउनुहोस्',
            'form_description_en' => 'Complete the form and we will get back to you within two working days.',
            'form_description_ne' => 'फारम पुरा गर्नुहोस्, हामी दुई कार्य दिनभित्र पुन: सम्पर्क गर्छौं।',
            'form_success_message_en' => 'Thank you for reaching out. Our team will respond shortly.',
            'form_success_message_ne' => 'सम्पर्क गर्नुभएकोमा धन्यवाद। हाम्रो टोली चाँडै प्रतिक्रिया दिनेछ।',
            'map_latitude' => 27.717245,
            'map_longitude' => 85.323961,
            'map_zoom' => 15,
        ]);

        $page->details()->createMany([
            [
                'label_en' => 'Office Address',
                'label_ne' => 'कार्यालय ठेगाना',
                'value_en' => 'Kathmandu Metropolitan City, Ward 1',
                'value_ne' => 'काठमाडौँ महानगरपालिका, वार्ड १',
                'order_index' => 10,
            ],
            [
                'label_en' => 'Phone',
                'label_ne' => 'फोन',
                'value_en' => '+977-1-5555555',
                'value_ne' => '+९७७-१-५५५५५५५',
                'order_index' => 20,
            ],
            [
                'label_en' => 'Email',
                'label_ne' => 'इमेल',
                'value_en' => 'info@fewaoms.com',
                'value_ne' => 'info@fewaoms.com',
                'order_index' => 30,
            ],
        ]);
    }
}
