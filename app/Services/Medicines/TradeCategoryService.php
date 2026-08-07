<?php

namespace App\Services\Medicines;

use App\Models\BusinessCategory;
use App\Models\NcdaBusinessCategory;
use App\Services\Medicines\Exceptions\SystemCategoryException;
use App\Support\Medicines\TradeRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Medicine Catalog v2 §6.1 — owns the trade-role categories: seeding them,
 * reconciling the legacy ones, and deleting the optional ones safely.
 *
 * ## Why it is source-aware
 * NCDA runs the directory FORK. The categories a claim gate reads live in
 * `ncda_business_categories` for NCDA and `business_categories` for the generic
 * module. Every method therefore takes a BUSINESS SOURCE key — the same key
 * BusinessSourceResolver uses — and never hardcodes a table.
 *
 * ## Why it does not touch other tenants
 * The trade-role ROWS are seeded only when the `medicines` module is installed
 * (NCDA-only, `only_tenants`). SeedDefaultCategories — which every other tenant's
 * directory install still runs — is deliberately left ALONE. A tenant without the
 * medicines module keeps `retail` / `suppliers` / `manufacturer` exactly as it
 * has them, with `is_system = false` on every row, so delete() behaves for them
 * precisely as it does today.
 */
final class TradeCategoryService
{
    /**
     * Business-source key → the category model for that directory.
     *
     * @var array<string, class-string<Model>>
     */
    private const CATEGORY_MODELS = [
        'ncda_business_listings' => NcdaBusinessCategory::class,
        'business_listings' => BusinessCategory::class,
    ];

    /**
     * Per-instance memo for isRegisteredCategory(), keyed "source|slug". The gate is
     * consulted once per matrix row per read; without this a single capability check
     * would re-query the category table half a dozen times.
     *
     * Scoped to the instance (not static) deliberately: a test that deactivates a
     * category and re-reads gets a freshly resolved service, so the memo can never go
     * stale across a behaviour change.
     *
     * @var array<string, bool>
     */
    private array $registered = [];

    /**
     * Seed + reconcile the five system categories for one directory. Idempotent —
     * safe to re-run on every module install and from a console command.
     *
     * ## Reconciliation (the part that must not orphan anything)
     * Two prior sources planted overlapping categories under different names:
     *   - SeedDefaultCategories → `retail`, `suppliers`, `manufacturer`
     *   - ImportWholesalePharmaciesCommand → `Wholesale`, `Retail`, `Importer`, `Manufacturer`
     *
     * We RENAME those rows IN PLACE (same primary key, new slug/name) rather than
     * creating fresh rows and deleting the old ones. Every listing pointing at
     * `retail` keeps its `category_id` and simply becomes a Retailer. Creating +
     * deleting would either null out those listings or force a bulk reassignment
     * — both lose information for zero benefit.
     */
    public function seedFor(string $source): void
    {
        $model = $this->modelFor($source);

        if (! Schema::hasTable((new $model)->getTable())) {
            return;
        }

        DB::transaction(function () use ($model): void {
            $this->reconcileLegacy($model);

            foreach (TradeRole::definitions() as $definition) {
                /** @var Model $category */
                $category = $model::query()->firstOrNew(['slug' => $definition['slug']]);

                // Write through the MODEL: `name_en`/`name_ne` are STORED
                // GENERATED columns on these tables (hybrid JSON i18n) and a raw
                // query-builder write to them errors. HasTranslatableJson routes
                // the suffix writes into the canonical `name` JSON base.
                //
                // forceFill, not fill: `is_system` is NOT mass-assignable (it is
                // the backstop on delete + the slug freeze, so no form may touch
                // it). This service is its one legitimate writer.
                $category->forceFill([
                    'name_en' => $definition['name_en'],
                    'name_ne' => $definition['name_ne'],
                    'is_system' => true,
                ]);

                // Never resurrect a role an admin has deliberately deactivated.
                if (! $category->exists) {
                    $category->is_active = true;
                }

                $category->slug = $definition['slug'];
                $category->save();
            }
        });
    }

    /**
     * Rename legacy categories onto their fixed-role slug, in place.
     *
     * Only renames when the target slug is not ALREADY held by a different row —
     * otherwise two rows would collide on the unique slug index. When a real
     * collision exists (both `retail` and `retailer` present), the legacy row is
     * left alone as an optional category; an admin can merge it by hand, and no
     * listing is harmed either way.
     *
     * @param  class-string<Model>  $model
     */
    private function reconcileLegacy(string $model): void
    {
        $aliases = TradeRole::legacyAliases();
        $definitions = collect(TradeRole::definitions())->keyBy('slug');

        foreach ($model::query()->get() as $category) {
            $slug = strtolower((string) $category->slug);

            // Already a fixed role under its final slug — just make sure the flag
            // is set (covers rows seeded before is_system existed).
            if (TradeRole::isSystem($slug)) {
                if (! $category->is_system) {
                    $category->is_system = true;
                    $category->save();
                }

                continue;
            }

            $name = strtolower(trim((string) $category->name_en));
            $target = $aliases[$slug] ?? $aliases[$name] ?? null;

            if ($target === null) {
                continue; // a genuinely optional, admin-added category — leave it.
            }

            $taken = $model::query()
                ->where('slug', $target)
                ->whereKeyNot($category->getKey())
                ->exists();

            if ($taken) {
                continue; // both forms exist; do not collide the unique slug index.
            }

            $definition = $definitions[$target];

            // forceFill — `is_system` is not mass-assignable (see seedFor). The
            // slug move is legal here precisely because the row is NOT yet
            // is_system: the model's saving hook freezes the slug only once the
            // PERSISTED flag is true, so this in-place rename still lands and every
            // subsequent one is refused.
            $category->forceFill([
                'name_en' => $definition['name_en'],
                'name_ne' => $definition['name_ne'],
                'is_system' => true,
            ]);
            $category->slug = $target;
            $category->save();
        }
    }

