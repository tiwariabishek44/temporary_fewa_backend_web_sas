<?php

namespace Database\Seeders;

use App\Models\Notice;
use Illuminate\Database\Seeder;
use Carbon\Carbon;

class TestNoticesSeeder extends Seeder
{
    /**
     * Seed test notices for development.
     */
    public function run(): void
    {
        $notices = [
            [
                'title_en' => 'Annual General Meeting Notice',
                'title_ne' => 'वार्षिक साधारण सभाको सूचना',
                'body_en' => 'Dear Members,\n\nWe are pleased to announce that the Annual General Meeting (AGM) will be held on February 15, 2025. All members are requested to attend. The agenda includes review of annual reports, election of board members, and discussion of future plans.\n\nVenue: Hotel Radisson, Kathmandu\nTime: 2:00 PM\n\nPlease bring your membership card for registration.',
                'body_ne' => 'प्रिय सदस्यहरू,\n\nहामी घोषणा गर्न पाउँदा खुसी छौं कि वार्षिक साधारण सभा फेब्रुअरी १५, २०२५ मा आयोजना गरिनेछ। सबै सदस्यहरूलाई उपस्थित हुन अनुरोध गरिन्छ।\n\nस्थान: होटल राडिसन, काठमाडौं\nसमय: दिउँसो २:०० बजे',
                'publish_status' => 'published',
                'published_at' => now(),
                'valid_from' => now(),
                'valid_to' => Carbon::now()->addMonths(2),
                'channel_mask' => 7, // All channels
                'priority' => 'normal',
                'send_email' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'title_en' => 'Membership Renewal Reminder',
                'title_ne' => 'सदस्यता नवीकरण अनुस्मारक',
                'body_en' => 'This is a reminder that annual membership fees for 2025 are now due. Please ensure your membership is renewed before January 31, 2025 to continue enjoying member benefits.\n\nRenewal can be done through:\n- Online portal\n- Bank transfer\n- Visit to our office\n\nFor any queries, please contact our membership department.',
                'body_ne' => 'यो सूचना द्वारा जानकारी गराइन्छ कि २०२५ को वार्षिक सदस्यता शुल्क अब तिर्नुपर्ने छ। कृपया जनवरी ३१, २०२५ भन्दा पहिले आफ्नो सदस्यता नवीकरण गर्नुहोस्।',
                'publish_status' => 'published',
                'published_at' => now(),
                'valid_from' => now(),
                'valid_to' => Carbon::now()->addMonth(),
                'channel_mask' => 7,
                'priority' => 'normal',
                'send_email' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'title_en' => 'New Regulations Update',
                'title_ne' => 'नयाँ नियमहरूको अद्यावधिक',
                'body_en' => 'The government has announced new regulations that will come into effect from March 1, 2025. These include:\n\n1. Updated licensing requirements\n2. New quality control standards\n3. Modified tax structure\n\nA detailed briefing session will be organized for all members. Please check your email for the schedule.',
                'body_ne' => 'सरकारले मार्च १, २०२५ देखि लागू हुने नयाँ नियमहरू घोषणा गरेको छ। यसमा समावेश छन्:\n\n१. अद्यावधिक इजाजतपत्र आवश्यकताहरू\n२. नयाँ गुणस्तर नियन्त्रण मापदण्डहरू\n३. परिमार्जित कर संरचना',
                'publish_status' => 'published',
                'published_at' => now()->subDays(2),
                'valid_from' => now()->subDays(2),
                'valid_to' => Carbon::now()->addMonths(3),
                'channel_mask' => 7,
                'priority' => 'normal',
                'send_email' => false,
                'created_at' => now()->subDays(2),
                'updated_at' => now()->subDays(2),
            ],
            [
                'title_en' => 'Training Program Announcement',
                'title_ne' => 'प्रशिक्षण कार्यक्रमको घोषणा',
                'body_en' => 'We are organizing a comprehensive training program on:\n- Quality Control and Standards\n- Marketing Strategies\n- Regulatory Compliance\n\nDates: January 20-22, 2025\nVenue: Association Conference Hall\nFee: NPR 5,000 for members, NPR 10,000 for non-members\n\nLimited seats available. Register now!',
                'body_ne' => 'हामी एक व्यापक प्रशिक्षण कार्यक्रम आयोजना गर्दैछौं:\n- गुणस्तर नियन्त्रण र मापदण्डहरू\n- बजार रणनीतिहरू\n- नियामक अनुपालन\n\nमिति: जनवरी २०-२२, २०२५\nस्थान: संघ सम्मेलन हल',
                'publish_status' => 'published',
                'published_at' => now()->subDays(5),
                'valid_from' => now()->subDays(5),
                'valid_to' => Carbon::now()->addDays(20),
                'channel_mask' => 7,
                'priority' => 'normal',
                'send_email' => false,
                'created_at' => now()->subDays(5),
                'updated_at' => now()->subDays(5),
            ],
            [
                'title_en' => 'Office Holiday Notice',
                'title_ne' => 'कार्यालय बिदाको सूचना',
                'body_en' => 'Please be informed that the Association office will remain closed from January 25 to January 27, 2025 on account of festival holidays.\n\nEmergency contact: +977-9851234567\n\nWe apologize for any inconvenience.',
                'body_ne' => 'कृपया जानकारी लिनुहोस् कि चाडपर्वको बिदाको कारण जनवरी २५ देखि जनवरी २७, २०२५ सम्म संघको कार्यालय बन्द रहनेछ।\n\nआपतकालीन सम्पर्क: +९७७-९८५१२३४५६७',
                'publish_status' => 'published',
                'published_at' => now()->subDays(1),
                'valid_from' => now()->subDays(1),
                'valid_to' => Carbon::now()->addDays(15),
                'channel_mask' => 7,
                'priority' => 'normal',
                'send_email' => false,
                'created_at' => now()->subDays(1),
                'updated_at' => now()->subDays(1),
            ],
        ];

        foreach ($notices as $noticeData) {
            Notice::create($noticeData);
        }

        $this->command->info('Test notices seeded successfully!');
    }
}