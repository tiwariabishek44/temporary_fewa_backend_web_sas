<?php

namespace Database\Seeders;

use App\Models\MembershipType;
use App\Services\Documents\RequirementService;
use Illuminate\Database\Seeder;

class MembershipTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            [
                'code_numeric' => '11',
                'name_en' => 'Regular',
                'name_ne' => 'नियमित',
                'default_renewal_charge' => 2500,
                'order_index' => 10,
            ],
            [
                'code_numeric' => '22',
                'name_en' => 'Lifetime',
                'name_ne' => 'आजीवन',
                'default_renewal_charge' => 0,
                'order_index' => 20,
            ],
            [
                'code_numeric' => '33',
                'name_en' => 'Board',
                'name_ne' => 'बोर्ड',
                'default_renewal_charge' => 0,
                'order_index' => 30,
            ],
        ];

        $requirementService = app(RequirementService::class);

        foreach ($types as $type) {
            $model = MembershipType::query()->updateOrCreate(
                ['code_numeric' => $type['code_numeric']],
                [
                    'name_en' => $type['name_en'],
                    'name_ne' => $type['name_ne'],
                    'default_renewal_charge' => $type['default_renewal_charge'],
                    'order_index' => $type['order_index'],
                    'is_active' => true,
                    'is_lifetime' => $type['code_numeric'] === '22',
                ],
            );

            $requirementService->ensureRequirementsForMembershipType($model);
        }
    }
}
