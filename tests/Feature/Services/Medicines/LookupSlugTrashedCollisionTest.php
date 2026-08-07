<?php

namespace Tests\Feature\Services\Medicines;

use App\Models\Company;
use App\Models\Generic;
use App\Models\Indication;
use App\Models\Medicine;
use App\Models\Systemic;
use App\Models\Therapeutic;
use App\Services\Medicines\CompanyService;
use App\Services\Medicines\GenericService;
use App\Services\Medicines\IndicationService;
use App\Services\Medicines\MedicineService;
use App\Services\Medicines\SystemicService;
use App\Services\Medicines\TherapeuticService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Every `<table>.slug` in the medicines catalogue is UNIQUE, and MySQL's unique
 * index spans soft-deleted rows. Each service picked its slug with a query that
 * used the DEFAULT Eloquent scope, i.e. one that CANNOT see trashed rows — so it
 * happily returned a slug that was already taken and the INSERT died with 1062
 * on `<table>_slug_unique`, surfacing as an HTTP 500.
 *
 * It is reachable whenever two distinct names slug identically
 * ("Co-Trimoxazole" / "Co Trimoxazole"), which is why the name being free is not
 * enough. UnitService and MedicineSubmissionService already probed with
 * withTrashed(); these six did not.
 *
 * The generics fork of the bug is what produced the live 500 (NCDA is the only
 * tenant with `medicines` installed today), but the slug half is fleet-wide the
 * moment the module is enabled elsewhere — hence one test per service.
 */
class LookupSlugTrashedCollisionTest extends TestCase
{
    use RefreshDatabase;

    public function test_generic_slug_probe_sees_trashed_rows(): void
    {
        $trashed = Generic::factory()->create(['name' => 'Co-Trimoxazole', 'slug' => 'co-trimoxazole']);
        $trashed->delete();

        $fresh = app(GenericService::class)->create(['name' => 'Co Trimoxazole']);

        $this->assertNotSame('co-trimoxazole', $fresh->slug);
        $this->assertSame('co-trimoxazole-2', $fresh->slug);
    }

    public function test_company_slug_probe_sees_trashed_rows(): void
    {
        $trashed = Company::factory()->create(['name' => 'Deurali-Janta', 'slug' => 'deurali-janta']);
        $trashed->delete();

        $fresh = app(CompanyService::class)->create(['name' => 'Deurali Janta', 'country' => 'NP']);

        $this->assertSame('deurali-janta-2', $fresh->slug);
    }

    public function test_indication_slug_probe_sees_trashed_rows(): void
    {
        $trashed = Indication::factory()->create(['name' => 'Post-Operative Pain', 'slug' => 'post-operative-pain']);
        $trashed->delete();

        $fresh = app(IndicationService::class)->create(['name' => 'Post Operative Pain']);

        $this->assertSame('post-operative-pain-2', $fresh->slug);
    }

    public function test_systemic_slug_probe_sees_trashed_rows(): void
    {
        $trashed = Systemic::factory()->create(['name' => 'Cardio-Vascular', 'slug' => 'cardio-vascular']);
        $trashed->delete();

        $fresh = app(SystemicService::class)->create(['name' => 'Cardio Vascular']);

        $this->assertSame('cardio-vascular-2', $fresh->slug);
    }

    public function test_therapeutic_slug_probe_sees_trashed_rows(): void
    {
        $systemic = Systemic::factory()->create();

        $trashed = Therapeutic::factory()->create([
            'name' => 'Beta-Blockers',
            'slug' => 'beta-blockers',
            'systemic_id' => $systemic->id,
        ]);
        $trashed->delete();

        $fresh = app(TherapeuticService::class)->create([
            'name' => 'Beta Blockers',
            'systemic_id' => $systemic->id,
        ]);

        $this->assertSame('beta-blockers-2', $fresh->slug);
    }

    public function test_medicine_slug_probe_sees_trashed_rows(): void
    {
        $company = Company::factory()->create(['is_active' => true]);

        $trashed = Medicine::factory()->create([
            'name' => 'Cetamol-P',
            'slug' => 'cetamol-p',
            'company_id' => $company->id,
        ]);
        $trashed->delete();

        $fresh = app(MedicineService::class)->create([
            'name' => 'Cetamol P',
            'company_id' => $company->id,
            'strength' => '500mg',
        ]);

        $this->assertSame('cetamol-p-2', $fresh->slug);
    }
}