    /**
     * Delete an optional category, reassigning its listings to Others (§6.1).
     *
     * Three outcomes, in order:
     *   1. FIXED category → refuse. (The model's deleting hook refuses too; this
     *      is the UI-facing half that yields a message instead of a 500.)
     *   2. Others exists → reassign every listing to it, then delete. Listings are
     *      never left with a dangling or null category.
     *   3. Others does NOT exist (a tenant without the medicines module, i.e.
     *      every non-NCDA directory) → fall back to TODAY'S behaviour exactly:
     *      refuse to delete while listings still reference it. This is what keeps
     *      the change non-regressing for the live generic directory.
     *
     * @return int listings reassigned
     *
     * @throws SystemCategoryException
     */
    public function delete(Model $category, string $source): int
    {
        if ((bool) $category->is_system === true) {
            throw SystemCategoryException::cannotDelete((string) $category->slug);
        }

        return DB::transaction(function () use ($category, $source): int {
            $others = $this->others($source);
            $listingCount = $category->listings()->count();

            if ($listingCount > 0) {
                if ($others === null) {
                    throw new SystemCategoryException(
                        "category '{$category->slug}' still has {$listingCount} listing(s) and no Others fallback exists"
                    );
                }

                // Plain FK column — a bulk update is correct here and does not
                // touch any generated i18n column.
                $category->listings()->update(['category_id' => $others->getKey()]);
            }

            $category->delete();

            return $listingCount;
        });
    }

    /**
     * The permanent Others fallback for a directory, or null if not seeded.
     *
     * `is_system` is REQUIRED, not merely the slug. Any tenant's admin may have
     * created a category called "Others" (slug `others`, `is_system = false`) in
     * their own directory years ago — and matching on the slug alone would silently
     * enrol that row as a reassignment target, changing delete() from "refuse while
     * listings reference it" to "reassign and delete" for tenants who never asked
     * for the medicines module. Only a row this service seeded (is_system) counts.
     */
    public function others(string $source): ?Model
    {
        $model = $this->modelFor($source);

        return $model::query()
            ->where('slug', TradeRole::OTHERS)
            ->where('is_system', true)
            ->first();
    }

    /**
     * @return class-string<Model>
     */
    public function modelFor(string $source): string
    {
        return self::CATEGORY_MODELS[$source] ?? BusinessCategory::class;
    }

    /**
     * THE GATE (§7.1 + Appendix A.2) — may this category slug hold capabilities and
     * message routes at all? Read by CapabilityResolver and CommunicationResolver
     * before any settings row is consulted.
     *
     * Three clauses, in order:
     *
     *   1. null / empty          → NO.
     *   2. `others`              → NO, unconditionally. It is a real, active category,
     *      but it is the ORPHAN BUCKET: every listing whose optional category an admin
     *      deleted falls into it. Granting it anything hands rights to a pile of
     *      businesses nobody ever decided to grant them to.
     *   3. one of the four FIXED roles → YES.
     *   4. anything else         → only if it is a REGISTERED category: it must EXIST
     *      and be `is_active` in the directory.
     *
     * ## Why clause 4 is "registered", not "fixed"
     * §7.1 says the matrix rows are "the 4 fixed business categories (+ any optional
     * ones)", and the Settings tab draws live checkboxes for the optional ones. If the
     * reader denied every non-fixed slug, an admin would tick
     * `pharmacy-college → claim_medicines`, save, watch it redraw ticked — and it would
     * silently never work. A correct-looking screen over a dead feature is the exact
     * failure this codebase keeps shipping; the gate must not add another.
     *
     * A.2's word is "UNKNOWN", and an admin-added active category is not unknown — it
     * exists in the directory. `totally-made-up-role` is unknown. That distinction IS
     * this gate: a hostile or stale `app_settings` row naming a category that does not
     * exist (or has been deactivated) grants nothing.
     */
    public function mayHoldGrants(?string $slug, ?string $source = null): bool
    {
        if ($slug === null || $slug === '' || $slug === TradeRole::OTHERS) {
            return false;
        }

        if (TradeRole::isFixed($slug)) {
            return true;
        }

        return $this->isRegisteredCategory($slug, $source);
    }

    /**
     * Does this slug name a category that EXISTS and is ACTIVE in the directory?
     *
     * Deliberately keyed on the TABLE, not on TradeRoleDirectories::activeSources()
     * (which reads module enablement): this is a hot read path on every capability
     * check, and a tenant whose directory module flag is momentarily out of step must
     * not have every one of its businesses silently stripped of its capabilities.
     * When the caller knows the business's SOURCE (it always does on the
     * BusinessRef path) that source's table alone is consulted, which is exact.
     */
    public function isRegisteredCategory(?string $slug, ?string $source = null): bool
    {
        if ($slug === null || $slug === '') {
            return false;
        }

        $key = ($source ?? '*').'|'.$slug;

        if (array_key_exists($key, $this->registered)) {
            return $this->registered[$key];
        }

        $models = $source !== null
            ? [$this->modelFor($source)]
            : array_values(self::CATEGORY_MODELS);

        $found = false;

        foreach ($models as $model) {
            if (! Schema::hasTable((new $model)->getTable())) {
                continue;
            }

            $found = $model::query()
                ->where('slug', $slug)
                ->where('is_active', true)
                ->exists();

            if ($found) {
                break;
            }
        }

        return $this->registered[$key] = $found;
    }
}
