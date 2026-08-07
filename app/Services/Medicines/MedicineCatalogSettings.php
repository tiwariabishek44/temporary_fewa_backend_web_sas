<?php

namespace App\Services\Medicines;

use App\Models\AppSetting;
use App\Models\BusinessCategory;
use App\Models\NcdaBusinessCategory;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Schema;

/**
 * Medicine Catalog v2 settings (spec §7). The single reader/writer for every
 * `medicines.*` app_setting — Track D's capability/communication resolvers and
 * the Settings tab both go through here so there is exactly one interpretation
 * of the stored JSON.
 *
 * Storage follows the repo's existing pattern, no exceptions:
 *   READ  → Settings::get()            (tenant-scoped cache)
 *   WRITE → AppSetting::updateValue()  + Settings::flushCache()
 * There is NO Settings::set().
 *
 * FROZEN KEYS (five rows in `app_settings`, all `value_json`):
 *
 *   medicines.capabilities      { "<category_slug>": { "submit_medicines": bool,
 *                                                      "claim_medicines": bool,
 *                                                      "claim_company":   bool } }
 *   medicines.moderation        { "brand_submissions": "queue"|"instant",
 *                                 "company_claims":    "queue",           // ALWAYS queue, not overridable (§7.2)
 *                                 "medicine_claims":   { "<category_slug>": "queue"|"instant" } }
 *   medicines.public_visibility { "generic_library": bool, "definitions": bool, "brands": bool,
 *                                 "companies": bool, "supplier_directory": bool,
 *                                 "supplier_phone_requires_login": bool }
 *   medicines.communication     { "<sender_slug>": { "<recipient_slug>": bool } }
 *   medicines.catalog_defaults  { "default_price_tiers": ["mrp", …],
 *                                 "members_may_propose_companies": bool,
 *                                 "require_generic_on_submission": bool }
 *
 * Category slugs are the business-category slugs Track D seeds:
 *   manufacturer · importer · wholesaler-supplier · retailer · others
 * …plus any OPTIONAL category an admin adds to the business directory, which the
 * spec mandates as extra matrix rows (§6.1, §7.1).
 *
 * DENY-BY-DEFAULT (spec Appendix A.2), enforced HERE — in the reader — not in the
 * UI and not in the setters. A hostile, stale, or hand-edited `app_settings` row
 * grants NOTHING it should not: every slug is run through isGrantableCategory()
 * BEFORE its stored value is consulted, and one that fails is dropped rather than
 * merged. The four reader invariants, all forced on READ:
 *
 *   · `others` and any UNKNOWN slug get no capability and no message route.
 *     "Unknown" means: not one of the four fixed trade roles AND not an active row
 *     in the business directory. So `pharmacy-college` (a real optional category)
 *     works, while `totally-made-up-role` is denied — "not `others`" is NOT the
 *     same test as "known", and conflating the two is a fail-open hole.
 *     `others` matters most: it is the reassignment target when an optional
 *     category is deleted (§6.1), so it accumulates real listings over time.
 *   · `company_claims` moderation always reads back `queue` (§7.2, not overridable).
 *   · the communication diagonal always reads back false.
 *   · `mrp` can never be absent from `default_price_tiers` (§5.3).
 *
 * Persisting a hostile value against any of these achieves nothing.
 */
final class MedicineCatalogSettings
{
    /** Container-binding prefix for the per-request, per-tenant category memo. */
    private const CACHE_REGISTERED_SLUGS = 'medicines.registered_category_slugs';

    public const KEY_CAPABILITIES = 'medicines.capabilities';

    public const KEY_MODERATION = 'medicines.moderation';

    public const KEY_PUBLIC_VISIBILITY = 'medicines.public_visibility';

    public const KEY_COMMUNICATION = 'medicines.communication';

    public const KEY_CATALOG_DEFAULTS = 'medicines.catalog_defaults';

    /** Capability keys (columns of the §7.1 matrix). */
    public const CAP_SUBMIT_MEDICINES = 'submit_medicines';

    public const CAP_CLAIM_MEDICINES = 'claim_medicines';

    public const CAP_CLAIM_COMPANY = 'claim_company';

