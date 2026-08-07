<?php

namespace App\Services\Medicines;

use App\Support\Availability\BusinessRef;
use App\Support\Availability\BusinessSourceResolver;

/**
 * Medicine Catalog v2 §6.5 — the ONLY way medicine-catalog code is allowed to
 * find "the caller's business".
 *
 * ## Why this exists
 * `BusinessSourceResolver::for($key)` needs a KEY. Availability Networks has one
 * to hand — each network row stores the `business_source` an admin picked. The
 * medicine catalog has no such row: a member just taps "claim this medicine", and
 * the code has to work out which directory that member's business lives in.
 *
 * The wrong answer is to hardcode `business_listings`. NCDA — the ONLY tenant
 * that gets this module (`only_tenants: ['ncda']`) — runs the FORK
 * (`ncda_business_listings`). Hardcoding the generic table would make every
 * claim path silently no-op on the one tenant that has the feature. That is
 * exactly why `ProductListing`, which binds only to the generic table, could not
 * be reused here.
 *
 * So we ASK EACH SOURCE, fork first. Each adapter self-guards with tableExists(),
 * so a tenant that lacks a given directory simply misses. A user can only own one
 * listing per directory (both tables carry unique(user_id)), and in practice a
 * tenant runs one directory or the other — so the first hit is the answer.
 */
final class MarketBusinessResolver
{
    /**
     * Search order. The NCDA fork is asked FIRST: it is the only directory a
     * medicines tenant actually runs, so on the real tenant we hit on the first
     * probe and never touch the generic table.
     *
     * @var array<int, string>
     */
    public const SOURCES = ['ncda_business_listings', 'business_listings'];

    public function __construct(private readonly BusinessSourceResolver $sources) {}

    /**
     * The user's active business listing, wherever it lives — or null when the
     * user owns no approved listing.
     *
     * NOTE membership is NOT consulted (§6.2). ANY registered user may own a
     * listing; ownership, not membership, is the authorization mechanism.
     */
    public function forUser(int $userId): ?BusinessRef
    {
        foreach (self::SOURCES as $key) {
            $source = $this->sources->for($key);

            if (! $source->tableExists()) {
                continue;
            }

            $ref = $source->forUser($userId);

            if ($ref !== null) {
                return $ref;
            }
        }

        return null;
    }

    /**
     * Rehydrate a stored (source, id) pair — the shape every claim row and
     * `companies.business_listing_*` persists. Returns null when the listing has
     * since been deleted, which callers must treat as "no business" rather than
     * as an error.
     */
    public function find(?string $source, ?int $id): ?BusinessRef
    {
        if ($source === null || $id === null) {
            return null;
        }

        $adapter = $this->sources->for($source);

        // BusinessSourceResolver::for() falls back to the GENERIC source for any
        // unrecognised key. Silently resolving an 'ncda_business_listings' id
        // against `business_listings` would return the WRONG BUSINESS — a real
        // row, just someone else's. Verify the adapter is the one we asked for.
        if ($adapter->key() !== $source || ! $adapter->tableExists()) {
            return null;
        }

        return $adapter->find($id);
    }

    /**
     * Rehydrate MANY (source, id) pairs at once — the supplier directory's read
     * path (§7.3), which holds one approved claim per row and needs the business
     * behind each.
     *
     * Grouped BY SOURCE and issued as one query per source, so a page of claims
     * costs one query (in practice: NCDA runs a single directory), not one per
     * row. The same adapter-identity check as find() applies per group — an
     * unrecognised key falls back to the GENERIC source inside
     * BusinessSourceResolver::for(), and resolving a fork id there would return a
     * real row that is the WRONG BUSINESS.
     *
     * @param  array<int, array{0: string, 1: int}>  $pairs  list of [source, id]
     * @return array<string, BusinessRef> keyed "<source>:<id>"
     */
    public function findManyPairs(array $pairs): array
    {
        $idsBySource = [];

        foreach ($pairs as [$source, $id]) {
            $idsBySource[$source][] = $id;
        }

        $refs = [];

        foreach ($idsBySource as $source => $ids) {
            $adapter = $this->sources->for($source);

            if ($adapter->key() !== $source || ! $adapter->tableExists()) {
                continue;
            }

            foreach ($adapter->findMany($ids) as $id => $ref) {
                $refs[$source.':'.$id] = $ref;
            }
        }

        return $refs;
    }
}
