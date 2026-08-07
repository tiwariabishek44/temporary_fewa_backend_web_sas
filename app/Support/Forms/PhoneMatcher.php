<?php

namespace App\Support\Forms;

use App\Models\Member;
use App\Models\User;

/**
 * Normalizes a raw phone string and resolves it to a Member by matching against
 * the linked User's stored phone.
 *
 * Phone is stored on `users.phone` (the `members` table has no phone column;
 * Member belongsTo User). Stored formats are inconsistent (`+977-1-5550001`,
 * `+9779812345678`, `9812345678`), so matching strips all non-digits and
 * compares the last {@see self::COMPARE_DIGITS} digits (Nepal local mobile
 * length) — this absorbs the country code and dash/space formatting on both
 * sides. A link is set ONLY on a unique match; ambiguous (two members) or no
 * match returns null (spec §8).
 */
class PhoneMatcher
{
    /** Number of trailing digits to compare (Nepal local mobile length). */
    private const COMPARE_DIGITS = 10;

    /**
     * Reduce a raw phone to its comparable digit suffix: strip every non-digit,
     * then keep the last COMPARE_DIGITS (or the whole thing if shorter — e.g. a
     * landline like 15550001).
     */
    public function normalize(string $raw): string
    {
        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if (strlen($digits) <= self::COMPARE_DIGITS) {
            return $digits;
        }

        return substr($digits, -self::COMPARE_DIGITS);
    }

    /**
     * Resolve a raw phone to a Member via its linked User. Returns the Member
     * only when exactly one member's normalized phone matches; otherwise null.
     */
    public function matchMember(string $rawPhone): ?Member
    {
        $target = $this->normalize($rawPhone);

        if ($target === '') {
            return null;
        }

        // We deliberately load all members with a phone-bearing user and compare
        // normalized suffixes in PHP rather than pre-filtering in SQL.
        //
        // Why no SQL pre-filter: users.phone is stored UNNORMALIZED and in
        // inconsistent shapes (e.g. "+977-1-5550001", "+9779812345678",
        // "9812345678", "5-555-0001"). A LIKE '%<suffix>' on the raw column would
        // MISS legitimate matches whenever the stored value carries internal
        // separators within the suffix window — correctness over speed, so we
        // normalize both sides in PHP. The candidate set is bounded per tenant
        // (members with a phone), and member-link runs once per public submit, so
        // the full scan is acceptable at current scale.
        //
        // TODO: if a tenant's member count makes this scan costly, add an indexed
        // `users.phone_normalized` column (digits-only, maintained on save) and
        // pre-filter on its trailing-N suffix here before the PHP unique check.
        $matches = Member::query()
            ->whereHas('user', fn ($q) => $q->whereNotNull('phone'))
            ->with('user:id,name,phone')
            ->get()
            ->filter(fn (Member $member) => $member->user
                && $this->normalize((string) $member->user->phone) === $target)
            ->values();

        return $matches->count() === 1 ? $matches->first() : null;
    }
}
