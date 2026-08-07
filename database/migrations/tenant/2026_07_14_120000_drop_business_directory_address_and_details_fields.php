<?php

use App\Models\BusinessListingFieldDefinition;
use App\Models\NcdaBusinessListingFieldDefinition;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Retire the free-text `address_line` and `details_en` custom-field definitions
 * from BOTH business-directory modules (`business_directory` and its NCDA fork
 * `ncda_business_directory`).
 *
 * WHY A MIGRATION AND NOT JUST THE SEEDER: `SeedDefaultFieldDefinitions` runs
 * once, at module-install time. Dropping the two rows from the seeder therefore
 * changes nothing for the ~13 tenants that ALREADY have the module installed —
 * their definitions live in the tenant DB and would keep rendering on the apply
 * form forever. The retirement has to be a tenant DATA migration, or it is a
 * no-op in production. (This is the "install-only seeder trap" that has bitten
 * this repo three times.)
 *
 * WHAT REPLACES THEM: the address is now the REQUIRED province / district /
 * local_level cascade — first-class FK columns on the listing row, filterable
 * and joinable. The free-text address was a second, competing address that no
 * filter could use; `details_en` was an unstructured blob.
 *
 * DESTRUCTIVENESS — READ BEFORE DEPLOY: `*_business_listing_field_values`
 * declares `field_definition_id` with `cascadeOnDelete`
 * (2026_07_03_100300_create_ncda_business_listing_field_values_table.php:14),
 * so deleting a definition PERMANENTLY deletes every member-entered value for
 * it. That is the intent (the data is being replaced by the structured
 * cascade), but it is irreversible: `down()` can restore the two DEFINITIONS,
 * never the values members typed into them.
 *
 * Idempotent: re-running finds nothing to delete and is a no-op. Safe on
 * tenants that never had either module (the table check short-circuits).
 */
return new class extends Migration
{
    /** Definition keys retired from the apply form, per module table. */
    private const RETIRED_KEYS = ['address_line', 'details_en'];

    public function up(): void
    {
        if (Schema::hasTable('business_listing_field_definitions')) {
            BusinessListingFieldDefinition::query()
                ->whereIn('key', self::RETIRED_KEYS)
                ->get()
                // delete() row-by-row (not a mass ->delete()) so the DB-level
                // cascade on field_values fires through a real DELETE per row
                // and any future model events still run.
                ->each(fn (BusinessListingFieldDefinition $def) => $def->delete());
        }

        if (Schema::hasTable('ncda_business_listing_field_definitions')) {
            NcdaBusinessListingFieldDefinition::query()
                ->whereIn('key', self::RETIRED_KEYS)
                ->get()
                ->each(fn (NcdaBusinessListingFieldDefinition $def) => $def->delete());
        }
    }

    /**
     * Restore the two definitions with their original type / labels / sort
     * order, so a rollback puts the apply form back exactly as it was.
     *
     * The member-entered VALUES cannot be restored — they were cascade-deleted
     * by up(). A rolled-back tenant gets the two empty fields back.
     *
     * Labels are written through the models so the `HasTranslatableJson` trait
     * maps `label_en`/`label_ne` onto the canonical `label` JSON column (both
     * suffix columns are STORED GENERATED since the 2026_07_10 hybrid-i18n wave
     * and cannot be written to directly).
     */
    public function down(): void
    {
        if (Schema::hasTable('business_listing_field_definitions')) {
            foreach ($this->retiredDefinitions(BusinessListingFieldDefinition::class) as $row) {
                BusinessListingFieldDefinition::query()->updateOrCreate(['key' => $row['key']], $row);
            }
        }

        if (Schema::hasTable('ncda_business_listing_field_definitions')) {
            foreach ($this->retiredDefinitions(NcdaBusinessListingFieldDefinition::class) as $row) {
                NcdaBusinessListingFieldDefinition::query()->updateOrCreate(['key' => $row['key']], $row);
            }
        }
    }

    /**
     * @param  class-string<BusinessListingFieldDefinition|NcdaBusinessListingFieldDefinition>  $model
     * @return array<int, array<string, mixed>>
     */
    private function retiredDefinitions(string $model): array
    {
        return [
            [
                'key' => 'details_en',
                'type' => $model::TYPE_TEXTAREA,
                'label_en' => 'Details (English)',
                'label_ne' => 'विवरण (अंग्रेजी)',
                'is_required' => false,
                'is_public' => true,
                'sort_order' => 60,
            ],
            [
                'key' => 'address_line',
                'type' => $model::TYPE_TEXT,
                'label_en' => 'Address',
                'label_ne' => 'ठेगाना',
                'is_required' => false,
                'is_public' => true,
                'sort_order' => 80,
            ],
        ];
    }
};