    /** Moderation subjects (§7.2). */
    public const MOD_BRAND_SUBMISSIONS = 'brand_submissions';

    public const MOD_COMPANY_CLAIMS = 'company_claims';

    public const MOD_MEDICINE_CLAIMS = 'medicine_claims';

    public const MODERATION_QUEUE = 'queue';

    public const MODERATION_INSTANT = 'instant';

    /**
     * The five FIXED price tiers (§5.2). `price_tiers` is a seeded, undeletable
     * list, so any tier outside this set is junk — a stored value that names one
     * is dropped rather than handed on to the add-brand form.
     */
    public const PRICE_TIERS = ['stockist', 'distributor', 'wholesale', 'retail', 'mrp'];

    /** MRP is compulsory on every brand submission (§5.3) — never droppable. */
    public const TIER_MRP = 'mrp';

    /** The four fixed trade roles (§6.1) + the permanent fallback. */
    public const CATEGORY_MANUFACTURER = 'manufacturer';

    public const CATEGORY_IMPORTER = 'importer';

    public const CATEGORY_WHOLESALER = 'wholesaler-supplier';

    public const CATEGORY_RETAILER = 'retailer';

    public const CATEGORY_OTHERS = 'others';

    /** @return list<string> */
    public static function capabilityKeys(): array
    {
        return [self::CAP_SUBMIT_MEDICINES, self::CAP_CLAIM_MEDICINES, self::CAP_CLAIM_COMPANY];
    }

    /**
     * The fixed, undeletable trade roles — the ONLY slugs that may ever hold a
     * capability or a message route.
     *
     * @return list<string>
     */
    public static function fixedCategories(): array
    {
        return [
            self::CATEGORY_MANUFACTURER,
            self::CATEGORY_IMPORTER,
            self::CATEGORY_WHOLESALER,
            self::CATEGORY_RETAILER,
        ];
    }

    /**
     * The deny gate (spec Appendix A.2: "`others` and any **unknown** slug are
     * denied every capability and every message route — deny by default").
     *
     * Everything the reader hands out — capabilities, message routes,
     * per-category moderation — passes through here first, and everything the
     * writer persists is filtered by it, so a slug that fails this can never be
     * granted anything no matter what is persisted.
     *
     * Three cases, in order:
     *
     *  1. null / '' / `others`  → DENIED, always.
     *     `others` is the orphan-reassignment fallback (§6.1): a listing lands
     *     there when its optional category is DELETED. Honouring a grant for it
     *     would hand capabilities to businesses precisely BECAUSE an admin
     *     removed their category — and because it is the reassignment target it
     *     accumulates real listings over time, which makes it the one direction
     *     where fail-open silently grows.
     *
     *  2. one of the four fixed trade roles → GRANTED.
     *     Checked against the CONSTANTS, not the directory: they are the spine of
     *     the matrix (§6.1) and must resolve even in a tenant that has not seeded
     *     them yet (the Settings tab warns about exactly that gap).
     *
     *  3. anything else → grantable ONLY IF it is a real, active category row in
     *     the business directory.
     *     The spec mandates admin-added optional categories as extra matrix rows
     *     (§6.1 "plus admin-addable optional categories"; §7.1 "Rows = the 4 fixed
     *     business categories (+ any optional ones)"), so `pharmacy-college` MUST
     *     keep working — otherwise an admin ticks a box for their own category,
     *     saves, and it silently does nothing. But an ARBITRARY slug that no
     *     category row backs (`totally-made-up-role`, a stale row from a deleted
     *     category, a hand-edit) is "unknown" in A.2's sense and is DENIED.
     *
     * Case 3 is the whole reason this gate touches the database: "not `others`"
     * is not the same test as "known", and only the directory can tell them apart.
     */
    public static function isGrantableCategory(?string $slug): bool
    {
        if ($slug === null || $slug === '' || $slug === self::CATEGORY_OTHERS) {
            return false;
        }

        if (in_array($slug, self::fixedCategories(), true)) {
            return true;
        }

        return in_array($slug, self::registeredCategorySlugs(), true);
    }

