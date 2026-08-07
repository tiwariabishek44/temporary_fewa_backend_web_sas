<?php

namespace Tests\Feature\Services\Medicines;

use App\Models\Company;
use App\Models\Generic;
use App\Services\Medicines\MedicineService;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MedicineServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_succeeds_when_all_fks_active(): void
    {
        $svc = app(MedicineService::class);
        $med = $svc->create([
            'name'         => 'Crocin',
            'strength'     => '500mg',
            'company_id'   => Company::factory()->create()->id,
            'generic_id'   => Generic::factory()->create()->id,
            'is_active'    => true,
        ]);

        $this->assertSame('Crocin', $med->name);
        $this->assertNotEmpty($med->slug);
    }

    public function test_create_fails_when_company_inactive(): void
    {
        $svc = app(MedicineService::class);
        $inactiveCompany = Company::factory()->create(['is_active' => false]);

        $this->expectException(ValidationException::class);

        $svc->create([
            'name'         => 'X',
            'strength'     => '1mg',
            'company_id'   => $inactiveCompany->id,
            'generic_id'   => Generic::factory()->create()->id,
            'is_active'    => true,
        ]);
    }
}
