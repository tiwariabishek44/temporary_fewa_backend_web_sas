<?php

namespace Tests\Feature\Services\Medicines;

use App\Models\Generic;
use App\Models\Indication;
use App\Services\Medicines\GenericService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class GenericServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_with_indications_attaches_pivot_with_types(): void
    {
        $i1 = Indication::factory()->create();
        $i2 = Indication::factory()->create();

        $svc = app(GenericService::class);
        $gen = $svc->create(
            data: ['name' => 'Paracetamol', 'adult_dose' => '500mg'],
            indications: [
                ['id' => $i1->id, 'type' => 'indication'],
                ['id' => $i2->id, 'type' => 'contra_indication'],
            ],
        );

        $loaded = $gen->fresh('indications');
        $this->assertCount(2, $loaded->indications);

        $byType = $loaded->indications->groupBy(fn ($x) => $x->pivot->type);
        $this->assertCount(1, $byType['indication']);
        $this->assertCount(1, $byType['contra_indication']);
    }

    public function test_update_replaces_indication_pivot(): void
    {
        $i1 = Indication::factory()->create();
        $i2 = Indication::factory()->create();
        $i3 = Indication::factory()->create();

        $svc = app(GenericService::class);
        $gen = $svc->create(
            ['name' => 'X'],
            indications: [['id' => $i1->id, 'type' => 'indication'], ['id' => $i2->id, 'type' => 'indication']],
        );

        $svc->update($gen, [], indications: [['id' => $i3->id, 'type' => 'contra_indication']]);

        $loaded = $gen->fresh('indications');
        $this->assertCount(1, $loaded->indications);
        $this->assertSame($i3->id, $loaded->indications->first()->id);
        $this->assertSame('contra_indication', $loaded->indications->first()->pivot->type);
    }
}
