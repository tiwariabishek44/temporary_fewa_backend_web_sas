<?php

namespace Tests\Feature\Models;

use App\Models\Company;
use App\Models\Medicine;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Draft medicine semantics: a medicine can be inserted with only name +
 * company; strength / generic_id are nullable. isComplete() distinguishes a
 * draft from a complete record.
 *
 * form_id / pack_size_id retired 2026-07-14 into medicine_prices (unit + qty),
 * so completeness is now strength + generic only. Prices are NOT part of it:
 * they are optional for an admin-entered brand, and the compulsory-MRP rule
 * applies to member submissions (MedicineSubmissionService).
 */
class MedicineDraftTest extends TestCase
{
    use RefreshDatabase;

    public function test_medicine_can_be_inserted_with_only_name_and_company(): void
    {
        $company = Company::factory()->create();

        $med = Medicine::query()->create([
            'name' => 'Draftol',
            'slug' => 'draftol',
            'company_id' => $company->id,
            'is_active' => false,
        ]);

        $loaded = $med->fresh();

        $this->assertSame('Draftol', $loaded->name);
        $this->assertSame($company->id, $loaded->company_id);
        $this->assertNull($loaded->strength);
        $this->assertNull($loaded->generic_id);
        $this->assertFalse($loaded->is_active);
    }

    public function test_is_complete_is_false_for_a_draft(): void
    {
        $med = Medicine::factory()->make([
            'strength' => null,
            'generic_id' => null,
        ]);

        $this->assertFalse($med->isComplete());
    }

    public function test_is_complete_is_true_when_all_fields_present(): void
    {
        $med = Medicine::factory()->make([
            'strength' => '500mg',
            'generic_id' => 1,
        ]);

        $this->assertTrue($med->isComplete());
    }

    public function test_is_complete_is_false_when_any_field_missing(): void
    {
        $base = [
            'strength' => '500mg',
            'generic_id' => 1,
        ];

        foreach (['strength', 'generic_id'] as $field) {
            $med = Medicine::factory()->make(array_merge($base, [$field => null]));
            $this->assertFalse($med->isComplete(), "isComplete() should be false when {$field} is null");
        }
    }
}