    /**
     * Active category slugs from the business directory — the set that makes an
     * optional admin-added category "known" rather than arbitrary.
     *
     * NCDA runs a fork of the directory, so both tables are consulted (the same
     * pair, in the same order, that SettingsPanel::resolveCategories() renders
     * from).
     *
     * Memoised in the CONTAINER, keyed by tenant — deliberately not in a static.
     * A static would outlive the request: a queued job that loops tenants would
     * gate tenant B against tenant A's categories, and a test that seeds a
     * category would leak that slug into every later test in the process. The
     * container is rebuilt per request and per test, so the memo cannot go stale
     * across either boundary.
     *
     * @return list<string>
     */
    private static function registeredCategorySlugs(): array
    {
        $key = self::memoKey();

        if (app()->bound($key)) {
            /** @var list<string> */
            return app()->make($key);
        }

        $slugs = [];

        foreach ([NcdaBusinessCategory::class, BusinessCategory::class] as $model) {
            /** @var class-string<\Illuminate\Database\Eloquent\Model> $model */
            $table = (new $model)->getTable();

            // A tenant that does not run the business directory at all has no
            // table — no optional categories exist there, so none are grantable.
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($model::query()->where('is_active', true)->pluck('slug') as $slug) {
                if (is_string($slug) && $slug !== '') {
                    $slugs[] = $slug;
                }
            }
        }

        $slugs = array_values(array_unique($slugs));

        app()->instance($key, $slugs);

        return $slugs;
    }

    /**
     * Drop the memo for the CURRENT tenant. Call after adding/renaming/deactivating
     * a category within a single request or test — otherwise the gate keeps
     * answering from the set it read before the change.
     */
    public static function flushCategoryCache(): void
    {
        app()->forgetInstance(self::memoKey());
    }

    /** Container key for the current tenant's category memo. */
    private static function memoKey(): string
    {
        return self::CACHE_REGISTERED_SLUGS.'.'.(tenant()?->getTenantKey() ?? 'central');
    }

    /**
     * Slugs the STORED rows grant that the reader refuses to honour — `others`, a
     * category that was since deleted or deactivated, or an invented slug.
     *
     * The reader already denies every one of them, so they are inert. They are
     * surfaced anyway because inert-but-invisible authorization state is its own
     * hazard: the Settings tab never draws a row for a non-grantable slug, so
     * without this an admin cannot SEE that a grant exists, cannot tell where it
     * came from, and cannot remove it through the UI. The tab renders these as a
     * warning strip; the next Save rewrites the row without them.
     *
     * @return list<string>
     */
    public static function nonGrantableStoredSlugs(): array
    {
        $slugs = [];

        foreach (array_keys(self::readArray(self::KEY_CAPABILITIES)) as $slug) {
            if (is_string($slug) && ! self::isGrantableCategory($slug)) {
                $slugs[] = $slug;
            }
        }

        foreach (self::readArray(self::KEY_COMMUNICATION) as $sender => $recipients) {
            if (is_string($sender) && ! self::isGrantableCategory($sender)) {
                $slugs[] = $sender;
            }

            foreach (is_array($recipients) ? array_keys($recipients) : [] as $recipient) {
                if (is_string($recipient) && ! self::isGrantableCategory($recipient)) {
                    $slugs[] = $recipient;
                }
            }
        }

        foreach (array_keys(self::readArray(self::KEY_MODERATION)[self::MOD_MEDICINE_CLAIMS] ?? []) as $slug) {
            if (is_string($slug) && ! self::isGrantableCategory($slug)) {
                $slugs[] = $slug;
            }
        }

        sort($slugs);

        return array_values(array_unique($slugs));
    }

    // ── Capabilities (§7.1) ──────────────────────────────────────────────

