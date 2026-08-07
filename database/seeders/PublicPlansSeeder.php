<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PublicPlansSeeder extends Seeder
{
    /**
     * Seeds three public plans for the marketing site / signup funnel.
     * Idempotent on slug: re-running updates without creating duplicates.
     */
    public function run(): void
    {
        $plans = [
            [
                'name' => 'Starter',
                'slug' => 'starter',
                'description' => 'For small organizations getting started with member management.',
                'price_monthly' => 1500.00,
                'price_yearly' => 15000.00,
                'currency' => 'NPR',
                'max_members' => 100,
                'max_admins' => 3,
                'max_storage_gb' => 5,
                'sms_quota_monthly' => 100,
                'ai_calls_monthly' => 0,
                'sms_overage_rate' => 1.50,
                'ai_overage_rate' => 0,
                'storage_overage_rate' => 50.00,
                'included_modules' => ['membership', 'documents', 'content'],
                'is_active' => true,
                'is_featured' => false,
                'is_trial_default' => true,
                'is_public' => true,
                'public_sort_order' => 1,
                'sort_order' => 1,
                'marketing_features_en' => [
                    'Up to 100 members',
                    '3 admin users',
                    '5 GB storage',
                    '100 SMS / month',
                    'Document management',
                ],
                'marketing_features_ne' => [
                    '१०० सम्म सदस्य',
                    '३ प्रशासक प्रयोगकर्ता',
                    '५ GB भण्डारण',
                    'मासिक १०० SMS',
                    'कागजात व्यवस्थापन',
                ],
            ],
            [
                'name' => 'Growth',
                'slug' => 'growth',
                'description' => 'For organizations scaling up — add certificates, finance, and AI.',
                'price_monthly' => 5000.00,
                'price_yearly' => 50000.00,
                'currency' => 'NPR',
                'max_members' => 1000,
                'max_admins' => 10,
                'max_storage_gb' => 50,
                'sms_quota_monthly' => 1000,
                'ai_calls_monthly' => 500,
                'sms_overage_rate' => 1.25,
                'ai_overage_rate' => 5.00,
                'storage_overage_rate' => 25.00,
                'included_modules' => ['membership', 'documents', 'content', 'certificates', 'finance', 'messaging', 'pricing'],
                'is_active' => true,
                'is_featured' => true,
                'is_trial_default' => false,
                'is_public' => true,
                'public_sort_order' => 2,
                'sort_order' => 2,
                'marketing_features_en' => [
                    'Up to 1,000 members',
                    '10 admin users',
                    '50 GB storage',
                    '1,000 SMS / month',
                    '500 AI calls / month',
                    'PDF certificates',
                    'Finance & invoicing',
                ],
                'marketing_features_ne' => [
                    '१,००० सम्म सदस्य',
                    '१० प्रशासक प्रयोगकर्ता',
                    '५० GB भण्डारण',
                    'मासिक १,००० SMS',
                    'मासिक ५०० AI कलहरू',
                    'PDF प्रमाणपत्र',
                    'वित्त र इन्भ्वाइसिङ',
                ],
            ],
            [
                'name' => 'Enterprise',
                'slug' => 'enterprise',
                'description' => 'Unlimited scale, all modules, priority support.',
                'price_monthly' => 15000.00,
                'price_yearly' => 150000.00,
                'currency' => 'NPR',
                'max_members' => null,
                'max_admins' => null,
                'max_storage_gb' => null,
                'sms_quota_monthly' => 10000,
                'ai_calls_monthly' => 5000,
                'sms_overage_rate' => 1.00,
                'ai_overage_rate' => 4.00,
                'storage_overage_rate' => 15.00,
                'included_modules' => ['membership', 'documents', 'content', 'certificates', 'finance', 'messaging', 'pricing', 'media', 'ai'],
                'is_active' => true,
                'is_featured' => false,
                'is_trial_default' => false,
                'is_public' => true,
                'public_sort_order' => 3,
                'sort_order' => 3,
                'marketing_features_en' => [
                    'Unlimited members',
                    'Unlimited admins',
                    'Unlimited storage',
                    '10,000 SMS / month',
                    '5,000 AI calls / month',
                    'All modules included',
                    'Priority support',
                ],
                'marketing_features_ne' => [
                    'असीमित सदस्य',
                    'असीमित प्रशासक',
                    'असीमित भण्डारण',
                    'मासिक १०,००० SMS',
                    'मासिक ५,००० AI कलहरू',
                    'सबै मोड्युलहरू समावेश',
                    'प्राथमिकता सहायता',
                ],
            ],
        ];

        foreach ($plans as $data) {
            Plan::query()->updateOrCreate(['slug' => $data['slug']], $data);
        }

        // Enforce single trial-default
        Plan::query()->where('slug', '!=', 'starter')->update(['is_trial_default' => false]);

        $this->command?->info('Seeded ' . count($plans) . ' public plans (Starter, Growth, Enterprise).');
    }
}
