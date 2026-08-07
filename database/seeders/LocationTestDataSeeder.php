<?php

namespace Database\Seeders;

use App\Models\District;
use App\Models\Member;
use App\Models\MembershipType;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class LocationTestDataSeeder extends Seeder
{
    /**
     * Seed ~50 members across Nepal with district and GPS data.
     */
    public function run(): void
    {
        $membershipType = MembershipType::query()->where('is_active', true)->first();

        if (! $membershipType) {
            $this->command->warn('No active membership type found. Skipping.');

            return;
        }

        // Real Nepal locations: [name, district_code, lat, lng]
        $locations = [
            // Kathmandu Valley (heavy)
            ['Ram Shrestha', 'KATHMANDU', 27.7172, 85.3240],
            ['Sita Maharjan', 'KATHMANDU', 27.6933, 85.3424],
            ['Hari Tamang', 'KATHMANDU', 27.7085, 85.3189],
            ['Gita Shakya', 'KATHMANDU', 27.7340, 85.3100],
            ['Binod Karki', 'KATHMANDU', 27.6850, 85.3490],
            ['Sarita Lama', 'KATHMANDU', 27.7200, 85.3000],
            ['Deepak Thapa', 'KATHMANDU', 27.7050, 85.3350],
            ['Anita Rai', 'KATHMANDU', 27.6780, 85.3580],
            ['Prakash Gurung', 'LALITPUR', 27.6588, 85.3247],
            ['Mina Dangol', 'LALITPUR', 27.6710, 85.3170],
            ['Rajesh Tuladhar', 'LALITPUR', 27.6490, 85.3390],
            ['Sunita Joshi', 'BHAKTAPUR', 27.6722, 85.4298],
            ['Krishna Prajapati', 'BHAKTAPUR', 27.6810, 85.4180],

            // Province 1 (East)
            ['Bibek Limbu', 'JHAPA', 26.5455, 87.8942],
            ['Puja Rai', 'MORANG', 26.6690, 87.2797],
            ['Suresh Koirala', 'MORANG', 26.4525, 87.2718],
            ['Kamala Subba', 'SUNSARI', 26.6368, 87.1733],
            ['Nabin Magar', 'ILAM', 26.9090, 87.9265],
            ['Devi Dahal', 'DHANKUTA', 26.9850, 87.3475],
            ['Arjun Tamang', 'TAPLEJUNG', 27.3509, 87.6692],
            ['Suman Bhattarai', 'UDAYAPUR', 26.9331, 86.5194],

            // Province 2 (Madhesh)
            ['Raju Yadav', 'DHANUSA', 26.7485, 85.9266],
            ['Sunita Sah', 'SAPTARI', 26.5709, 86.7435],
            ['Manoj Mandal', 'SIRAHA', 26.6541, 86.2100],
            ['Rekha Tharu', 'BARA', 27.0569, 85.0668],
            ['Ajay Chaudhary', 'PARSA', 27.0011, 84.8720],
            ['Geeta Devi', 'RAUTAHAT', 27.0330, 85.2880],

            // Province 3 (Bagmati)
            ['Kiran Adhikari', 'CHITWAN', 27.5291, 84.3542],
            ['Prem Poudel', 'CHITWAN', 27.5850, 84.4660],
            ['Nirmala KC', 'MAKWANPUR', 27.4089, 85.0296],
            ['Dipesh Ghimire', 'SINDHUPALCHOK', 27.9517, 85.6843],
            ['Srijana Basnet', 'DHADING', 27.8689, 84.9266],
            ['Bishal Sapkota', 'NUWAKOT', 27.9101, 85.1638],
            ['Roshani Bhandari', 'KAVREPALANCHOWK', 27.6230, 85.5490],

            // Province 4 (Gandaki)
            ['Milan Gurung', 'KASKI', 28.2096, 83.9856],
            ['Sabin Pun', 'KASKI', 28.2300, 83.9500],
            ['Kamala Thakali', 'MUSTANG', 28.9985, 83.8473],
            ['Tek Bahadur', 'TANAHUN', 27.9235, 84.2281],
            ['Bina Ale', 'SYANGJA', 28.0978, 83.8306],
            ['Dorje Lama', 'GORKHA', 28.3822, 84.6298],
            ['Nisha Malla', 'LAMJUNG', 28.2915, 84.4143],

            // Province 5 (Lumbini)
            ['Ravi Chaudhary', 'RUPANDEHI', 27.5089, 83.4486],
            ['Sarita Pant', 'DANG', 28.0455, 82.3006],
            ['Gopal Tharu', 'BANKE', 28.0557, 81.6049],
            ['Laxmi BK', 'KAPILVASTU', 27.5700, 83.0537],
            ['Mohan Oli', 'PALPA', 27.8667, 83.5431],

            // Province 6 (Karnali)
            ['Bir Bahadur', 'SURKHET', 28.6008, 81.6198],
            ['Parbati Budha', 'JUMLA', 29.2742, 82.1838],
            ['Dhan Bahadur', 'DOLPA', 29.0453, 82.8792],

            // Province 7 (Sudurpashchim)
            ['Ganesh Bhatta', 'KAILALI', 28.6942, 80.5814],
            ['Tulsi Joshi', 'KANCHANPUR', 28.8539, 80.2772],
            ['Manju Bista', 'DADELDHURA', 29.2960, 80.5800],
            ['Purna Bohara', 'ACHHAM', 29.0442, 81.2458],
        ];

        $created = 0;

        foreach ($locations as $i => [$name, $districtCode, $lat, $lng]) {
            $district = District::where('code', $districtCode)->first();

            if (! $district) {
                continue;
            }

            $email = Str::slug($name, '.').'.'.($i + 1).'@test.fewaoms.com';

            // Skip if user already exists
            if (User::where('email', $email)->exists()) {
                continue;
            }

            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make('password'),
                'phone' => '+977'.rand(9800000000, 9899999999),
                'registered_at' => now()->subDays(rand(1, 180)),
                'onboarded_at' => now()->subDays(rand(1, 90)),
            ]);

            // is_member / is_active are not mass-assignable — set explicitly.
            $user->forceFill(['is_member' => true, 'is_active' => true])->save();

            $member = Member::create([
                'user_id' => $user->id,
                'membership_type_id' => $membershipType->id,
                'account_source' => 'admin_manual',
                'province_id' => $district->province_id,
                'district_id' => $district->id,
                'local_level_id' => null,
            ]);

            // is_active / member_code are not mass-assignable — set explicitly.
            $member->forceFill([
                'is_active' => true,
                'member_code' => str_pad($i + 100, 6, '0', STR_PAD_LEFT),
            ])->save();

            $created++;
        }

        $this->command->info("Created {$created} test members with location data.");
    }
}