    /**
     * Full capability matrix: stored values merged over the defaults, but ONLY
     * for the four fixed trade roles. A stored row for `others` or any unknown
     * slug is dropped here rather than merged, so it can never reach `can()`.
     *
     * @return array<string, array<string, bool>>
     */
    public static function capabilities(): array
    {
        $stored = self::readArray(self::KEY_CAPABILITIES);
        $matrix = self::defaultCapabilities();

        foreach ($stored as $slug => $caps) {
            // A non-trade-role slug is DROPPED, not merged: the row may have been
            // hand-edited, imported, or left behind by an older build, and none of
            // those are permission to widen the matrix.
            if (! is_string($slug) || ! is_array($caps) || ! self::isGrantableCategory($slug)) {
                continue;
            }

            foreach (self::capabilityKeys() as $cap) {
                $matrix[$slug][$cap] = (bool) ($caps[$cap] ?? false);
            }
        }

        return $matrix;
    }

    /**
     * May a business in `$categorySlug` do `$capability`? Denies unless the
     * category is one of the four fixed trade roles AND the capability is one we
     * know about — `others`, unknown slugs, null and '' always get false.
     */
    public static function can(?string $categorySlug, string $capability): bool
    {
        if (! self::isGrantableCategory($categorySlug)) {
            return false;
        }

        if (! in_array($capability, self::capabilityKeys(), true)) {
            return false;
        }

        return (bool) (self::capabilities()[$categorySlug][$capability] ?? false);
    }

    /**
     * The capability row for one category — the payload behind
     * `GET me/medicines/capabilities` (spec §10).
     *
     * @return array<string, bool>
     */
    public static function capabilitiesFor(?string $categorySlug): array
    {
        $row = [];

        foreach (self::capabilityKeys() as $cap) {
            $row[$cap] = self::can($categorySlug, $cap);
        }

        return $row;
    }

    // ── Moderation (§7.2) ────────────────────────────────────────────────

    /**
     * @return array{brand_submissions: string, company_claims: string, medicine_claims: array<string, string>}
     */
    public static function moderation(): array
    {
        $stored = self::readArray(self::KEY_MODERATION);
        $defaults = self::defaultModeration();

        $claims = $defaults[self::MOD_MEDICINE_CLAIMS];

        if (is_array($stored[self::MOD_MEDICINE_CLAIMS] ?? null)) {
            foreach ($stored[self::MOD_MEDICINE_CLAIMS] as $slug => $mode) {
                // Only trade roles can claim medicines at all, so only they can
                // carry a claim-moderation mode. A stored `instant` against
                // `others` or an unknown slug is dropped — the same deny-by-default
                // direction as the capability matrix, one layer deeper.
                if (is_string($slug) && self::isGrantableCategory($slug)) {
                    $claims[$slug] = self::normaliseMode($mode);
                }
            }
        }

        return [
            self::MOD_BRAND_SUBMISSIONS => self::normaliseMode(
                $stored[self::MOD_BRAND_SUBMISSIONS] ?? $defaults[self::MOD_BRAND_SUBMISSIONS]
            ),
            // Company claims are ALWAYS queued (spec §7.2: "not overridable").
            // A stored value is deliberately ignored rather than trusted.
            self::MOD_COMPANY_CLAIMS => self::MODERATION_QUEUE,
            self::MOD_MEDICINE_CLAIMS => $claims,
        ];
    }

    /**
     * Moderation mode for one subject. `medicine_claims` is per business
     * category; the other two are global. Anything we do not recognise — an
     * unknown subject, a non-trade-role category — falls back to `queue`, the
     * safe end of the scale.
     */
    public static function moderationFor(string $subject, ?string $categorySlug = null): string
    {
        $moderation = self::moderation();

        return match ($subject) {
            self::MOD_BRAND_SUBMISSIONS => $moderation[self::MOD_BRAND_SUBMISSIONS],
            self::MOD_COMPANY_CLAIMS => self::MODERATION_QUEUE,
            self::MOD_MEDICINE_CLAIMS => self::isGrantableCategory($categorySlug)
                ? self::normaliseMode(
                    $moderation[self::MOD_MEDICINE_CLAIMS][$categorySlug] ?? self::MODERATION_QUEUE
                )
                : self::MODERATION_QUEUE,
            default => self::MODERATION_QUEUE,
        };
    }

    /** Convenience inverse of moderationFor() — "does this publish instantly?". */
    public static function autoApproves(string $subject, ?string $categorySlug = null): bool
    {
        return self::moderationFor($subject, $categorySlug) === self::MODERATION_INSTANT;
    }

