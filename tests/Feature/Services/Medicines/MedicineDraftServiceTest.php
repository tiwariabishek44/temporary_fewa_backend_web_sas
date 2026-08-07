<?php

namespace Tests\Feature\Services\Medicines;

use App\Models\Company;
use App\Models\Medicine;
use App\Services\Medicines\MedicineService;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MedicineDraftServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_draft_persists_name_and_company_only(): void
    {
        $company = Company::factory()->create();
        $svc = app(MedicineService::class);

        $med = $svc->createDraft('Calpol 500', $company->id);

        $this->assertInstanceOf(Medicine::class, $med);
        $this->assertTrue($med->exists);
        $this->assertSame('Calpol 500', $med->name);
        $this->assertSame($company->id, $med->company_id);
        $this->assertNotEmpty($med->slug);
        $this->assertFalse($med->is_active, 'a quick-added draft must be inactive');
        $this->assertNull($med->strength);
        $this->assertNull($med->generic_id);
        $this->assertFalse($med->isComplete());

        // A half-built quick-add record must never be visible: scopePublished()
        // keys off `status`, not just `is_active`.
        $this->assertSame(Medicine::STATUS_DRAFT, $med->status);
        $this->assertSame(Medicine::SOURCE_ADMIN, $med->source);
    }

    public function test_create_draft_generates_unique_slug(): void
    {
        $company = Company::factory()->create();
        $svc = app(MedicineService::class);

        $first = $svc->createDraft('Same Name', $company->id);
        $second = $svc->createDraft('Same Name', $company->id);

        $this->assertNotSame($first->slug, $second->slug);
    }

    public function test_create_draft_rejects_inactive_company(): void
    {
        $company = Company::factory()->create(['is_active' => false]);
        $svc = app(MedicineService::class);

        $this->expectException(ValidationException::class);

        $svc->createDraft('Calpol', $company->id);
    }
}
