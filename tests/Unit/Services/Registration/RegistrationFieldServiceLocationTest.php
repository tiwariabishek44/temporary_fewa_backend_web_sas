<?php

namespace Tests\Unit\Services\Registration;

use App\Models\District;
use App\Models\LocalLevel;
use App\Models\MembershipType;
use App\Models\Province;
use App\Models\RegistrationField;
use App\Services\Registration\RegistrationFieldService;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RegistrationFieldServiceLocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_location_field_with_district_level_validates_required_ids(): void
    {
        [$membershipType, $fieldId, $province, $district] = $this->seedLocationField('district');

        $service = app(RegistrationFieldService::class);

        $values = [
            'home_location' => [
                'province_id' => $province->id,
                'district_id' => $district->id,
            ],
        ];

        $result = $service->validateFieldValues($values, $membershipType->id);

        $this->assertSame($province->id, $result['home_location']['province_id']);
        $this->assertSame($district->id, $result['home_location']['district_id']);
    }

    public function test_location_field_rejects_missing_required_district(): void
    {
        [$membershipType, , $province] = $this->seedLocationField('district');

        $this->expectException(ValidationException::class);

        app(RegistrationFieldService::class)->validateFieldValues(
            ['home_location' => ['province_id' => $province->id]],
            $membershipType->id,
        );
    }

    public function test_location_field_with_local_level_requires_local_level_id(): void
    {
        [$membershipType, , $province, $district, $localLevel] = $this->seedLocationField('local_level');

        $service = app(RegistrationFieldService::class);

        $result = $service->validateFieldValues(
            [
                'home_location' => [
                    'province_id' => $province->id,
                    'district_id' => $district->id,
                    'local_level_id' => $localLevel->id,
                ],
            ],
            $membershipType->id,
        );

        $this->assertSame($localLevel->id, $result['home_location']['local_level_id']);
    }

    public function test_location_field_rejects_unknown_province(): void
    {
        [$membershipType] = $this->seedLocationField('province');

        $this->expectException(ValidationException::class);

        app(RegistrationFieldService::class)->validateFieldValues(
            ['home_location' => ['province_id' => 9999]],
            $membershipType->id,
        );
    }

    /**
     * @return array{0: MembershipType, 1: int, 2: Province, 3: District, 4: LocalLevel}
     */
    private function seedLocationField(string $level): array
    {
        $membershipType = MembershipType::factory()->create([
            'code_numeric' => '11',
            'name_en' => 'Regular',
        ]);

        $field = RegistrationField::create([
            'code' => 'home_location',
            'field_type' => RegistrationField::TYPE_LOCATION,
            'label_en' => 'Home Location',
            'label_ne' => 'घरको स्थान',
            'options' => ['level' => $level],
            'order_index' => 1,
            'is_active' => true,
        ]);

        $field->update(['for_membership_type_ids' => [$membershipType->id]]);

        $province = Province::create([
            'name_en' => 'Bagmati',
            'name_ne' => 'बागमती',
            'is_active' => true,
        ]);

        $district = District::create([
            'province_id' => $province->id,
            'name_en' => 'Kathmandu',
            'name_ne' => 'काठमाडौं',
            'code' => 'KTM',
            'is_active' => true,
        ]);

        $localLevel = LocalLevel::create([
            'district_id' => $district->id,
            'name_en' => 'Kathmandu Metropolitan',
            'name_ne' => 'काठमाडौं महानगरपालिका',
            'type' => 'metropolitan',
            'is_active' => true,
        ]);

        return [$membershipType, $field->id, $province, $district, $localLevel];
    }
}
