<?php

namespace App\Services\Medicines\Imports;

/**
 * Per-table tally for one `medicines:import-dims` run, plus any warnings the
 * source data provoked. Deliberately dumb: the importer owns all the logic.
 *
 * created/updated/unchanged are ROW counters and partition the rows DIMS offered
 * for a table, so `total` is the row count and a clean re-run is exactly
 * `created = updated = 0`.
 *
 * preserved/overwritten are COLUMN counters, orthogonal to those: they count
 * individual curated clinical columns the importer declined to overwrite (or, under
 * --force-clinical, did overwrite). They are deliberately NOT part of `total` — one
 * generic can contribute several — and every one of them is also named in warnings().
 */
class DimsImportReport
{
    /** @var array<string,array{created:int,updated:int,unchanged:int,preserved:int,overwritten:int}> */
    private array $tables = [];

    /** @var array<int,string> */
    private array $warnings = [];

    public function created(string $table, int $n = 1): void
    {
        $this->bump($table, 'created', $n);
    }

    public function updated(string $table, int $n = 1): void
    {
        $this->bump($table, 'updated', $n);
    }

    public function unchanged(string $table, int $n = 1): void
    {
        $this->bump($table, 'unchanged', $n);
    }

    /** A curated column whose admin value was kept instead of taking the DIMS one. */
    public function preserved(string $table, int $n = 1): void
    {
        $this->bump($table, 'preserved', $n);
    }

    /** A curated column DIMS was allowed to overwrite because --force-clinical was passed. */
    public function overwritten(string $table, int $n = 1): void
    {
        $this->bump($table, 'overwritten', $n);
    }

    public function warn(string $message): void
    {
        $this->warnings[] = $message;
    }

    /** @return array<string,array{created:int,updated:int,unchanged:int,preserved:int,overwritten:int}> */
    public function tables(): array
    {
        return $this->tables;
    }

    public function preservedFor(string $table): int
    {
        return $this->tables[$table]['preserved'] ?? 0;
    }

    public function overwrittenFor(string $table): int
    {
        return $this->tables[$table]['overwritten'] ?? 0;
    }

    /** @return array<int,string> */
    public function warnings(): array
    {
        return $this->warnings;
    }

    public function totalFor(string $table): int
    {
        $r = $this->tables[$table] ?? null;

        return $r === null ? 0 : $r['created'] + $r['updated'] + $r['unchanged'];
    }

    /** @return array<int,array{table:string,created:int,updated:int,unchanged:int,preserved:int,overwritten:int,total:int}> */
    public function rows(): array
    {
        $out = [];

        foreach ($this->tables as $table => $r) {
            $out[] = [
                'table'       => $table,
                'created'     => $r['created'],
                'updated'     => $r['updated'],
                'unchanged'   => $r['unchanged'],
                'preserved'   => $r['preserved'],
                'overwritten' => $r['overwritten'],
                'total'       => $r['created'] + $r['updated'] + $r['unchanged'],
            ];
        }

        return $out;
    }

    private function bump(string $table, string $key, int $n): void
    {
        $this->tables[$table] ??= [
            'created' => 0, 'updated' => 0, 'unchanged' => 0, 'preserved' => 0, 'overwritten' => 0,
        ];
        $this->tables[$table][$key] += $n;
    }
}
