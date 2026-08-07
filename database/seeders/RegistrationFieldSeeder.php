<?php

namespace Database\Seeders;

use App\Models\RegistrationField;
use Illuminate\Database\Seeder;

/**
 * Seeds registration_fields from config/registration_schema.php.
 *
 * The seeder no longer touches a per-type requirement matrix; assignment
 * to membership types is admin-managed via RegistrationField.for_membership_type_ids.
 */
class RegistrationFieldSeeder extends Seeder
{
    public function run(): void
    {
        $manifest = config('registration_schema.fields', []);

        foreach ($manifest as $fieldData) {
            RegistrationField::query()->firstOrCreate(
                ['code' => $fieldData['code']],
                $fieldData,
            );
        }
    }
}
