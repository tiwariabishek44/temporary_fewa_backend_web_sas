<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            AppSettingsSeeder::class,
            ThemeSettingsSeeder::class,
            CertificateSeeder::class,
            CertificateLayoutPresetsSeeder::class,
            BannerSlotSeeder::class,
            DocumentTypeSeeder::class,
            RolesAndPermissionsSeeder::class,
            MedicinePermissionsSeeder::class,
            StaticPagesSeeder::class,
            SuperAdminSeeder::class,
            PaymentMethodSeeder::class,
            MembershipTypeSeeder::class,
            MemberTypeSeeder::class,
            NepalAdministrativeDivisionsSeeder::class,
            // `units` absorbed the retired `medicine_forms` + `pack_sizes`
            // (MedicineFormSeeder retired with them).
            UnitSeeder::class,
            PriceTierSeeder::class,
            MedicineDefinitionSeeder::class,
            // Every layout key any sector can default to must exist, or the
            // resolver hands the controller a key it cannot find and the app is
            // dead. See SduiGenericLayoutSeeder.
            SduiFederationLayoutSeeder::class,
            SduiGenericLayoutSeeder::class,
            SduiCooperativeLayoutSeeder::class,
        ]);

        if (app()->environment(['local', 'testing'])) {
            $this->call([
                DevelopmentMembershipSeeder::class,
                MediaGallerySeeder::class,
            ]);

            $testUser = User::query()->firstOrCreate(
                ['email' => 'test@example.com'],
                [
                    'name' => 'Test User',
                    'password' => bcrypt('password'),
                    'email_verified_at' => now(),
                ],
            );

            // is_active is not mass-assignable — set it on first creation only.
            if ($testUser->wasRecentlyCreated) {
                $testUser->forceFill(['is_active' => true])->save();
            }
        }
    }
}
