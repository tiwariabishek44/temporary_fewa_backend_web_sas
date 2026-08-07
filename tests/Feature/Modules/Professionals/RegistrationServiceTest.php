<?php

namespace Tests\Feature\Modules\Professionals;

use App\Models\District;
use App\Models\Professional;
use App\Models\ProfessionalCategory;
use App\Models\Province;
use App\Models\User;
use App\Services\Professionals\ProfessionalRegistrationService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RegistrationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_apply_creates_pending_record_linked_to_user(): void
    {
        $cat = ProfessionalCategory::factory()->create();
        $user = User::factory()->create();
        $province = Province::create(['name_en' => 'Bagmati', 'name_ne' => 'बागमती', 'is_active' => true]);
        $district = District::create(['province_id' => $province->id, 'name_en' => 'Kathmandu', 'name_ne' => 'काठमाडौं', 'code' => 'KTM', 'is_active' => true]);

        $pro = app(ProfessionalRegistrationService::class)->apply($user, [
            'professional_category_id' => $cat->id,
            'full_name' => 'Asha Sharma',
            'email' => 'asha@example.com',
            'phone' => '9800000001',
            'license_number' => 'LIC-001',
            'province_id' => $province->id,
            'district_id' => $district->id,
        ]);

        $this->assertSame(Professional::STATUS_PENDING, $pro->status);
        $this->assertSame($user->id, $pro->user_id);
        $this->assertSame('Asha Sharma', $pro->full_name);
        $this->assertSame($province->id, $pro->province_id);
        $this->assertSame($district->id, $pro->district_id);
    }

    public function test_apply_rejects_duplicate_user(): void
    {
        $cat = ProfessionalCategory::factory()->create();
        $user = User::factory()->create();
        Professional::factory()->create(['user_id' => $user->id, 'professional_category_id' => $cat->id]);

        $this->expectException(\DomainException::class);
        app(ProfessionalRegistrationService::class)->apply($user, [
            'professional_category_id' => $cat->id,
            'full_name' => 'x',
            'email' => 'x@example.com',
            'license_number' => 'LIC-X',
        ]);
    }

    public function test_update_own_blocked_when_approved(): void
    {
        $pro = Professional::factory()->approved()->create();

        $this->expectException(\DomainException::class);
        app(ProfessionalRegistrationService::class)->updateOwn($pro, ['full_name' => 'New Name']);
    }
}
