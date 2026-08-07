<?php

namespace App\Support\Availability;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use stdClass;

class GenericBusinessSource implements BusinessSource
{
    protected string $table = 'business_listings';

    /**
     * The categories table this directory's `category_id` points at. Overridden
     * by the NCDA fork.
     *
     * Medicine Catalog v2 §6.1: the business CATEGORY *is* the trade role
     * (Manufacturer / Importer / Wholesaler-Supplier / Retailer), so the gate
     * layer needs its slug. It is resolved HERE, in the adapter, precisely so no
     * caller ever hardcodes a categories table — the same reason the listing
     * table itself is behind this interface.
     */
    protected string $categoryTable = 'business_categories';

    public function key(): string
    {
        return $this->table;
    }

    public function tableExists(): bool
    {
        return Schema::hasTable($this->table);
    }

    public function find(int $id): ?BusinessRef
    {
        if (! $this->tableExists()) {
            return null;
        }

        $row = $this->query()->where("{$this->table}.id", $id)->first();

        return $row ? $this->map($row) : null;
    }

    public function forUser(int $userId): ?BusinessRef
    {
        if (! $this->tableExists()) {
            return null;
        }

        $row = $this->query()
            ->where("{$this->table}.user_id", $userId)
            ->where("{$this->table}.status", 'active')
            ->first();

        return $row ? $this->map($row) : null;
    }

    /**
     * Batch form of find(), keyed by listing id.
     *
     * Exists for the supplier directory (Medicine Catalog v2 §7.3), which resolves
     * one BusinessRef per approved medicine_claim on the page. Looping find() there
     * is a textbook N+1 — and worse than usual, because query() LEFT JOINs four
     * lookup tables, so it would be 4 joins × 20 rows per page.
     *
     * Ids not present (deleted since the claim was written) are simply absent from
     * the result: callers already have to treat a vanished listing as "no
     * business" rather than an error, exactly as find() requires.
     *
     * @param  list<int>  $ids
     * @return array<int, BusinessRef>
     */
    public function findMany(array $ids): array
    {
        if ($ids === [] || ! $this->tableExists()) {
            return [];
        }

        $refs = [];

        foreach ($this->query()->whereIn("{$this->table}.id", array_values(array_unique($ids)))->get() as $row) {
            $ref = $this->map($row);
            $refs[$ref->id] = $ref;
        }

        return $refs;
    }

    /**
     * Base query: every listing column, plus the joined category slug.
     *
     * LEFT join — `category_id` is nullable on both directory tables, and a
     * business with no category must still RESOLVE (it simply carries no trade
     * role, so every capability gate denies it; that is a gate decision, not a
     * lookup failure). Guarded by tableExists/hasColumn so a tenant DB that
     * predates categories still resolves businesses instead of erroring.
     */
    protected function query(): Builder
    {
        $query = DB::table($this->table)->select("{$this->table}.*");

        if (Schema::hasTable($this->categoryTable) && Schema::hasColumn($this->table, 'category_id')) {
            $query
                ->leftJoin(
                    "{$this->categoryTable} as bref_cat",
                    'bref_cat.id',
                    '=',
                    "{$this->table}.category_id"
                )
                ->addSelect('bref_cat.slug as bref_category_slug');

            // The DISPLAY name of the trade role, for the supplier directory. Both
            // category tables are hybrid-JSON i18n, so the localized value is read
            // off the `name_en`/`name_ne` GENERATED columns rather than by
            // JSON_EXTRACT-ing here. Guarded by hasColumn: a tenant DB that
            // predates the i18n conversion still resolves the slug (and so still
            // gates correctly) and merely carries no label.
            $this->addLocalizedName($query, 'bref_cat', 'bref_category_label', $this->categoryTable);
        }

        // Location, flattened to "Local level, District" — §6.5 types
        // BusinessRef.location as a scalar, and the mobile Supplier model parses
        // `location` as a String. LEFT joins throughout: both columns are nullable
        // and a business with no address must still RESOLVE.
        foreach ([
            ['local_levels', 'local_level_id', 'bref_ll'],
            ['districts', 'district_id', 'bref_dist'],
        ] as [$table, $fk, $alias]) {
            if (Schema::hasTable($table) && Schema::hasColumn($this->table, $fk)) {
                $query->leftJoin("{$table} as {$alias}", "{$alias}.id", '=', "{$this->table}.{$fk}");
                $this->addLocalizedName($query, $alias, "{$alias}_name", $table);
            }
        }

        return $query;
    }

    /**
     * Select the current locale's name off a hybrid-JSON i18n lookup table,
     * falling back to English — which every one of these tables declares NOT NULL,
     * so the fallback always yields a value.
     *
     * COALESCE rather than a PHP-side pick because `name_ne` is nullable on
     * `districts` / `local_levels`: a Nepali-locale visitor must see the English
     * name, not a blank. Column names are internal constants, never user input.
     */
    protected function addLocalizedName(Builder $query, string $alias, string $as, string $table): void
    {
        if (! Schema::hasColumn($table, 'name_en')) {
            return;
        }

        $locale = app()->getLocale();

        if ($locale !== 'en' && Schema::hasColumn($table, "name_{$locale}")) {
            $query->addSelect(DB::raw("COALESCE({$alias}.name_{$locale}, {$alias}.name_en) as {$as}"));

            return;
        }

        $query->addSelect("{$alias}.name_en as {$as}");
    }

    protected function map(stdClass $row): BusinessRef
    {
        return new BusinessRef(
            id: (int) $row->id,
            name: (string) $row->business_name,
            userId: isset($row->user_id) ? (int) $row->user_id : null,
            provinceId: isset($row->province_id) ? (int) $row->province_id : null,
            districtId: isset($row->district_id) ? (int) $row->district_id : null,
            localLevelId: isset($row->local_level_id) ? (int) $row->local_level_id : null,
            gpsLat: isset($row->gps_lat) ? (float) $row->gps_lat : null,
            gpsLng: isset($row->gps_lng) ? (float) $row->gps_lng : null,
            status: (string) $row->status,
            source: $this->key(),
            categoryId: isset($row->category_id) ? (int) $row->category_id : null,
            categorySlug: isset($row->bref_category_slug) ? (string) $row->bref_category_slug : null,
            phone: isset($row->phone_primary) ? (string) $row->phone_primary : null,
            categoryLabel: isset($row->bref_category_label) ? (string) $row->bref_category_label : null,
            locationLabel: $this->locationLabel($row),
        );
    }

    /**
     * "Local level, District" — the narrowest parts first, both optional.
     * Null (not an empty string) when neither resolved, so callers can tell
     * "no address on file" from "an address that formats to nothing".
     */
    protected function locationLabel(stdClass $row): ?string
    {
        $parts = array_values(array_filter([
            isset($row->bref_ll_name) ? trim((string) $row->bref_ll_name) : null,
            isset($row->bref_dist_name) ? trim((string) $row->bref_dist_name) : null,
        ], static fn (?string $part): bool => $part !== null && $part !== ''));

        return $parts === [] ? null : implode(', ', $parts);
    }
}
