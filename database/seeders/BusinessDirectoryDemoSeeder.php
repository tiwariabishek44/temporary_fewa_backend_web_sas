<?php

namespace Database\Seeders;

use App\Models\BusinessCategory;
use App\Models\BusinessListing;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Province;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Dev/demo data for the Business Directory. Idempotent — keyed on a
 * stable demo email per owner. Run inside a tenant context:
 *
 *   php artisan tenants:run db:seed --argument="class=Database\\Seeders\\BusinessDirectoryDemoSeeder"
 *
 * Never wire this into automatic tenant provisioning.
 */
class BusinessDirectoryDemoSeeder extends Seeder
{
    public function run(): void
    {
        $province = Province::query()->where('is_active', true)->first();
        if ($province === null) {
            $this->command?->warn('No provinces — run the administrative-divisions seeder first.');

            return;
        }
        $district = District::query()->where('province_id', $province->id)->first();
        $localLevel = $district
            ? LocalLevel::query()->where('district_id', $district->id)->first()
            : null;

        $categories = BusinessCategory::query()->where('is_active', true)->orderBy('name_en')->get();
        if ($categories->isEmpty()) {
            $this->command?->warn('No categories — run SeedDefaultCategories first.');

            return;
        }

        $names = [
            'Retail' => ['Everest Mart', 'Himalaya Stores', 'Kathmandu Bazaar', 'Annapurna Retail', 'Lumbini General Store', 'Sagarmatha Shop'],
            'Suppliers' => ['Nepal Supply Co', 'Trade Link Suppliers', 'Bagmati Distributors', 'Gandaki Wholesale', 'Koshi Trading', 'Janaki Supplies'],
            'Manufacturer' => ['Yeti Industries', 'Pashupati Manufacturing', 'Buddha Works', 'Machhapuchhre Mills', 'Rara Products', 'Tilicho Factory'],
        ];

        $i = 0;
        foreach ($categories as $category) {
            $list = $names[$category->name_en] ?? ['Demo '.$category->name_en.' Business'];
            foreach ($list as $name) {
                $i++;
                $email = 'demo.business.'.$i.'@example.test';

                $user = User::query()->firstOrCreate(
                    ['email' => $email],
                    [
                        'name' => $name.' Owner',
                        'password' => bcrypt(Str::random(16)),
                    ],
                );

                // is_member is not mass-assignable — set it on first creation only.
                if ($user->wasRecentlyCreated) {
                    $user->forceFill(['is_member' => true])->save();
                }

                if (BusinessListing::query()->where('user_id', $user->id)->exists()) {
                    continue;
                }

                BusinessListing::query()->create([
                    'user_id' => $user->id,
                    'business_name' => $name,
                    'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
                    'phone_primary' => '+9779'.str_pad((string) $i, 9, '0', STR_PAD_LEFT),
                    'province_id' => $province->id,
                    'district_id' => $district?->id,
                    'local_level_id' => $localLevel?->id,
                    'category_id' => $category->id,
                    'status' => BusinessListing::STATUS_ACTIVE,
                    'submitted_at' => now(),
                    'approved_at' => now(),
                ]);
            }
        }

        $this->command?->info("Business directory demo data seeded ({$i} listings).");
    }
}
