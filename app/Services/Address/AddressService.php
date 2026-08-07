<?php

namespace App\Services\Address;

use App\Models\Address;
use App\Models\Member;
use App\Models\MembershipRequest;
use App\Models\User;
use App\Support\Address\AddressFormatter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Saves one address of one kind for one subject — and, in the same transaction,
 * keeps the two PRODUCTION consumers of the old address shape working.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 * 1. The ID-card dual-write (spec §5)
 *
 * Rolpali's live `institutional-portrait-v2` template prints {{permanent_address}}
 * and {{temporary_address}}. Both resolve through IssueService::resolveSlotSource(),
 * which only ever yields a SCALAR — a structured address resolves to null and the
 * card silently prints blank.
 *
 * The template's slot map (IdCardTemplate.options_json.fields, defaulted by
 * `TenantIdCard::defaultFieldSlotMap()`) binds BOTH tokens to a custom field:
 *
 *     {{permanent_address}} → custom:permanent_address
 *     {{temporary_address}} → custom:temporary_address
 *
 * CORRECTED 2026-07-14 (Task 6-9 implementer). Until PR #289 the temporary slot
 * was bound to `column:latestMembershipRequest.user_address` — a COLUMN — and
 * this service dual-wrote it there under the code `current_address`. #289
 * ("Remove legacy store fields from membership") **dropped that column**,
 * PROMOTED the legacy `user_address` RegistrationField to `temporary_address`
 * (preserving its id, so the normalized field-value rows survived), and repointed
 * every template version to `custom:temporary_address`. Writing to `user_address`
 * now raises `SQLSTATE[42S22] Unknown column`, and writing to `current_address`
 * would leave the card's second address line BLANK.
 *
 * `current_address` survives only as an INBOUND alias in
 * FormSubmissionMembershipImporter (`'current_address' => 'temporary_address'`).
 * `temporary_address` is the canonical code. There is no legacy COLUMN left for
 * either kind — both are custom fields.
 *
 * ─────────────────────────────────────────────────────────────────────────────
 * 2. The choropleth derivation (spec §6)
 *
 * NepalDistrictMap / LocationAnalytics read members.province_id / district_id /
 * local_level_id. On a PERMANENT save the triple is synced from the address when
 * the country is Nepal, and NULLED when it is not — a member whose permanent home
 * is abroad must not appear on the Nepal district map. A TEMPORARY address never
 * touches the triple: a member living in Doha is still *from* Rolpa.
 *
 * The triple is derived onto the SUBJECT only. That is enough end-to-end: the
 * wizard saves onto the MembershipRequest (deriving the request's triple), and
 * MembershipOnboardingService already copies the request's triple onto the Member
 * at approval.
 */
class AddressService
{
    /**
     * The legacy registration-field code each kind flattens into, keyed by kind.
     * Read by IssueService::resolveCustomField() (`custom:<code>`), which is what
     * BOTH ID-card address slots resolve through since PR #289.
     */
    public const LEGACY_CUSTOM_FIELD_CODES = [
        Address::KIND_PERMANENT => 'permanent_address',
        Address::KIND_TEMPORARY => 'temporary_address',
    ];

    /** The FK triple the Nepal district map reads. */
    private const LOCATION_TRIPLE = ['province_id', 'district_id', 'local_level_id'];

    public function __construct(private readonly AddressFormatter $formatter) {}

    /**
     * Upsert the subject's address of `$kind`, flatten it, dual-write the flatten
     * into the legacy stores, and derive the location triple. One transaction:
     * an address that saved but did not dual-write would print a blank ID card.
     *
     * @param  Member|MembershipRequest|User|Model  $subject
     * @param  array<string, mixed>  $values  country_code + whichever tier's keys apply
     */
    public function save(Model $subject, string $kind, array $values): Address
    {
        if (! in_array($kind, Address::KINDS, true)) {
            throw new InvalidArgumentException("Unknown address kind [{$kind}].");
        }

        if (! method_exists($subject, 'addresses')) {
            throw new InvalidArgumentException(
                $subject::class.' cannot hold an address — it does not use the HasAddresses trait.'
            );
        }

        return DB::transaction(function () use ($subject, $kind, $values): Address {
            $address = $this->fillAddress($subject, $kind, $values);

            // The flatten is computed on the filled (not yet persisted) model —
            // belongsTo lazy-loads resolve off the FKs regardless — so the row is
            // written exactly once, never once without its `formatted` line.
            $address->formatted = $this->formatter->format($address);
            $address->save();

            $subject->unsetRelation('addresses');
            $subject->unsetRelation($kind === Address::KIND_PERMANENT ? 'permanentAddress' : 'temporaryAddress');

            $this->dualWriteLegacy($subject, $kind, (string) $address->formatted);

            if ($kind === Address::KIND_PERMANENT) {
                $this->deriveLocationTriple($subject, $address);
            }

            return $address;
        });
    }

    /**
     * One row per (subject, kind) — the table's unique index says so.
     *
     * Every column not present in `$values` is explicitly NULLED rather than left
     * alone: switching a saved Nepal address to the UAE must not leave the old
     * province/district FKs sitting in the row, where they would be indexed,
     * exported and (worst) read back as if they still meant something.
     *
     * The row is reached through the subject's `addresses()` morph relation, not
     * Address::updateOrCreate(): `addressable_type` / `addressable_id` are (rightly)
     * not mass-assignable, so an updateOrCreate would drop them and insert an
     * orphan row.
     *
     * @param  array<string, mixed>  $values
     */
    private function fillAddress(Model $subject, string $kind, array $values): Address
    {
        $payload = ['country_code' => $this->scalar($values['country_code'] ?? null)];

        foreach ([...Address::NEPAL_KEYS, ...Address::INTL_KEYS] as $key) {
            $payload[$key] = $this->scalar($values[$key] ?? null);
        }

        /** @var Address $address */
        $address = $subject->addresses()->firstOrNew(['kind' => $kind]);

        return $address->fill($payload);
    }

    /**
     * Blank ⇒ null. A `''` from an untouched Livewire input must not be stored as
     * an empty string: `AddressFormatter` would then emit a stray ", ," and the
     * `exists:` rules would fire on a value the member never entered.
     */
    private function scalar(mixed $value): mixed
    {
        if (is_string($value)) {
            $value = trim($value);
        }

        return ($value === '' || $value === []) ? null : $value;
    }

    /**
     * Write the flattened line into the legacy stores the ID card reads (§5).
     *
     * A blank flatten (an address with nothing but a country) is NOT written —
     * overwriting a member's existing free-text address with '' would destroy
     * data the tenant still relies on and blank the card outright.
     */
    private function dualWriteLegacy(Model $subject, string $kind, string $formatted): void
    {
        if (trim($formatted) === '') {
            return;
        }

        $request = $this->legacyRequestFor($subject);

        if ($request === null) {
            return;
        }

        $code = self::LEGACY_CUSTOM_FIELD_CODES[$kind] ?? null;

        if ($code === null) {
            return;
        }

        $custom = $request->custom_field_values;
        $custom = is_array($custom) ? $custom : [];
        $custom[$code] = $formatted;
        $request->custom_field_values = $custom;
        $request->save();

        $this->syncNormalizedFieldValue($request, $code, $formatted);
    }

    /**
     * The membership request the ID card resolves its custom fields from.
     * IssueService reads `member->latestMembershipRequest`, so a Member/User
     * subject must write onto that same row or the card sees stale text.
     */
    private function legacyRequestFor(Model $subject): ?MembershipRequest
    {
        if ($subject instanceof MembershipRequest) {
            return $subject;
        }

        if ($subject instanceof Member) {
            return $subject->latestMembershipRequest;
        }

        if ($subject instanceof User) {
            return MembershipRequest::query()
                ->where('user_id', $subject->getKey())
                ->orderByDesc('submitted_at')
                ->orderByDesc('id')
                ->first();
        }

        return null;
    }

    /**
     * Keep the normalized `membership_request_field_values` row in step with the
     * JSON. IssueService prefers the JSON, so the card is already safe — but the
     * admin request detail reads the normalized rows, and two stores disagreeing
     * about the same fact is exactly how a "the card says X, the screen says Y"
     * bug is born. Update-only: a row is never created here, because that would
     * need a registration_field_id the tenant may not have defined.
     */
    private function syncNormalizedFieldValue(MembershipRequest $request, string $code, string $formatted): void
    {
        $existing = $request->fieldValues()
            ->whereHas('registrationField', fn ($query) => $query->where('code', $code))
            ->first();

        $existing?->update(['value' => $formatted]);

        // The relation may already be loaded (and now stale) on the caller's model.
        $request->unsetRelation('fieldValues');
    }

    /**
     * Sync-or-null the subject's Nepal FK triple from its PERMANENT address (§6).
     * Subjects without the triple (User) are skipped.
     */
    private function deriveLocationTriple(Model $subject, Address $address): void
    {
        if (! $this->hasLocationTriple($subject)) {
            return;
        }

        $isNepal = $address->isNepal();

        foreach (self::LOCATION_TRIPLE as $column) {
            $subject->{$column} = $isNepal ? $address->{$column} : null;
        }

        $subject->save();
    }

    private function hasLocationTriple(Model $subject): bool
    {
        foreach (self::LOCATION_TRIPLE as $column) {
            if (! in_array($column, $subject->getFillable(), true)) {
                return false;
            }
        }

        return true;
    }
}
