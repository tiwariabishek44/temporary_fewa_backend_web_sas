<?php

namespace Database\Seeders;

use App\Models\District;
use Illuminate\Database\Seeder;

class DistrictCodeSeeder extends Seeder
{
    /**
     * Map district names (uppercase) to SVG path codes.
     * These codes match the SVG path IDs in the Nepal district map.
     */
    public function run(): void
    {
        $districts = [
            // Province 1
            'Jhapa' => 'JHAPA',
            'Ilam' => 'ILAM',
            'Panchthar' => 'PANCHTHAR',
            'Taplejung' => 'TAPLEJUNG',
            'Morang' => 'MORANG',
            'Sunsari' => 'SUNSARI',
            'Bhojpur' => 'BHOJPUR',
            'Dhankuta' => 'DHANKUTA',
            'Terhathum' => 'TEHRATHUM',
            'Sankhuwasabha' => 'SANKHUWASABHA',
            'Solukhumbu' => 'SOLUKHUMBU',
            'Okhaldhunga' => 'OKHALDHUNGA',
            'Khotang' => 'KHOTANG',
            'Udayapur' => 'UDAYAPUR',

            // Province 2
            'Saptari' => 'SAPTARI',
            'Siraha' => 'SIRAHA',
            'Dhanusa' => 'DHANUSA',
            'Mahottari' => 'MAHOTTARI',
            'Sarlahi' => 'SARLAHI',
            'Bara' => 'BARA',
            'Parsa' => 'PARSA',
            'Rautahat' => 'RAUTAHAT',

            // Province 3 (Bagmati)
            'Sindhuli' => 'SINDHULI',
            'Ramechhap' => 'RAMECHHAP',
            'Dolakha' => 'DOLAKHA',
            'Bhaktapur' => 'BHAKTAPUR',
            'Dhading' => 'DHADING',
            'Kathmandu' => 'KATHMANDU',
            'Kavrepalanchowk' => 'KAVREPALANCHOWK',
            'Lalitpur' => 'LALITPUR',
            'Nuwakot' => 'NUWAKOT',
            'Rasuwa' => 'RASUWA',
            'Sindhupalchok' => 'SINDHUPALCHOK',
            'Chitwan' => 'CHITWAN',
            'Makwanpur' => 'MAKWANPUR',

            // Province 4 (Gandaki)
            'Gorkha' => 'GORKHA',
            'Lamjung' => 'LAMJUNG',
            'Tanahun' => 'TANAHUN',
            'Syangja' => 'SYANGJA',
            'Kaski' => 'KASKI',
            'Manang' => 'MANANG',
            'Mustang' => 'MUSTANG',
            'Parbat' => 'PARBAT',
            'Baglung' => 'BAGLUNG',
            'Myagdi' => 'MYAGDI',
            'Nawalparasi East' => 'NAWALPARASI_E',
            'Nawalparasi West' => 'NAWALPARASI_W',

            // Province 5 (Lumbini)
            'Rupandehi' => 'RUPANDEHI',
            'Kapilvastu' => 'KAPILVASTU',
            'Palpa' => 'PALPA',
            'Arghakhanchi' => 'ARGHAKHANCHI',
            'Gulmi' => 'GULMI',
            'Dang' => 'DANG',
            'Banke' => 'BANKE',
            'Bardiya' => 'BARDIYA',
            'Pyuthan' => 'PYUTHAN',
            'Rolpa' => 'ROLPA',
            'Rukum East' => 'RUKUM_E',

            // Province 6 (Karnali)
            'Salyan' => 'SALYAN',
            'Surkhet' => 'SURKHET',
            'Dailekh' => 'DAILEKH',
            'Jajarkot' => 'JAJARKOT',
            'Dolpa' => 'DOLPA',
            'Jumla' => 'JUMLA',
            'Kalikot' => 'KALIKOT',
            'Mugu' => 'MUGU',
            'Humla' => 'HUMLA',
            'Rukum West' => 'RUKUM_W',

            // Province 7 (Sudurpashchim)
            'Kailali' => 'KAILALI',
            'Kanchanpur' => 'KANCHANPUR',
            'Dadeldhura' => 'DADELDHURA',
            'Baitadi' => 'BAITADI',
            'Darchula' => 'DARCHULA',
            'Bajhang' => 'BAJHANG',
            'Bajura' => 'BAJURA',
            'Achham' => 'ACHHAM',
            'Doti' => 'DOTI',

            // Legacy / split-district name variants as stored in tenant `districts`
            // tables (differ from the canonical keys above). Map them to the same
            // SVG path codes so the choropleth + member-map shade correctly.
            'Dhanusha' => 'DHANUSA',
            'Kavrepalanchok' => 'KAVREPALANCHOWK',
            'Eastern Rukum' => 'RUKUM_E',
            'Western Rukum' => 'RUKUM_W',
            'Nawalpur' => 'NAWALPARASI_E',
            'Parasi' => 'NAWALPARASI_W',
        ];

        foreach ($districts as $name => $code) {
            District::query()
                ->where('name_en', $name)
                ->update(['code' => $code]);
        }
    }
}
