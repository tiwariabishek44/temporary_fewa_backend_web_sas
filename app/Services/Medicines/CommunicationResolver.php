<?php

namespace App\Services\Medicines;

use App\Support\Availability\BusinessRef;

/**
 * Medicine Catalog v2 §7.4 — the communication matrix: who may MESSAGE whom
 * across the trade hierarchy.
 *
 * The existing chat system is the transport; this only gates it. Rows = sender
 * category, columns = recipient category. The matrix is asymmetric by design and
 * independently editable in both directions — a Retailer may open a conversation
 * with a Manufacturer while the Manufacturer may not cold-message Retailers.
 *
 * Fail-closed, like CapabilityResolver: an unknown or missing category on either
 * side denies. Both parties must have an APPROVED listing — a business still
 * pending directory moderation cannot message anyone.
 *
 * ## COLLAPSED (Wave 2) — one reader/writer of the key
 * This class used to hardcode a DUPLICATE of `medicines.communication` and read it
 * directly via Settings::getArray(), despite its own merge note saying it should
 * delegate. CapabilityResolver was collapsed onto MedicineCatalogSettings; this one
 * was missed. It is done now:
 *
 *   matrix()      → MedicineCatalogSettings::communication()
 *   setMatrix()   → MedicineCatalogSettings::saveCommunication()
 *
 * The bug that motivated it was on the WRITE side. Both readers force the
 * invariants, so nothing failed open — but setMatrix() persisted with NO diagonal
 * forcing and NO grantable-slug filter, while saveCommunication() applied both. Two
 * writers put DIFFERENT SHAPES into one row: a setMatrix() write left a
 * non-grantable grant sitting in `app_settings` which the reader dutifully ignored
 * and SettingsPanel::$staleGrants then surfaced as a phantom "stale grant" warning
 * — an alarm about a row the admin never wrote, pointing at nothing they could act
 * on. One writer, one shape.
 *
 * What this class KEEPS — and what the slug-level API cannot express — are the
 * BusinessRef-level guards in canMessage(): both parties' listings must be
 * APPROVED, the same-LISTING self-message allowance, and the source-aware category
 * gate (each party judged against its OWN directory, which matters on the NCDA
 * fork). Those are strictly narrower than the slug-level gate, so delegating the
 * raw read behind them widens nothing.
 *
 * Note the reader's deny is expressed as a DROPPED key, not a present-false one
 * (same as CapabilityResolver::matrix()): `others`, unknown slugs and stale rows do
 * not appear in the matrix at all. Every consumer here reads through `?? false`, so
 * absent and false are the same answer.
 *
 * ## Enforcement is NOT wired yet — deliberately (§5.7)
 * canMessage() still has no production caller: its consumer is the Wave-3 "Contact
 * supplier" CTA. Wiring a gate against a caller nobody has designed is exactly how
 * the §5.1 moderation split-brain happened. Wave 2 de-duplicates the storage; Wave
 * 3 supplies the consumer.
 */
final class CommunicationResolver
{
    public function __construct(private readonly TradeCategoryService $categories) {}

    /**
     * @var string value_json: { "<sender_slug>": { "<recipient_slug>": bool } }
     *
     * Aliased, not re-declared: a second literal `'medicines.communication'` is a
     * second source of truth waiting to drift. Same shape as
     * CapabilityResolver::KEY_CAPABILITIES.
     */
    public const KEY_COMMUNICATION = MedicineCatalogSettings::KEY_COMMUNICATION;

    /**
     * The full matrix: sender slug → recipient slug → bool, read from the single
     * settings reader — which merges stored values over the defaults per-cell (so
     * adding a category later does not blank existing rows) and forces the spec's
     * invariants on READ: the diagonal is false, and `others`/unknown/stale slugs
     * are denied every route in both directions.
     *
     * Forcing on read rather than only on write is the load-bearing part: a
     * write-side guard cannot reach a row that was hand-edited, restored from a
     * backup, or written by an older build. MedicineCatalogSettings::communication()
     * applies both invariants there — see its docblock.
     *
     * @return array<string, array<string, bool>>
     */
    public function matrix(): array
    {
        return MedicineCatalogSettings::communication();
    }

    /**
     * May $sender start/continue a conversation with $recipient?
     */
    public function canMessage(?BusinessRef $sender, ?BusinessRef $recipient): bool
    {
        if ($sender === null || $recipient === null) {
            return false;
        }

        if (! $sender->isApproved() || ! $recipient->isApproved()) {
            return false;
        }

        if ($sender->categorySlug === null || $recipient->categorySlug === null) {
            return false;
        }

        // A business may always talk to itself (same listing) — this is not a
        // trade relationship, it's the same account on two surfaces.
        if ($sender->source === $recipient->source && $sender->id === $recipient->id) {
            return true;
        }

        // Spec A.2: `others` and any UNKNOWN category are denied every message route.
        // Evaluated against each party's OWN directory (its source), which is exact.
        // Redundant with matrix()'s forceInvariants(), and kept anyway — this is the
        // method every caller actually gates on.
        if (! $this->categories->mayHoldGrants($sender->categorySlug, $sender->source)
            || ! $this->categories->mayHoldGrants($recipient->categorySlug, $recipient->source)) {
            return false;
        }

        return (bool) ($this->matrix()[$sender->categorySlug][$recipient->categorySlug] ?? false);
    }

    /**
     * The recipient categories this sender may contact — for hiding the
     * "Contact supplier" button rather than 403ing after the tap.
     *
     * @return array<int, string>
     */
    public function allowedRecipientsFor(?BusinessRef $sender): array
    {
        if ($sender === null
            || ! $sender->isApproved()
            || ! $this->categories->mayHoldGrants($sender->categorySlug, $sender->source)) {
            return [];
        }

        $row = $this->matrix()[$sender->categorySlug] ?? [];

        return array_values(array_keys(array_filter($row, static fn (bool $allowed): bool => $allowed)));
    }

    /**
     * Persist the matrix (Settings UI, Wave 2). Delegates to the single writer,
     * which forces the diagonal off and drops non-grantable slugs.
     *
     * This method used to do neither, so it and MedicineCatalogSettings::
     * saveCommunication() persisted DIFFERENT SHAPES into the same row — and a
     * setMatrix() write surfaced in SettingsPanel::$staleGrants as a phantom stale
     * grant. Both readers denied the difference, so it never failed open; it just
     * raised an alarm about a row the admin never wrote.
     *
     * @param  array<string, array<string, bool>>  $matrix
     */
    public function setMatrix(array $matrix, ?int $updatedBy = null): void
    {
        MedicineCatalogSettings::saveCommunication($matrix, $updatedBy);
    }
}
