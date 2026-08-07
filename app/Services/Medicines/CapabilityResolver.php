<?php

namespace App\Services\Medicines;

use App\Support\Availability\BusinessRef;
use App\Support\Medicines\MedicineCapability;

/**
 * Medicine Catalog v2 §7.1 + §7.2 — answers TWO questions about a business:
 *
 *   1. "May THIS business do X?"            → allows() / capabilitiesFor()
 *   2. "…and does X need approval first?"   → moderationFor()
 *
 * Both are read out of the Settings capability/moderation matrices, keyed by the
 * business's CATEGORY SLUG (its trade role). The category arrives on the
 * BusinessRef, which the BusinessSource adapter populated — so this class never
 * touches a directory table and works identically on the NCDA fork.
 *
 * ## Fail-closed
 * A business with no listing, no category, or a category absent from the matrix
 * gets NOTHING. An unconfigured tenant falls back to the spec §7.1 defaults,
 * never to "allow". A Retailer must not be able to submit a brand when the matrix
 * says no — including when the matrix simply has no opinion.
 *
 * ## COLLAPSED (Wave-2 hardening) — one reader of the keys
 * Track D and Wave-0 Foundation landed in parallel and BOTH read the
 * `medicines.capabilities` / `medicines.moderation` keys directly. That
 * duplication is now gone: MedicineCatalogSettings is the SINGLE reader/writer of
 * the raw settings, and this class delegates every key read/write to it —
 *
 *   matrix()                          → MedicineCatalogSettings::capabilities()
 *   capabilitiesFor()/allows() inner  → MedicineCatalogSettings::can($slug, $cap)
 *   moderationFor()                   → MedicineCatalogSettings::moderationFor(...)
 *   setMatrix()/setModeration()       → saveCapabilities()/saveModeration()
 *
 * What this class KEEPS — and what MedicineCatalogSettings' slug-level API cannot
 * express — are the two guards over a BusinessRef: the listing must EXIST and be
 * APPROVED, and its category is gated against the business's OWN directory source
 * (source-aware `mayHoldGrants($slug, $source)`), which is exact where the
 * slug-level gate can only ask "does any directory know this slug?". Those guards
 * are strictly narrower-or-equal to the slug-level gate, so delegating the raw
 * read behind them does not widen anything.
 */
final class CapabilityResolver
{
    public function __construct(private readonly TradeCategoryService $categories) {}

    /** @var string value_json: { "<category_slug>": { "<capability>": bool } } */
    public const KEY_CAPABILITIES = MedicineCatalogSettings::KEY_CAPABILITIES;

    /**
     * @var string value_json: {
     *             "brand_submissions": "queue"|"instant",
     *             "medicine_claims": { "<category_slug>": "queue"|"instant" }
     *             }
     */
    public const KEY_MODERATION = MedicineCatalogSettings::KEY_MODERATION;

    /**
     * The full capability matrix: category slug → capability → bool, read from the
     * single settings reader. Non-grantable slugs (`others`, unknown, a stale row)
     * are dropped by the reader rather than listed as all-false — the deny is the
     * same either way, and the effective gate below denies them regardless.
     *
     * @return array<string, array<string, bool>>
     */
    public function matrix(): array
    {
        return MedicineCatalogSettings::capabilities();
    }

    /**
     * What this business may do. A null ref (no listing at all) can do nothing —
     * this is the "non-member with no business" case, and the answer is the same
     * as for a member with no business: no capabilities.
     *
     * @return array<string, bool>
     */
    public function capabilitiesFor(?BusinessRef $business): array
    {
        $denied = array_fill_keys(MedicineCapability::all(), false);

        if ($business === null || ! $business->isApproved() || $business->categorySlug === null) {
            return $denied;
        }

        // The gate, evaluated against the business's OWN directory (its source) —
        // which is exact, where the slug-level reader can only ask "does any
        // directory know this slug?". A business in `others`, or in a category
        // that has been deleted or deactivated out from under it, holds NOTHING.
        if (! $this->categories->mayHoldGrants($business->categorySlug, $business->source)) {
            return $denied;
        }

        foreach (MedicineCapability::all() as $capability) {
            $denied[$capability] = MedicineCatalogSettings::can($business->categorySlug, $capability);
        }

        return $denied;
    }

    /**
     * The gate. Every claim/submission service calls this before writing.
     *
     * Note it also requires the listing to be APPROVED (`status = active`): a
     * business still pending directory moderation cannot start claiming
     * medicines, or the claim queue becomes a way to bypass the listing queue.
     */
    public function allows(?BusinessRef $business, string $capability): bool
    {
        if (! MedicineCapability::isValid($capability)) {
            return false;
        }

        return $this->capabilitiesFor($business)[$capability] ?? false;
    }

    /**
     * Whether the given act by the given business needs admin approval.
     *
     * - CLAIM_COMPANY  → ALWAYS `queue`. Not overridable (§7.2): the identity
     *   claim grants brand-editing rights over a company, so it can never
     *   auto-approve, whatever the settings row says.
     * - SUBMIT_MEDICINES → tenant-wide, from settings; default `queue`.
     * - CLAIM_MEDICINES → per-category, from settings; default `queue`.
     *
     * @return string MedicineCapability::MODERATION_QUEUE|MODERATION_INSTANT
     */
    public function moderationFor(?BusinessRef $business, string $capability): string
    {
        if ($capability === MedicineCapability::CLAIM_COMPANY) {
            return MedicineCapability::MODERATION_QUEUE;
        }

        if ($capability === MedicineCapability::SUBMIT_MEDICINES) {
            return MedicineCatalogSettings::moderationFor(MedicineCatalogSettings::MOD_BRAND_SUBMISSIONS);
        }

        $slug = $business?->categorySlug;

        // A category that may hold no capability can never reach a moderation
        // decision anyway — but keep the read fail-closed rather than letting a
        // settings row hand `others` (or a slug naming no category) an `instant`
        // lane. The source-aware gate stays HERE; the reader below re-applies its
        // own slug-level gate, and the two agree because source-aware is narrower.
        if (! $this->categories->mayHoldGrants($slug, $business?->source)) {
            return MedicineCapability::MODERATION_QUEUE;
        }

        return MedicineCatalogSettings::moderationFor(MedicineCatalogSettings::MOD_MEDICINE_CLAIMS, $slug);
    }

    public function autoApproves(?BusinessRef $business, string $capability): bool
    {
        return $this->moderationFor($business, $capability) === MedicineCapability::MODERATION_INSTANT;
    }

    /**
     * Persist the capability matrix (Settings UI, Wave 2). Delegates to the single
     * writer, which drops non-grantable slugs (the reader denies them anyway, and
     * a stored row that *looks* like it grants `others` something is a trap).
     *
     * @param  array<string, array<string, bool>>  $matrix
     */
    public function setMatrix(array $matrix, ?int $updatedBy = null): void
    {
        MedicineCatalogSettings::saveCapabilities($matrix, $updatedBy);
    }

    /**
     * Persist the moderation policy (Settings UI, Wave 2). Company claims are
     * deliberately NOT accepted here — they are always queued.
     *
     * @param  array<string, string>  $medicineClaimsByCategory
     */
    public function setModeration(
        string $brandSubmissions,
        array $medicineClaimsByCategory,
        ?int $updatedBy = null
    ): void {
        MedicineCatalogSettings::saveModeration([
            MedicineCatalogSettings::MOD_BRAND_SUBMISSIONS => $brandSubmissions,
            MedicineCatalogSettings::MOD_MEDICINE_CLAIMS => $medicineClaimsByCategory,
        ], $updatedBy);
    }
}
