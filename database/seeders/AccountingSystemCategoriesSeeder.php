<?php

namespace Database\Seeders;

use App\Models\AccountingCategory;
use Illuminate\Database\Seeder;

/**
 * Seeds the 7 income + 10 expense system categories for the Accounting
 * module. All have is_system = true (deactivate-only, never hard-delete)
 * and stable slugs (the listener resolves "membership-income" by slug, not
 * by display name).
 *
 * Idempotent on slug — safe to re-run after install or after a tenant
 * renames the display labels.
 */
class AccountingSystemCategoriesSeeder extends Seeder
{
    public function run(): void
    {
        $income = [
            ['slug' => AccountingCategory::SLUG_MEMBERSHIP_INCOME, 'name_en' => 'Membership Income', 'name_ne' => 'सदस्यता आय',     'color' => '#10B981', 'icon' => 'users',           'order_index' => 10],
            ['slug' => 'donations',                                 'name_en' => 'Donations',         'name_ne' => 'दान',             'color' => '#0EA5E9', 'icon' => 'heart',           'order_index' => 20],
            ['slug' => 'grants',                                    'name_en' => 'Grants',            'name_ne' => 'अनुदान',          'color' => '#6366F1', 'icon' => 'gift',            'order_index' => 30],
            ['slug' => 'sponsorships',                              'name_en' => 'Sponsorships',      'name_ne' => 'प्रायोजन',         'color' => '#A855F7', 'icon' => 'star',            'order_index' => 40],
            ['slug' => 'service-revenue',                           'name_en' => 'Service Revenue',   'name_ne' => 'सेवा आय',          'color' => '#14B8A6', 'icon' => 'briefcase',       'order_index' => 50],
            ['slug' => 'interest-income',                           'name_en' => 'Interest Income',   'name_ne' => 'व्याज आय',         'color' => '#F59E0B', 'icon' => 'banknotes',       'order_index' => 60],
            ['slug' => 'other-income',                              'name_en' => 'Other Income',      'name_ne' => 'अन्य आय',          'color' => '#64748B', 'icon' => 'ellipsis-horizontal', 'order_index' => 70],
        ];

        $expense = [
            ['slug' => 'salaries-wages',     'name_en' => 'Salaries & Wages',  'name_ne' => 'तलब र ज्याला',     'color' => '#DC2626', 'icon' => 'user-circle',     'order_index' => 10],
            ['slug' => 'rent',               'name_en' => 'Rent',               'name_ne' => 'भाडा',              'color' => '#EA580C', 'icon' => 'home',            'order_index' => 20],
            ['slug' => 'utilities',          'name_en' => 'Utilities',          'name_ne' => 'उपयोगिता खर्च',     'color' => '#EAB308', 'icon' => 'bolt',            'order_index' => 30],
            ['slug' => 'office-supplies',    'name_en' => 'Office Supplies',    'name_ne' => 'कार्यालय सामग्री',  'color' => '#84CC16', 'icon' => 'paper-clip',      'order_index' => 40],
            ['slug' => 'travel-transport',   'name_en' => 'Travel & Transport', 'name_ne' => 'यात्रा र यातायात',  'color' => '#06B6D4', 'icon' => 'truck',           'order_index' => 50],
            ['slug' => 'events',             'name_en' => 'Events',             'name_ne' => 'कार्यक्रम',          'color' => '#8B5CF6', 'icon' => 'calendar',        'order_index' => 60],
            ['slug' => 'marketing',          'name_en' => 'Marketing',          'name_ne' => 'मार्केटिङ',          'color' => '#EC4899', 'icon' => 'megaphone',       'order_index' => 70],
            ['slug' => 'professional-fees',  'name_en' => 'Professional Fees',  'name_ne' => 'विज्ञ शुल्क',         'color' => '#7C3AED', 'icon' => 'briefcase',       'order_index' => 80],
            ['slug' => 'bank-charges',       'name_en' => 'Bank Charges',       'name_ne' => 'बैंक शुल्क',         'color' => '#0891B2', 'icon' => 'building-library', 'order_index' => 90],
            ['slug' => 'other-expenses',     'name_en' => 'Other Expenses',     'name_ne' => 'अन्य खर्च',          'color' => '#64748B', 'icon' => 'ellipsis-horizontal', 'order_index' => 100],
        ];

        foreach ($income as $row) {
            $this->upsertCategory(AccountingCategory::TYPE_INCOME, $row);
        }

        foreach ($expense as $row) {
            $this->upsertCategory(AccountingCategory::TYPE_EXPENSE, $row);
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function upsertCategory(string $type, array $row): void
    {
        AccountingCategory::query()->updateOrCreate(
            ['slug' => $row['slug']],
            [
                'type' => $type,
                'name_en' => $row['name_en'],
                'name_ne' => $row['name_ne'],
                'color' => $row['color'],
                'icon' => $row['icon'],
                'order_index' => $row['order_index'],
                'is_active' => true,
                'is_system' => true,
            ]
        );
    }
}
