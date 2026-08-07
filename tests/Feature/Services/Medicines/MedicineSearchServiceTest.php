<?php

namespace Tests\Feature\Services\Medicines;

use App\Models\Medicine;
use App\Services\Medicines\MedicineSearchService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MedicineSearchServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_prefix_match_ranks_above_contains(): void
    {
        Medicine::factory()->create(['name' => 'Crocin']);
        Medicine::factory()->create(['name' => 'Macrocin']);
        Medicine::factory()->create(['name' => 'NotRelevant']);

        $results = app(MedicineSearchService::class)->search('crocin')->pluck('name')->all();

        $this->assertContains('Crocin', $results);
        $this->assertSame('Crocin', $results[0]);
    }

    public function test_inactive_medicines_excluded(): void
    {
        Medicine::factory()->create(['name' => 'ActiveMed', 'is_active' => true]);
        Medicine::factory()->create(['name' => 'InactiveMed', 'is_active' => false]);

        $results = app(MedicineSearchService::class)->search('Med')->pluck('name')->all();

        $this->assertContains('ActiveMed', $results);
        $this->assertNotContains('InactiveMed', $results);
    }

    public function test_capped_at_20_results(): void
    {
        Medicine::factory()->count(25)->create(['name' => 'Sample']);

        $results = app(MedicineSearchService::class)->search('Sample');
        $this->assertCount(20, $results);
    }

    public function test_below_min_length_returns_empty(): void
    {
        Medicine::factory()->create(['name' => 'Crocin']);

        $this->assertEmpty(app(MedicineSearchService::class)->search('c')->all());
    }
}
