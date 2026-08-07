<?php

namespace Tests\Feature\Models;

use App\Models\Indication;
use App\Models\Systemic;
use App\Models\Therapeutic;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ClassificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_systemic_self_referencing_tree(): void
    {
        $cardio = Systemic::query()->create(['name' => 'Cardiovascular', 'slug' => 'cardio']);
        $hyper = Systemic::query()->create([
            'name' => 'Antihypertensives', 'slug' => 'antihyper', 'parent_id' => $cardio->id,
        ]);

        $this->assertSame($cardio->id, $hyper->parent->id);
        $this->assertTrue($cardio->children->pluck('id')->contains($hyper->id));
    }

    public function test_therapeutic_belongs_to_systemic(): void
    {
        $sys = Systemic::query()->create(['name' => 'Nervous', 'slug' => 'nervous']);
        $th = Therapeutic::query()->create([
            'name' => 'Analgesic', 'slug' => 'analgesic', 'systemic_id' => $sys->id,
        ]);

        $this->assertSame('Nervous', $th->systemic->name);
    }

    public function test_indication_basic_crud(): void
    {
        $ind = Indication::query()->create(['name' => 'Fever', 'slug' => 'fever']);

        $this->assertSame('Fever', $ind->fresh()->name);
        $ind->delete();
        $this->assertSoftDeleted($ind);
    }
}
