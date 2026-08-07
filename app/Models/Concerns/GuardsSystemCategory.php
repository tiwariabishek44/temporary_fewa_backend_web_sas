<?php

namespace App\Models\Concerns;

use App\Services\Medicines\Exceptions\SystemCategoryException;

/**
 * Medicine Catalog v2 §6.1 — makes the FIXED trade-role categories undeletable
 * at the MODEL level, so no code path can slip past the guard: not the admin
 * panel, not a console command, not a future service, not a stray tinker call.
 *
 * TradeCategoryService carries the same guard and produces the friendly message;
 * this is the backstop. "Guard in model AND UI-facing service" is the spec's
 * wording and it means both, not either.
 *
 * Shared by BusinessCategory and NcdaBusinessCategory (the directory fork), which
 * are otherwise independent models over two different tables.
 *
 * Two guards, both keyed on the PERSISTED `is_system` flag:
 *
 *   1. DELETION is refused outright.
 *   2. The SLUG is FROZEN. Renaming the display name stays allowed — an admin who
 *      wants to call the Wholesaler role something else in their market is free to
 *      — but the slug may not move.
 *
 * ## Why the slug freeze is not optional
 * Every matrix in Settings (§7.1 capabilities, §7.2 moderation, §7.4
 * communication) is keyed by the category SLUG. `CategoriesIndex::save()`
 * recomputes the slug from `name_en` on every save, so renaming "Manufacturer" to
 * "Manufacturers (Pharma)" used to re-slug the row to `manufacturers-pharma` —
 * which instantly:
 *   - drops the business out of every matrix row ⇒ EVERY capability of EVERY
 *     business in that trade role becomes false (company claims start being
 *     denied), and
 *   - makes the next `medicines:sync-trade-roles` (`firstOrNew(['slug' => …])`)
 *     create a DUPLICATE category, stranding every listing on the drifted row.
 *
 * `SlugGenerator::generate()` also collides against LISTING slugs rather than
 * category slugs, so even an edit that never touches `name_en` could re-slug a
 * role to `manufacturer-2`. Freezing the slug on the model closes both, and does
 * it for every call site — admin panel, console command, seeder, future service,
 * stray tinker call — not just the two Livewire components we happen to know about.
 */
trait GuardsSystemCategory
{
    protected static function bootGuardsSystemCategory(): void
    {
        static::deleting(function ($category): void {
            if ((bool) $category->is_system === true) {
                throw SystemCategoryException::cannotDelete((string) $category->slug);
            }
        });

        static::saving(function ($category): void {
            // A brand-new row picks its own slug — that is how seeding works.
            if (! $category->exists) {
                return;
            }

            // The PERSISTED flag decides, never the incoming one: an update that
            // also carries `is_system => false` must not thereby unlock the slug
            // in that same write.
            if (! (bool) $category->getRawOriginal('is_system')) {
                return;
            }

            // Revert rather than throw: the rename itself is legitimate and must
            // still succeed. Throwing here would 500 an admin who only changed the
            // display name, because save() recomputes the slug unconditionally.
            if ($category->isDirty('slug')) {
                $category->slug = $category->getRawOriginal('slug');
            }
        });
    }

    public function isSystem(): bool
    {
        return (bool) $this->is_system;
    }
}