    // ── Public visibility (§7.3) ─────────────────────────────────────────

    /** @return array<string, bool> */
    public static function publicVisibility(): array
    {
        $stored = self::readArray(self::KEY_PUBLIC_VISIBILITY);
        $visibility = self::defaultPublicVisibility();

        foreach ($visibility as $key => $default) {
            if (array_key_exists($key, $stored)) {
                $visibility[$key] = (bool) $stored[$key];
            }
        }

        return $visibility;
    }

    /** Is `$key` (e.g. `generic_library`) visible to anonymous visitors? */
    public static function isPubliclyVisible(string $key): bool
    {
        return (bool) (self::publicVisibility()[$key] ?? false);
    }

    /** Must an anonymous visitor log in before seeing supplier phone numbers? */
    public static function supplierPhoneRequiresLogin(): bool
    {
        return self::isPubliclyVisible('supplier_phone_requires_login');
    }

    // ── Communication matrix (§7.4) ──────────────────────────────────────

    /**
     * The message-route matrix, stored values merged over the defaults — but only
     * between the four fixed trade roles, and never on the diagonal.
     *
     * Both rules are applied HERE rather than only in saveCommunication(), because
     * a row that never went through the writer (hand-edit, import, older build) is
     * exactly the row we must not trust.
     *
     * @return array<string, array<string, bool>>
     */
    public static function communication(): array
    {
        $stored = self::readArray(self::KEY_COMMUNICATION);
        $matrix = self::defaultCommunication();

        foreach ($stored as $sender => $recipients) {
            if (! is_string($sender) || ! is_array($recipients) || ! self::isGrantableCategory($sender)) {
                continue;
            }

            foreach ($recipients as $recipient => $allowed) {
                if (! is_string($recipient) || ! self::isGrantableCategory($recipient)) {
                    continue;
                }

                // The diagonal is meaningless (a category never "messages itself"),
                // so it is forced off on READ as well as on write.
                $matrix[$sender][$recipient] = $sender === $recipient ? false : (bool) $allowed;
            }
        }

        return $matrix;
    }

    /**
     * May a business in `$senderSlug` message a business in `$recipientSlug`?
     * Both ends must be fixed trade roles, and a category never messages itself.
     */
    public static function mayMessage(?string $senderSlug, ?string $recipientSlug): bool
    {
        if (! self::isGrantableCategory($senderSlug) || ! self::isGrantableCategory($recipientSlug)) {
            return false;
        }

        if ($senderSlug === $recipientSlug) {
            return false;
        }

        return (bool) (self::communication()[$senderSlug][$recipientSlug] ?? false);
    }

    // ── Catalog defaults (§7.5) ──────────────────────────────────────────

    /** @return array{default_price_tiers: list<string>, members_may_propose_companies: bool, require_generic_on_submission: bool} */
    public static function catalogDefaults(): array
    {
        $stored = self::readArray(self::KEY_CATALOG_DEFAULTS);
        $defaults = self::defaultCatalogDefaults();

        $tiers = $defaults['default_price_tiers'];
        if (is_array($stored['default_price_tiers'] ?? null)) {
            $tiers = self::sanitiseTiers($stored['default_price_tiers']);
        }

        return [
            'default_price_tiers' => $tiers,
            'members_may_propose_companies' => (bool) ($stored['members_may_propose_companies']
                ?? $defaults['members_may_propose_companies']),
            'require_generic_on_submission' => (bool) ($stored['require_generic_on_submission']
                ?? $defaults['require_generic_on_submission']),
        ];
    }

    /** @return list<string> */
    public static function defaultPriceTiers(): array
    {
        return self::catalogDefaults()['default_price_tiers'];
    }

    public static function membersMayProposeCompanies(): bool
    {
        return self::catalogDefaults()['members_may_propose_companies'];
    }

    public static function requireGenericOnSubmission(): bool
    {
        return self::catalogDefaults()['require_generic_on_submission'];
    }

    // ── Writers ──────────────────────────────────────────────────────────

