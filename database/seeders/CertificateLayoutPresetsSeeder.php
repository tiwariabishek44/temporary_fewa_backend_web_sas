<?php

namespace Database\Seeders;

use App\Models\CertificateTemplate;
use Illuminate\Database\Seeder;

class CertificateLayoutPresetsSeeder extends Seeder
{
    public function run(): void
    {
        $presets = [
            ['key' => 'membership-certificate', 'name' => 'Membership Certificate'],
            ['key' => 'training-completion',    'name' => 'Training Completion'],
            ['key' => 'appreciation',           'name' => 'Appreciation'],
            ['key' => 'award-of-excellence',    'name' => 'Award of Excellence'],
            ['key' => 'renewal-confirmation',   'name' => 'Renewal Confirmation'],
        ];

        foreach ($presets as $p) {
            CertificateTemplate::updateOrCreate(
                ['layout_key' => $p['key'], 'source' => 'preset'],
                [
                    'name'   => $p['name'],
                    'width'  => 1600,
                    'height' => 1200,
                ]
            );
        }
    }
}
