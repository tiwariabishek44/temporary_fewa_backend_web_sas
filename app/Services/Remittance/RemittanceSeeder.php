<?php

namespace App\Services\Remittance;

use App\Models\RemittanceEntry;
use App\Models\RemittanceFieldDefinition;
use App\Models\RemittancePage;

/**
 * Seeds the Remittance module's default page-scope + entry-scope field
 * definitions, the page-header singleton, and 8 demo provider entries.
 *
 * First-install guarded: if ANY field definition already exists, the seeder
 * returns early so deleted defaults / examples are never resurrected on a
 * module re-toggle.
 */
class RemittanceSeeder
{
    public function seed(): void
    {
        if (RemittanceFieldDefinition::query()->exists()) {
            return; // first-install guard
        }

        foreach ($this->pageDefinitions() as $def) {
            RemittanceFieldDefinition::create($def + ['scope' => 'page', 'is_default' => true]);
        }

        foreach ($this->entryDefinitions() as $def) {
            RemittanceFieldDefinition::create($def + ['scope' => 'entry', 'is_default' => true]);
        }

        // Page-header singleton, pre-populated with the cooperative's content.
        // id is guarded, so force it explicitly rather than mass-assigning.
        $page = new RemittancePage;
        $page->id = 1;
        $page->custom_fields = $this->pageContent();
        $page->save();

        foreach ($this->exampleEntries() as $ex) {
            RemittanceEntry::create([
                'custom_fields' => $ex['custom_fields'],
                'is_example' => true,
                'is_active' => true,
                'sort_order' => $ex['sort_order'],
            ]);
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function pageDefinitions(): array
    {
        return [
            ['key' => 'intro_title_en', 'label_en' => 'Intro Title (English)', 'label_ne' => 'परिचय शीर्षक (अंग्रेजी)', 'type' => 'text', 'required' => true, 'sort_order' => 10],
            ['key' => 'intro_title_ne', 'label_en' => 'Intro Title (Nepali)', 'label_ne' => 'परिचय शीर्षक (नेपाली)', 'type' => 'text', 'required' => false, 'sort_order' => 20],
            ['key' => 'intro_subtitle_en', 'label_en' => 'Intro Subtitle (English)', 'label_ne' => 'उप-शीर्षक (अंग्रेजी)', 'type' => 'textarea', 'required' => false, 'sort_order' => 30],
            ['key' => 'intro_subtitle_ne', 'label_en' => 'Intro Subtitle (Nepali)', 'label_ne' => 'उप-शीर्षक (नेपाली)', 'type' => 'textarea', 'required' => false, 'sort_order' => 40],
            ['key' => 'address_en', 'label_en' => 'Address (English)', 'label_ne' => 'ठेगाना (अंग्रेजी)', 'type' => 'text', 'required' => false, 'sort_order' => 50],
            ['key' => 'address_ne', 'label_en' => 'Address (Nepali)', 'label_ne' => 'ठेगाना (नेपाली)', 'type' => 'text', 'required' => false, 'sort_order' => 60],
            ['key' => 'description_en', 'label_en' => 'Description (English)', 'label_ne' => 'विवरण (अंग्रेजी)', 'type' => 'textarea', 'required' => false, 'sort_order' => 70],
            ['key' => 'description_ne', 'label_en' => 'Description (Nepali)', 'label_ne' => 'विवरण (नेपाली)', 'type' => 'textarea', 'required' => false, 'sort_order' => 80],
            ['key' => 'note_en', 'label_en' => 'Note (English)', 'label_ne' => 'नोट (अंग्रेजी)', 'type' => 'textarea', 'required' => false, 'sort_order' => 90],
            ['key' => 'note_ne', 'label_en' => 'Note (Nepali)', 'label_ne' => 'नोट (नेपाली)', 'type' => 'textarea', 'required' => false, 'sort_order' => 100],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function entryDefinitions(): array
    {
        return [
            ['key' => 'name_en', 'label_en' => 'Name (English)', 'label_ne' => 'नाम (अंग्रेजी)', 'type' => 'text', 'required' => true, 'sort_order' => 10],
            ['key' => 'name_ne', 'label_en' => 'Name (Nepali)', 'label_ne' => 'नाम (नेपाली)', 'type' => 'text', 'required' => false, 'sort_order' => 20],
            ['key' => 'logo', 'label_en' => 'Logo', 'label_ne' => 'लोगो', 'type' => 'image', 'required' => false, 'sort_order' => 30],
            ['key' => 'badge_color', 'label_en' => 'Badge Colour', 'label_ne' => 'ब्याज रङ', 'type' => 'color', 'required' => false, 'sort_order' => 40],
            ['key' => 'badge_short_name', 'label_en' => 'Badge Short Name', 'label_ne' => 'ब्याज छोटो नाम', 'type' => 'text', 'required' => false, 'sort_order' => 50],
            ['key' => 'description_en', 'label_en' => 'Description (English)', 'label_ne' => 'विवरण (अंग्रेजी)', 'type' => 'textarea', 'required' => false, 'sort_order' => 60],
            ['key' => 'description_ne', 'label_en' => 'Description (Nepali)', 'label_ne' => 'विवरण (नेपाली)', 'type' => 'textarea', 'required' => false, 'sort_order' => 65],
            ['key' => 'sort_order_value', 'label_en' => 'Sort Order', 'label_ne' => 'क्रम', 'type' => 'number', 'required' => false, 'sort_order' => 70],
        ];
    }

    /**
     * Page-header content for the demo cooperative (Hamro Sana Kishan Krishi
     * Sahakari Sanstha Ltd.), keyed by page-scope field definition key.
     *
     * @return array<string, mixed>
     */
    private function pageContent(): array
    {
        return [
            'intro_title_en' => 'Remittance Services',
            'intro_title_ne' => 'रेमिट्यान्स सेवाहरू',
            'intro_subtitle_en' => 'Money sent to our cooperative from within the country and abroad can be received quickly, safely and reliably.',
            'intro_subtitle_ne' => 'हाम्रो सहकारी संस्थामा स्वदेश तथा विदेशबाट पठाएको पैसा छिटो, सुरक्षित र भरपर्दो तरिकाले प्राप्त गर्न सकिन्छ।',
            'address_en' => 'Mayadevi 6, Shivpur, Rupandehi',
            'address_ne' => 'मायादेवी ६, शिवपुर, रुपन्देही',
            'note_en' => 'Note: When collecting a remittance payout, please bring your official ID (citizenship or passport) and the remittance control number (PIN/MTCN).',
            'note_ne' => 'नोट: रेमिट्यान्स भुक्तानी लिन आउँदा आफ्नो आधिकारिक परिचयपत्र (नागरिकता वा पासपोर्ट) र रेमिट्यान्स कन्ट्रोल नम्बर (PIN/MTCN) साथमा लिई आउनुहोला।',
        ];
    }

    /**
     * The 8 demo provider entries (verbatim from the tenant's REMMITANCE.pdf).
     * logo (image) is left empty so the badge-pill fallback renders.
     *
     * @return array<int, array{sort_order:int, custom_fields: array<string, mixed>}>
     */
    private function exampleEntries(): array
    {
        return [
            ['sort_order' => 10, 'custom_fields' => [
                'name_en' => 'IME Remit',
                'name_ne' => 'आई. एम. ई. रेमिट (IME Remit)',
                'badge_short_name' => 'IME REMIT',
                'badge_color' => '#D32F2F',
                'description_ne' => 'विदेश तथा स्वदेशभरीबाट पठाएको पैसा तुरुन्त र सुरक्षित रूपमा प्राप्त गर्न सकिनेछ। रेमिट्यान्सको पर्यायवाची सबैभन्दा भरपर्दो सेवा।',
                'sort_order_value' => 10.0,
            ]],
            ['sort_order' => 20, 'custom_fields' => [
                'name_en' => 'Himal Remit',
                'name_ne' => 'हिमाल रेमिट (Himal Remit)',
                'badge_short_name' => 'HIMAL REMIT',
                'badge_color' => '#1565C0',
                'description_ne' => 'हिमालयन बैंकको यो रेमिट्यान्स सेवामार्फत विश्वका विभिन्न कुनाबाट पठाएको राशि सहजै हाम्रो सहकारीबाट निकाल्न सकिनेछ।',
                'sort_order_value' => 20.0,
            ]],
            ['sort_order' => 30, 'custom_fields' => [
                'name_en' => 'Prabhu Remit',
                'name_ne' => 'प्रभु रेमिट (Prabhu Remit)',
                'badge_short_name' => 'PRABHU REMIT',
                'badge_color' => '#7B1FA2',
                'description_ne' => '"विश्वास यो हो, भरोसा यो हो" - प्रभु रेमिटमार्फत पठाएको पैसा विनाझन्झट, तुरुन्त र पूर्ण सुरक्षाका साथ प्राप्त गर्नुहोस्।',
                'sort_order_value' => 30.0,
            ]],
            ['sort_order' => 40, 'custom_fields' => [
                'name_en' => 'GME Remit',
                'name_ne' => 'जी. एम. ई. रेमिट (GME Remit)',
                'badge_short_name' => 'GME REMIT',
                'badge_color' => '#E64A19',
                'description_ne' => 'खासगरी दक्षिण कोरिया, खाडी मुलुकहरू र अन्य देशबाट पठाएको राशि सरल प्रक्रियाबाट हाम्रो संस्थामा भुक्तानी लिन सकिनेछ।',
                'sort_order_value' => 40.0,
            ]],
            ['sort_order' => 50, 'custom_fields' => [
                'name_en' => 'Samsara Remit',
                'name_ne' => 'संसारा रेमिट (Samsara Remit)',
                'badge_short_name' => 'SAMSARA',
                'badge_color' => '#00796B',
                'description_ne' => 'विश्वभरिका विभिन्न देशहरूबाट पठाएको रेमिट्यान्स राशि सहजै र तुरुन्त भुक्तानी लिने उपयुक्त स्थान।',
                'sort_order_value' => 50.0,
            ]],
            ['sort_order' => 60, 'custom_fields' => [
                'name_en' => 'Western Union',
                'name_ne' => 'वेस्टर्न युनियन (Western Union)',
                'badge_short_name' => 'WESTERN UNION',
                'badge_color' => '#F9A825',
                'description_ne' => 'विश्वव्यापी सञ्जाल भएको वेस्टर्न युनियन मनी ट्रान्सफरमार्फत संसारको जुनसुकै कुनाबाट पठाएको पैसा हाम्रो संस्थाबाट सहजै प्राप्त गर्नुहोस्।',
                'sort_order_value' => 60.0,
            ]],
            ['sort_order' => 70, 'custom_fields' => [
                'name_en' => 'iPay Remit',
                'name_ne' => 'आईपे रेमिट (iPay Remit)',
                'badge_short_name' => 'IPAY REMIT',
                'badge_color' => '#283593',
                'description_ne' => 'आधुनिक र द्रुत गतिको सुरक्षित रेमिट्यान्स सेवा, जसले तपाईंको आफन्तले पठाएको पैसा पलभरमै उपलब्ध गराउँछ।',
                'sort_order_value' => 70.0,
            ]],
            ['sort_order' => 80, 'custom_fields' => [
                'name_en' => 'City Express',
                'name_ne' => 'सिटी एक्सप्रेस (City Express)',
                'badge_short_name' => 'CITY EXPRESS',
                'badge_color' => '#C2185B',
                'description_ne' => '"जहाँ इच्छा, त्यहाँ सिटी एक्सप्रेस" - जापान, खाडी मुलुक, मलेसिया लगायतका देशहरूबाट पठाएको पैसा एकदमै छिटो र भरपर्दो ढंगले लिनुहोस्।',
                'sort_order_value' => 80.0,
            ]],
        ];
    }
}