    /**
     * Persist the capability matrix. Non-trade-role slugs are dropped rather than
     * stored: the reader would deny them anyway, and a row that *looks* like it
     * grants `others` something is a trap for the next person to read it.
     *
     * @param  array<string, array<string, bool>>  $matrix
     */
    public static function saveCapabilities(array $matrix, ?int $updatedBy = null): void
    {
        $clean = [];

        foreach ($matrix as $slug => $caps) {
            if (! is_string($slug) || ! is_array($caps) || ! self::isGrantableCategory($slug)) {
                continue;
            }

            foreach (self::capabilityKeys() as $cap) {
                $clean[$slug][$cap] = (bool) ($caps[$cap] ?? false);
            }
        }

        self::writeJson(self::KEY_CAPABILITIES, $clean, $updatedBy);
    }

    /**
     * @param  array{brand_submissions?: string, medicine_claims?: array<string, string>}  $moderation
     */
    public static function saveModeration(array $moderation, ?int $updatedBy = null): void
    {
        $claims = [];

        foreach (($moderation[self::MOD_MEDICINE_CLAIMS] ?? []) as $slug => $mode) {
            if (is_string($slug) && self::isGrantableCategory($slug)) {
                $claims[$slug] = self::normaliseMode($mode);
            }
        }

        self::writeJson(self::KEY_MODERATION, [
            self::MOD_BRAND_SUBMISSIONS => self::normaliseMode(
                $moderation[self::MOD_BRAND_SUBMISSIONS] ?? self::MODERATION_QUEUE
            ),
            // Persisted for readability of the row; readers force `queue` anyway.
            self::MOD_COMPANY_CLAIMS => self::MODERATION_QUEUE,
            self::MOD_MEDICINE_CLAIMS => $claims,
        ], $updatedBy);
    }

    /**
     * @param  array<string, bool>  $visibility
     */
    public static function savePublicVisibility(array $visibility, ?int $updatedBy = null): void
    {
        $clean = [];

        foreach (self::defaultPublicVisibility() as $key => $default) {
            $clean[$key] = (bool) ($visibility[$key] ?? false);
        }

        self::writeJson(self::KEY_PUBLIC_VISIBILITY, $clean, $updatedBy);
    }

    /**
     * Persist the message-route matrix. Mirrors the reader: only routes between
     * fixed trade roles are stored, and the diagonal is forced off.
     *
     * @param  array<string, array<string, bool>>  $matrix
     */
    public static function saveCommunication(array $matrix, ?int $updatedBy = null): void
    {
        $clean = [];

        foreach ($matrix as $sender => $recipients) {
            if (! is_string($sender) || ! is_array($recipients) || ! self::isGrantableCategory($sender)) {
                continue;
            }

            foreach ($recipients as $recipient => $allowed) {
                if (! is_string($recipient) || ! self::isGrantableCategory($recipient)) {
                    continue;
                }

                // A business never "messages itself" as a category — the
                // diagonal is meaningless, so it is forced off.
                $clean[$sender][$recipient] = $sender === $recipient ? false : (bool) $allowed;
            }
        }

        self::writeJson(self::KEY_COMMUNICATION, $clean, $updatedBy);
    }

    /**
     * @param  array{default_price_tiers?: list<string>, members_may_propose_companies?: bool, require_generic_on_submission?: bool}  $defaults
     */
    public static function saveCatalogDefaults(array $defaults, ?int $updatedBy = null): void
    {
        self::writeJson(self::KEY_CATALOG_DEFAULTS, [
            'default_price_tiers' => self::sanitiseTiers($defaults['default_price_tiers'] ?? []),
            'members_may_propose_companies' => (bool) ($defaults['members_may_propose_companies'] ?? true),
            'require_generic_on_submission' => (bool) ($defaults['require_generic_on_submission'] ?? true),
        ], $updatedBy);
    }

    // ── Defaults (exactly the spec §7 tables) ────────────────────────────

