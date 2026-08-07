<?php

namespace Database\Seeders;

use App\Services\Medicines\DefinitionImportService;
use Illuminate\Database\Seeder;

/**
 * Seeds the 16-term medicine terminology glossary from DIMS `terminology.json`.
 *
 * Idempotent — re-running updates in place, never duplicates. The real work
 * lives in DefinitionImportService so `medicines:import-dims` (Track A) can run
 * the same import from the CLI without going through the seeder.
 */
class MedicineDefinitionSeeder extends Seeder
{
    public function run(): void
    {
        $counts = app(DefinitionImportService::class)->import();

        $this->command?->info(sprintf(
            'Definitions: %d created, %d updated (%d terms).',
            $counts['created'],
            $counts['updated'],
            $counts['total'],
        ));
    }
}
