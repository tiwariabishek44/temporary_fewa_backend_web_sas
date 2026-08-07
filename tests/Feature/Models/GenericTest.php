<?php

namespace Tests\Feature\Models;

use App\Models\Generic;
use App\Models\Indication;
use App\Models\PregnancyCategory;
use App\Models\Systemic;
use App\Models\Therapeutic;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class GenericTest extends TestCase
{
    use RefreshDatabase;

    public function test_generic_has_therapeutics_pivot_and_indications_pivot_with_type(): void
    {
        $sys = Systemic::query()->create(['name' => 'Nervous', 'slug' => 'nervous']);
        $th = Therapeutic::query()->create([
            'name' => 'Analgesic', 'slug' => 'analgesic', 'systemic_id' => $sys->id,
        ]);

        $gen = Generic::query()->create([
            'name' => 'Paracetamol', 'slug' => 'paracetamol',
            'adult_dose' => '500mg every 6h',
            'mode_of_action' => 'COX inhibitor',
        ]);

        $gen->therapeutics()->attach($th->id, ['is_primary' => true]);

        $fever = Indication::query()->create(['name' => 'Fever', 'slug' => 'fever']);
        $liver = Indication::query()->create(['name' => 'Liver disease', 'slug' => 'liver']);

        $gen->indications()->attach([
            $fever->id => ['type' => 'indication'],
            $liver->id => ['type' => 'contra_indication'],
        ]);

        $loaded = $gen->fresh(['indications', 'therapeutics.systemic', 'primaryTherapeutic.systemic']);

        $this->assertSame('Analgesic', $loaded->primaryTherapeutic->name);
        $this->assertSame('Nervous', $loaded->primaryTherapeutic->systemic->name);
        $this->assertCount(1, $loaded->therapeutics);
        $this->assertCount(2, $loaded->indications);

        $byType = $loaded->indications->groupBy(fn ($i) => $i->pivot->type);
        $this->assertSame('Fever', $byType['indication'][0]->name);
        $this->assertSame('Liver disease', $byType['contra_indication'][0]->name);
    }

    /**
     * The whole reason the scalar FK had to go: DIMS gives 291 of its 1,853
     * generics between 2 and 5 therapeutic classes.
     */
    public function test_a_generic_can_hold_several_therapeutic_classes_with_one_primary(): void
    {
        $sys = Systemic::query()->create(['name' => 'GI', 'slug' => 'gi']);
        $a = Therapeutic::query()->create(['name' => 'Antacid', 'slug' => 'antacid', 'systemic_id' => $sys->id]);
        $b = Therapeutic::query()->create(['name' => 'PPI', 'slug' => 'ppi', 'systemic_id' => $sys->id]);
        $c = Therapeutic::query()->create(['name' => 'H2 blocker', 'slug' => 'h2', 'systemic_id' => $sys->id]);

        $gen = Generic::query()->create(['name' => 'Omeprazole', 'slug' => 'omeprazole']);
        $gen->therapeutics()->attach([
            $a->id => ['is_primary' => false],
            $b->id => ['is_primary' => true],
            $c->id => ['is_primary' => false],
        ]);

        $loaded = $gen->fresh(['therapeutics', 'primaryTherapeutic']);

        $this->assertCount(3, $loaded->therapeutics);
        $this->assertSame('PPI', $loaded->primaryTherapeutic->name, 'primaryTherapeutic must resolve to the flagged row.');

        // ...and the inverse side works too.
        $this->assertTrue($b->fresh()->generics->pluck('name')->contains('Omeprazole'));
    }

    public function test_primary_therapeutic_is_null_when_the_generic_has_no_class(): void
    {
        $gen = Generic::query()->create(['name' => 'Orphan', 'slug' => 'orphan']);

        $this->assertNull($gen->fresh()->primaryTherapeutic);
        $this->assertCount(0, $gen->fresh()->therapeutics);
    }

    public function test_pivot_is_unique_per_generic_and_therapeutic(): void
    {
        $sys = Systemic::query()->create(['name' => 'S', 'slug' => 's']);
        $th = Therapeutic::query()->create(['name' => 'T', 'slug' => 't', 'systemic_id' => $sys->id]);
        $gen = Generic::query()->create(['name' => 'G', 'slug' => 'g']);

        $gen->therapeutics()->attach($th->id, ['is_primary' => true]);

        $this->expectException(\Illuminate\Database\QueryException::class);
        $gen->therapeutics()->attach($th->id, ['is_primary' => false]);
    }

    public function test_generic_belongs_to_a_pregnancy_category(): void
    {
        $cat = PregnancyCategory::query()->create(['code' => 'C', 'note' => 'Risk cannot be ruled out.']);

        $gen = Generic::query()->create([
            'name' => 'Ibuprofen', 'slug' => 'ibuprofen',
            'pregnancy_category_id' => $cat->id,
        ]);

        $this->assertSame('C', $gen->fresh('pregnancyCategory')->pregnancyCategory->code);
        $this->assertTrue($cat->fresh()->generics->pluck('name')->contains('Ibuprofen'));
    }

    public function test_pregnancy_category_is_optional(): void
    {
        $gen = Generic::query()->create(['name' => 'Nolinked', 'slug' => 'nolinked']);

        $this->assertNull($gen->pregnancy_category_id);
        $this->assertNull($gen->fresh()->pregnancyCategory);
    }

    public function test_indication_pivot_unique_constraint(): void
    {
        $gen = Generic::query()->create(['name' => 'X', 'slug' => 'x']);
        $ind = Indication::query()->create(['name' => 'Y', 'slug' => 'y']);

        $gen->indications()->attach($ind->id, ['type' => 'indication']);

        $this->expectException(\Illuminate\Database\QueryException::class);
        $gen->indications()->attach($ind->id, ['type' => 'indication']);
    }
}