    /** @return array<string, array<string, bool>> */
    public static function defaultCapabilities(): array
    {
        return [
            self::CATEGORY_MANUFACTURER => [
                self::CAP_SUBMIT_MEDICINES => true,
                self::CAP_CLAIM_MEDICINES => false,
                self::CAP_CLAIM_COMPANY => true,
            ],
            self::CATEGORY_IMPORTER => [
                self::CAP_SUBMIT_MEDICINES => true,
                self::CAP_CLAIM_MEDICINES => true,
                self::CAP_CLAIM_COMPANY => true,
            ],
            self::CATEGORY_WHOLESALER => [
                self::CAP_SUBMIT_MEDICINES => false,
                self::CAP_CLAIM_MEDICINES => true,
                self::CAP_CLAIM_COMPANY => false,
            ],
            self::CATEGORY_RETAILER => [
                self::CAP_SUBMIT_MEDICINES => false,
                self::CAP_CLAIM_MEDICINES => true,
                self::CAP_CLAIM_COMPANY => false,
            ],
        ];
    }

    /** @return array{brand_submissions: string, company_claims: string, medicine_claims: array<string, string>} */
    public static function defaultModeration(): array
    {
        $claims = [];

        foreach (self::fixedCategories() as $slug) {
            $claims[$slug] = self::MODERATION_QUEUE;
        }

        return [
            self::MOD_BRAND_SUBMISSIONS => self::MODERATION_QUEUE,
            self::MOD_COMPANY_CLAIMS => self::MODERATION_QUEUE,
            self::MOD_MEDICINE_CLAIMS => $claims,
        ];
    }

    /** @return array<string, bool> */
    public static function defaultPublicVisibility(): array
    {
        return [
            'generic_library' => true,
            'definitions' => true,
            'brands' => true,
            'companies' => true,
            'supplier_directory' => true,
            'supplier_phone_requires_login' => true,
        ];
    }

    /** @return array<string, array<string, bool>> */
    public static function defaultCommunication(): array
    {
        $m = self::CATEGORY_MANUFACTURER;
        $i = self::CATEGORY_IMPORTER;
        $w = self::CATEGORY_WHOLESALER;
        $r = self::CATEGORY_RETAILER;

        return [
            $m => [$m => false, $i => true, $w => true, $r => false],
            $i => [$m => true, $i => false, $w => true, $r => false],
            $w => [$m => false, $i => true, $w => false, $r => true],
            $r => [$m => true, $i => true, $w => true, $r => false],
        ];
    }

    /** @return array{default_price_tiers: list<string>, members_may_propose_companies: bool, require_generic_on_submission: bool} */
    public static function defaultCatalogDefaults(): array
    {
        return [
            // MRP is compulsory (§5.3); wholesale + retail are the two tiers a
            // contributor most often has to hand. The rest are opt-in per brand.
            // Canonical PRICE_TIERS order (cheapest → MRP), same as the seeded
            // price_tiers.sort_order, so the add-brand form reads consistently.
            'default_price_tiers' => ['wholesale', 'retail', self::TIER_MRP],
            'members_may_propose_companies' => true,
            'require_generic_on_submission' => true,
        ];
    }

    // ── Plumbing ─────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private static function readArray(string $key): array
    {
        $value = Settings::get($key, []);

        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : [];
        }

        return is_array($value) ? $value : [];
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private static function writeJson(string $key, array $value, ?int $updatedBy = null): void
    {
        AppSetting::updateValue($key, ['value_json' => $value], $updatedBy);

        Settings::flushCache();
    }

    private static function normaliseMode(mixed $mode): string
    {
        return $mode === self::MODERATION_INSTANT ? self::MODERATION_INSTANT : self::MODERATION_QUEUE;
    }

    /**
     * Keep only real tiers, in the canonical order, with MRP always present.
     *
     * Applied on READ as well as on write: the row can be edited outside the UI
     * (tinker, a bad import, a future migration), and Track C builds the
     * add-brand form straight off this list — an unknown tier there would have
     * no `price_tiers` row behind it.
     *
     * @param  array<int|string, mixed>  $tiers
     * @return list<string>
     */
    private static function sanitiseTiers(array $tiers): array
    {
        $clean = array_values(array_intersect(
            self::PRICE_TIERS,
            array_filter($tiers, 'is_string'),
        ));

        if (! in_array(self::TIER_MRP, $clean, true)) {
            $clean[] = self::TIER_MRP;
        }

        return $clean;
    }
}
