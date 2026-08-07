<?php

namespace Database\Seeders;

use App\Models\ProfessionalCategory;
use Illuminate\Database\Seeder;

class ProfessionalCategorySeeder extends Seeder
{
    public function run(): void
    {
        $starter = [
            ['key' => 'pharmacist',          'name_en' => 'Pharmacist',         'position' => 10],
            ['key' => 'doctor',              'name_en' => 'Doctor',             'position' => 20],
            ['key' => 'nurse',               'name_en' => 'Nurse',              'position' => 30],
            ['key' => 'lab_technician',      'name_en' => 'Lab Technician',     'position' => 40],
            ['key' => 'pharmacy_assistant',  'name_en' => 'Pharmacy Assistant', 'position' => 50],
        ];
        foreach ($starter as $row) {
            ProfessionalCategory::query()->updateOrCreate(['key' => $row['key']], $row + ['is_active' => true]);
        }
    }
}
