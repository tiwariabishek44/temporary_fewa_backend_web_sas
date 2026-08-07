<?php

namespace App\Livewire\Concerns;

use App\Models\Address;
use App\Models\RegistrationField;
use App\Services\Address\AddressService;
use App\Support\Address\AddressConfig;
use App\Support\Address\AddressFieldSpec;
use App\Support\Address\AddressSchema;
use App\Support\Address\AddressSchemaResolver;
use App\Support\Address\CountryRepository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The address cascade, implemented ONCE, for all four hosts (public registration
 * wizard, admin member create, admin member edit, member self-service).
 *
 * Everything below is driven by the resolved `AddressSchema` and nothing else.
 * There is no `if ($country === 'NP')` here and none in the Blade partial — Nepal's
 * province→district→local level cascade and the UAE's emirate dropdown are the SAME
 * code walking two different field lists, and Qatar's EMPTY field list is that same
 * code walking nothing. That is the entire point of the design: adding a country is
 * a data change, never a code change. Break that and you have merely written a
 * second location-field component.
 *
 * EVERY FIELD IS A SELECT (owner instruction, 2026-07-14). AddressFieldSpec cannot
 * express any other type, so there is no text branch and no number branch anywhere
 * below or in the Blade. The country select gets a search box because ~200 options
 * demand one; a search box is a CONTROL for the picker, not a field of the address —
 * the value it produces still comes from the `<select>`.
 *
 * Mirrors the proven App\Livewire\Admin\Professionals\Concerns\WithLocationCascade
 * (per-tier `$search`, reset-on-parent-change, an FK-integrity guard) — but the
 * hierarchy guard here is the country-agnostic generalisation of it (see
 * assertAddressIntegrity).
 *
 * NO ALPINE. The public layout ships only `@vite(app.js)`, so every tier cascades
 * through Livewire (`wire:model.live`) and a server round-trip. A picker that
 * needed Alpine would work in the admin panel and silently die on the public
 * registration form — the one place it matters most.
 *
 * Host contract — four calls, in this order:
 *
 *     $this->initAddresses($subject);        // mount / once the membership type is known
 *     $this->addressRules()                  // merged into the host's own validate()
 *     $this->validateAddresses();            // …or this, which does both + the guard
 *     $this->saveAddresses($subject);        // after the subject exists
 */
trait WithAddressCapture
{
    /**
     * kind => [field key => answer]. The single place a form's address answers
     * live; the Blade partial binds straight into it.
     *
     * @var array<string, array<string, mixed>>
     */
    public array $addresses = [];

    /**
     * kind => [field key => search term]. Nepal has 753 local levels and 77
     * districts; a bare <select> of either is unusable. Same per-tier filter as
     * WithLocationCascade, and no JS dependency (which is what ruled Tom Select
     * out there — see the known Vite-asset brittleness).
     *
     * `country_code` is a key here like any other tier, and its search box is
     * ALWAYS rendered: the list is ~200 long, so it is never not worth filtering.
     *
     * @var array<string, array<string, string>>
     */
    public array $addressSearch = [];

    /** Option lists longer than this render an inline search box. */
    private const ADDRESS_SEARCHABLE_FROM = 15;

    /**
     * The pseudo-field key the country select and its search box bind to. It is
     * not an AddressFieldSpec — the country is what CHOOSES the schema, so it can
     * never be IN one — but it is searched and filtered exactly like a tier.
     */
    private const ADDRESS_COUNTRY_KEY = 'country_code';

    // --- configuration --------------------------------------------------------

    /**
     * The membership type whose configuration decides which kinds are collected.
     * Every host happens to hold it as `$membershipTypeId`; one that does not can
     * override this.
     */
    protected function addressMembershipTypeId(): ?int
    {
        $id = property_exists($this, 'membershipTypeId') ? $this->membershipTypeId : null;

        return $id === null || $id === '' ? null : (int) $id;
    }

    /**
     * The kinds this host collects right now — `[]` for every tenant that has not
     * enabled the feature, which is what makes the other 27 render byte-identically
     * to today. A host that gets `[]` must render nothing at all.
     *
     * @return list<string>
     */
    public function addressKinds(): array
    {
        return app(AddressConfig::class)->kindsFor($this->addressMembershipTypeId());
    }

    public function addressIsRequired(string $kind): bool
    {
        return app(AddressConfig::class)->isRequired($kind);
    }

    // --- seeding --------------------------------------------------------------

    /**
     * Seed `$addresses` for the kinds now in play, hydrating from `$subject`'s
     * stored addresses when editing.
     *
     * Idempotent by design: hosts call it again when the membership type changes
     * (which changes the kinds), and a re-selected type must NOT wipe answers the
     * member has already typed. Conversely a kind the new type does not collect is
     * dropped outright, so it can never reach saveAddresses().
     */
    public function initAddresses(?Model $subject = null): void
    {
        $config = app(AddressConfig::class);
        $kinds = $config->kindsFor($this->addressMembershipTypeId());

        foreach ($kinds as $kind) {
            if (! empty($this->addresses[$kind])) {
                continue;
            }

            $existing = $subject !== null && method_exists($subject, 'addressOfKind')
                ? $subject->addressOfKind($kind)
                : null;

            $this->addresses[$kind] = $existing instanceof Address
                ? $this->addressValuesFrom($existing)
                : ['country_code' => $config->defaultCountry($kind)];

            $this->addressSearch[$kind] ??= [];
        }

        $keep = array_flip($kinds);
        $this->addresses = array_intersect_key($this->addresses, $keep);
        $this->addressSearch = array_intersect_key($this->addressSearch, $keep);
    }

    /**
     * Hydrate a stored row into the form's answer array.
     *
     * DELIBERATELY COPIES EVERY COLUMN, including the ones no schema offers any
     * more (ward, postal_code, address_line1/2). Those columns are dead to the FORM,
     * not to the DATA: eight backfilled `addresses` rows on rolpali-sewa carry the
     * member's old free text in `address_line1`, with no province at all. Copy only
     * the schema's keys and AddressService — which NULLs every column it is not
     * handed — would erase that text the first time an admin opened the member and
     * pressed Save, without anyone having touched the address. Round-tripping the
     * whole row is what makes an untouched edit a no-op. (Changing the COUNTRY still
     * clears them, via resetAddressAnswers, and rightly: a new country is a new shape.)
     *
     * @return array<string, mixed>
     */
    private function addressValuesFrom(Address $address): array
    {
        $values = [self::ADDRESS_COUNTRY_KEY => $address->country_code];

        foreach ([...Address::NEPAL_KEYS, ...Address::INTL_KEYS] as $key) {
            $values[$key] = $address->{$key};
        }

        return $values;
    }

    // --- the cascade ----------------------------------------------------------

    /**
     * Livewire hands us the path AFTER the property name, i.e. "permanent.province_id".
     *
     * Changing a field invalidates everything downstream of it. Both branches below
     * exist because AddressService writes EVERY column it is handed: a stale value
     * left in `$addresses` is not a cosmetic bug, it is a wrong row in the database.
     */
    public function updatedAddresses(mixed $value, string $key): void
    {
        [$kind, $field] = array_pad(explode('.', $key, 2), 2, null);

        if ($field === null || ! in_array($kind, Address::KINDS, true)) {
            return;
        }

        if ($field === 'country_code') {
            $this->resetAddressAnswers($kind);

            return;
        }

        $this->clearAddressDescendants($kind, $field);
    }

    /**
     * A new country is a new SHAPE, and every answer from the old one is
     * meaningless under it — a Nepali `local_level_id` is not an emirate. Keeping
     * them would send Nepal FKs to AddressService alongside `country_code = 'AE'`,
     * which then derives the choropleth triple from an address that is not in Nepal.
     */
    private function resetAddressAnswers(string $kind): void
    {
        $this->addresses[$kind] = [
            self::ADDRESS_COUNTRY_KEY => $this->addresses[$kind][self::ADDRESS_COUNTRY_KEY] ?? null,
        ];

        // Every TIER's search term dies with the tiers themselves — but the
        // COUNTRY's search term is kept. The member typed it to find the country
        // they just picked; wiping it would re-expand the list from 3 rows back to
        // ~200 underneath their own cursor, mid-keystroke.
        $this->addressSearch[$kind] = array_intersect_key(
            $this->addressSearch[$kind] ?? [],
            [self::ADDRESS_COUNTRY_KEY => true],
        );
    }

    /**
     * Clear every field that depends on the one just changed, TRANSITIVELY — a new
     * province clears the district, which clears the local level; a new Korean
     * province clears its city, which clears its district.
     *
     * Runs to a fixpoint rather than in one forward pass. Display order and
     * dependency order now agree (every driver emits largest tier → smallest), but a
     * fixpoint costs nothing and cannot be wrong, whereas a single forward pass is
     * silently wrong the day a driver emits a tier before its parent.
     */
    private function clearAddressDescendants(string $kind, string $changed): void
    {
        $schema = $this->addressSchemaFor($kind);

        if ($schema === null) {
            return;
        }

        $stale = [$changed];

        do {
            $grew = false;

            foreach ($schema->fields() as $field) {
                if ($field->dependsOn === null
                    || in_array($field->key, $stale, true)
                    || ! in_array($field->dependsOn, $stale, true)) {
                    continue;
                }

                $stale[] = $field->key;
                $this->addresses[$kind][$field->key] = null;
                unset($this->addressSearch[$kind][$field->key]);
                $grew = true;
            }
        } while ($grew);
    }

    // --- rendering ------------------------------------------------------------

    /**
     * Everything the Blade partial needs for one kind, resolved in one place so the
     * view stays a dumb renderer of whatever the schema says.
     *
     * `searchable` is computed from the FULL option list, before the search filter
     * narrows it — otherwise the search box would disappear the moment it filtered
     * the list below the threshold, mid-keystroke.
     *
     * `fields` is EMPTY for a country with no subdivision data (Qatar, the UK,
     * Saudi Arabia — 195 of the 254 in the dataset). That is the correct answer,
     * not a broken one: the picker renders the country select and stops.
     *
     * @return array{fields: list<AddressFieldSpec>, searchable: list<string>, countries: list<array{value: string, label: string}>, values: array<string, mixed>, required: bool}
     */
    public function addressPickerFor(string $kind): array
    {
        $schema = $this->addressSchemaFor($kind);
        $fields = $schema?->fields() ?? [];

        $searchable = [];

        foreach ($fields as $field) {
            if (count($field->options) > self::ADDRESS_SEARCHABLE_FROM) {
                $searchable[] = $field->key;
            }
        }

        return [
            'fields' => array_map(fn (AddressFieldSpec $f): AddressFieldSpec => $this->applyAddressSearch($kind, $f), $fields),
            'searchable' => $searchable,
            'countries' => $this->addressCountryOptions($kind),
            'values' => $this->addresses[$kind] ?? [],
            'required' => $this->addressIsRequired($kind),
        ];
    }

    // --- field ordering -------------------------------------------------------

    /**
     * The host's dynamic registration fields and its address pickers, merged into
     * ONE sequence ordered by `order_index`.
     *
     * WHY THIS EXISTS. The address block used to be rendered as a slab above the
     * tenant's own fields, so Rolpali's wizard asked for a country before it asked
     * the member's father's name — the owner reported it as "index is mismatch".
     * The address is not a preamble to the form; it is a field IN it, and the
     * tenant has already said where it belongs.
     *
     * WHERE IT BELONGS. Each kind is anchored on the `order_index` of the legacy
     * registration field it supersedes (`permanent_address` / `temporary_address`,
     * the same codes AddressService dual-writes the flattened line into for the ID
     * card — AddressService::LEGACY_CUSTOM_FIELD_CODES is the one map, and it is
     * not duplicated here). That field is literally the tenant's own statement of
     * "the address goes here", so the picker lands exactly where the tenant put it.
     *
     * A tenant with no such field gets the picker AFTER its dynamic fields, never
     * before them: "at the end" is a defensible default, "hoisted above everything"
     * is what we are fixing.
     *
     * ─────────────────────────────────────────────────────────────────────────────
     * KNOWN, DELIBERATELY NOT FIXED HERE — THE DUPLICATE FREE-TEXT ADDRESS FIELD.
     *
     * The legacy field this anchors on is STILL RENDERED, as a free-text input,
     * immediately after the picker. So a tenant like Rolpali, whose `permanent_address`
     * is a plain `text` RegistrationField, asks for the address TWICE: once as this
     * selects cascade, then again as a text box — whose typed answer AddressService
     * then OVERWRITES with the picker's formatted output at save. The member fills in
     * a field that is thrown away.
     *
     * That is a direct violation of the selects-only requirement ("no text inputs
     * anywhere in the address"), and it is NOT fixed in this trait, on purpose:
     *
     *   - `RegistrationFieldService::validateFieldValues()` marks EVERY applicable
     *     field `required`. Merely hiding the legacy field from this view would make
     *     the wizard unsubmittable — a required answer no one can give.
     *   - It is required in FOUR hosts, not one: RegistrationService (public wizard),
     *     MembershipApplicationService (dashboard + mobile), MemberCreate (admin), and
     *     it is served to the Flutter app by ProfileCompletionController. A web-only
     *     suppression would leave mobile still asking for free text.
     *
     * THE FIX IS A TENANT DATA CHANGE, NOT A RENDER BRANCH: deactivate the superseded
     * `permanent_address` / `temporary_address` RegistrationField once the picker is on
     * for that kind. The dual-write keeps `custom_field_values[<code>]` populated, so
     * the ID card keeps printing. Every host then agrees for free, with no code
     * branching anywhere. That is a live-tenant decision and the owner holds it —
     * hence addressOrderIndex() reading the table rather than the ACTIVE list, so the
     * picker keeps this exact slot the moment the legacy field is switched off.
     *
     * Returns a flat item list rather than a nested structure so the caller can keep
     * rendering into its existing grid — an address item just spans both columns.
     *
     * @param  list<array<string, mixed>>  $fields  RegistrationFieldService::activeFieldsForMembershipType() rows
     * @return list<array{type: string, kind?: string, field?: array<string, mixed>}>
     */
    public function addressOrderedItems(array $fields): array
    {
        $anchors = [];

        foreach ($this->addressKinds() as $kind) {
            $anchors[$kind] = $this->addressOrderIndex($kind, $fields);
        }

        asort($anchors);   // due-soonest first; PHP 8 sorts stably, so ties keep KINDS order

        $items = [];

        foreach ($fields as $field) {
            $order = (int) ($field['order_index'] ?? 0);

            foreach ($anchors as $kind => $anchor) {
                if ($anchor > $order) {
                    break;   // sorted — nothing further is due yet
                }

                $items[] = ['type' => 'address', 'kind' => $kind];
                unset($anchors[$kind]);
            }

            $items[] = ['type' => 'field', 'field' => $field];
        }

        // Kinds with no anchor (PHP_INT_MAX), and any whose anchor sits past the
        // last field, land here — after the dynamic fields.
        foreach (array_keys($anchors) as $kind) {
            $items[] = ['type' => 'address', 'kind' => $kind];
        }

        return $items;
    }

    /**
     * The `order_index` a kind's picker sits at, taken from the legacy address
     * registration field it supersedes. PHP_INT_MAX when the tenant has no such
     * field — i.e. "last", which is a defensible default; "hoisted above
     * everything" is what we are fixing.
     *
     * READS THE `registration_fields` TABLE, NOT JUST THE ACTIVE LIST, and that is
     * the whole subtlety. The legacy field is a free-text address input that the
     * picker duplicates (see addressOrderedItems), so the correct end state is for
     * the tenant to DEACTIVATE it. The moment they do, it leaves
     * `activeFieldsForMembershipType()` — and an anchor that only searched that list
     * would silently drop the picker to the BOTTOM of the form, undoing this very
     * fix at the exact moment the duplicate is cleaned up. The tenant's stated
     * position for the address does not stop being their stated position because
     * they stopped asking for it as free text.
     *
     * The active list is still consulted FIRST, so the common path costs no query.
     *
     * @param  list<array<string, mixed>>  $fields
     */
    public function addressOrderIndex(string $kind, array $fields): int
    {
        $code = AddressService::LEGACY_CUSTOM_FIELD_CODES[$kind] ?? null;

        if ($code === null) {
            return PHP_INT_MAX;
        }

        foreach ($fields as $field) {
            if (($field['code'] ?? null) === $code) {
                return (int) ($field['order_index'] ?? 0);
            }
        }

        $orderIndex = RegistrationField::query()->where('code', $code)->value('order_index');

        return $orderIndex === null ? PHP_INT_MAX : (int) $orderIndex;
    }

    /**
     * The country's schema, resolved against the answers so far. Null when no
     * country has been chosen yet — the picker then shows the country select and
     * nothing else, because there is no such thing as a country-less address form.
     */
    public function addressSchemaFor(string $kind): ?AddressSchema
    {
        $country = $this->addressCountryFor($kind);

        return $country === null
            ? null
            : app(AddressSchemaResolver::class)->resolve($country, $this->addresses[$kind] ?? []);
    }

    public function addressCountryFor(string $kind): ?string
    {
        $code = $this->addresses[$kind]['country_code'] ?? null;
        $code = is_string($code) ? strtoupper(trim($code)) : '';

        return $code === '' ? null : $code;
    }

    /**
     * The country list, with the kind's PINNED countries floated to the top.
     *
     * ~200 countries alphabetical means the country ~99% of a tenant's members live in
     * sits in the middle of the list — reported from production, on a Nepali site,
     * where नेपाल is nowhere near the top under any collation. What floats is
     * AddressConfig::pinnedCountries($kind), i.e. the TENANT'S OWN configured default
     * country. No country is named here, and none may be: this trait's entire premise
     * is that adding or favouring a country is a data change, never a code change
     * (`there is no if ($country === 'NP') here` — see the class docblock, and mean it).
     *
     * Called with no kind (a host outside the picker) it degrades to the plain
     * alphabetical list, exactly as before.
     *
     * @return list<array{value: string, label: string}>
     */
    public function addressCountryOptions(?string $kind = null): array
    {
        $pinned = $kind === null ? [] : app(AddressConfig::class)->pinnedCountries($kind);

        $options = app(CountryRepository::class)->options(null, $pinned);

        return $kind === null ? $options : $this->filterOptions(
            $options,
            trim((string) ($this->addressSearch[$kind][self::ADDRESS_COUNTRY_KEY] ?? '')),
            (string) ($this->addresses[$kind][self::ADDRESS_COUNTRY_KEY] ?? ''),
        );
    }

    /**
     * Narrow a long option list by its tier's search term, ALWAYS force-including
     * the currently selected option — the WithLocationCascade guarantee: a chosen
     * value must never silently vanish from its own dropdown just because the
     * filter no longer matches it.
     */
    private function applyAddressSearch(string $kind, AddressFieldSpec $field): AddressFieldSpec
    {
        $term = trim((string) ($this->addressSearch[$kind][$field->key] ?? ''));

        if ($term === '') {
            return $field;
        }

        return $field->withOptions($this->filterOptions(
            $field->options,
            $term,
            (string) ($this->addresses[$kind][$field->key] ?? ''),
        ));
    }

    /**
     * The one filter, shared by the country picker and every tier below it.
     *
     * Matches the localised LABEL (what the member reads) and, for the country,
     * also an exact CODE — someone who knows their country is "AE" should be able
     * to type it. `$selected` is always force-included; see applyAddressSearch.
     *
     * @param  list<array{value: int|string, label: string}>  $options
     * @return list<array{value: int|string, label: string}>
     */
    private function filterOptions(array $options, string $term, string $selected): array
    {
        if ($term === '') {
            return $options;
        }

        return array_values(array_filter(
            $options,
            static fn (array $option): bool => mb_stripos((string) $option['label'], $term) !== false
                || strcasecmp((string) $option['value'], $term) === 0
                || (string) $option['value'] === $selected,
        ));
    }

    // --- validation -----------------------------------------------------------

    /**
     * Rules for every collected kind, in the exact `addresses.<kind>.<field>` shape
     * the form binds to. Hosts merge this into their own rules; the address block
     * never validates alone.
     *
     * REQUIRED-NESS IS THE PRODUCT OF TWO FACTS: the tenant demands the KIND, and
     * the country demands the FIELD. The UAE requiring an emirate must not make an
     * OPTIONAL temporary address mandatory — otherwise every member who lives in
     * Nepal is blocked from submitting by a foreign address they never wanted.
     *
     * @return array<string, list<mixed>>
     */
    public function addressRules(): array
    {
        $rules = [];

        foreach ($this->addressKinds() as $kind) {
            $kindRequired = $this->addressIsRequired($kind);

            $rules["addresses.{$kind}.".self::ADDRESS_COUNTRY_KEY] = [
                $kindRequired ? 'required' : 'nullable',
                'string',
                Rule::in(app(CountryRepository::class)->codes()),
            ];

            $schema = $this->addressSchemaFor($kind);
            $inSchema = $schema?->keys() ?? [];

            foreach ($schema?->fields() ?? [] as $field) {
                $rules["addresses.{$kind}.{$field->key}"] = [
                    $kindRequired && $field->required ? 'required' : 'nullable',
                    ...$field->rules,
                ];
            }

            // Every OTHER column on `addresses` — the ones no schema offers any more
            // (ward, postal_code, address_line1/2) plus the other tier's columns —
            // still gets a bounded rule.
            //
            // NOT paranoia, and not dead code. These keys reach $addresses two ways:
            // initAddresses() HYDRATES them from a stored row (which is how the eight
            // backfilled Rolpali rows keep their free text through an admin edit that
            // never touches the address), and a crafted Livewire payload can simply
            // invent them — public properties are attacker input. AddressService
            // writes EVERY column it is handed, so an unvalidated key is a direct
            // write. Before the selects-only change these columns WERE in a schema and
            // WERE bounded; without this block, removing them from the schema would
            // silently remove their `max:255` too, turning a UI simplification into a
            // way to shove 10 MB at a VARCHAR(255).
            foreach (Address::NEPAL_KEYS as $key) {
                if (! in_array($key, $inSchema, true)) {
                    $rules["addresses.{$kind}.{$key}"] = ['nullable', 'integer'];
                }
            }

            foreach (Address::INTL_KEYS as $key) {
                if (! in_array($key, $inSchema, true)) {
                    $rules["addresses.{$kind}.{$key}"] = ['nullable', 'string', 'max:255'];
                }
            }
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function addressValidationAttributes(): array
    {
        $attributes = [];

        foreach ($this->addressKinds() as $kind) {
            $prefix = __("address.kinds.{$kind}");

            $attributes["addresses.{$kind}.country_code"] = $prefix.' — '.__('address.country');

            foreach ($this->addressSchemaFor($kind)?->fields() ?? [] as $field) {
                $attributes["addresses.{$kind}.{$field->key}"] = $prefix.' — '.$field->label;
            }
        }

        return $attributes;
    }

    /**
     * The whole address gate in one call: normalise, validate, then assert the
     * hierarchy. Hosts that merge `addressRules()` into their own `validate()` must
     * still call `assertAddressIntegrity()` — the hierarchy is not expressible as a
     * rule.
     *
     * @throws ValidationException
     */
    public function validateAddresses(): void
    {
        if (! app(AddressConfig::class)->enabled()) {
            return;
        }

        // The master gate being ON does not mean THIS form collects any address:
        // kindsFor() legitimately returns [] for a membership type in no kind's
        // allowlist (e.g. rolpali restricts both kinds to types [1,3], so types
        // 2 and 4 collect nothing). With no kinds there are no address fields on
        // the form and nothing to validate — and passing the resulting empty
        // rules array to Livewire's validate() makes it fall back to the
        // component's (nonexistent) global rules()/$rules and throw
        // MissingRulesException → HTTP 500 on save. saveAddresses(),
        // assertAddressIntegrity() and normalizeAddressValues() already no-op on
        // empty kinds; this restores that same invariant here.
        if ($this->addressKinds() === []) {
            return;
        }

        $this->normalizeAddressValues();

        // Integrity FIRST, and deliberately so. It only ever fires on a value that
        // IS set and is out of its parent's hierarchy — i.e. on tampering — so it
        // can never pre-empt a genuine "required" error on a blank form. Run the
        // other way round and it is unreachable in exactly the case it exists for:
        // a crafted payload that pins a foreign district also blanks the local
        // level below it, so `validate()` throws on the REQUIRED local level first
        // and the district is never checked at all.
        $this->assertAddressIntegrity();

        $this->validate($this->addressRules(), [], $this->addressValidationAttributes());
    }

    /**
     * THE HIERARCHY GUARD — the country-agnostic generalisation of
     * MemberForm::saveLocation()'s Nepal FK check.
     *
     * Every SELECT must hold one of the options its own tier actually offers.
     * `exists:districts,id` alone accepts a district from ANY province, so a crafted
     * Livewire payload (public properties are attacker input) could pin a member to a
     * district in a province they never chose — and AddressService would faithfully
     * derive the choropleth triple from it.
     *
     * TIGHTENED 2026-07-14: this used to skip fields with no `dependsOn`, on the
     * reasoning that a top tier has nothing to be out-of-hierarchy WITH. That was
     * true of Nepal, whose province carries `exists:provinces,id`, and false of every
     * intl country, whose top tier is a libaddressinput subdivision CODE with no
     * table to `exists:` against — so `administrative_area = 'JUNK'` on a UAE address
     * was accepted and stored. Now that every field is a select with a known option
     * list, the option list IS the constraint, at every depth.
     *
     * Because it reads the resolved SCHEMA rather than the `districts` table, it
     * guards the UAE's emirate list, India's states and every future country for
     * free, with no country ever named.
     *
     * @throws ValidationException
     */
    public function assertAddressIntegrity(): void
    {
        foreach ($this->addressKinds() as $kind) {
            $schema = $this->addressSchemaFor($kind);

            if ($schema === null) {
                continue;
            }

            foreach ($schema->fields() as $field) {
                $chosen = $this->addresses[$kind][$field->key] ?? null;

                if ($chosen === null || $chosen === '') {
                    continue;
                }

                $allowed = array_map(
                    static fn (array $option): string => (string) $option['value'],
                    $field->options,
                );

                if (! in_array((string) $chosen, $allowed, true)) {
                    throw ValidationException::withMessages([
                        "addresses.{$kind}.{$field->key}" => __('address.errors.out_of_hierarchy', [
                            'field' => $field->label,
                        ]),
                    ]);
                }
            }
        }
    }

    /**
     * Livewire binds an untouched select to `''`, and `nullable` does not bite on an
     * empty string — `integer` would then reject a field the member never touched.
     * Normalise once, at the boundary.
     */
    private function normalizeAddressValues(): void
    {
        foreach ($this->addresses as $kind => $values) {
            foreach ($values as $key => $value) {
                if (is_string($value) && trim($value) === '') {
                    $this->addresses[$kind][$key] = null;
                }
            }
        }
    }

    // --- persistence ----------------------------------------------------------

    /**
     * Persist every collected kind onto the subject.
     *
     * AddressService owns the ID-card dual-write (spec §5) and the choropleth FK
     * derivation (spec §6). Neither is reimplemented here, and neither may be:
     * they are the two production regressions this feature can cause.
     */
    public function saveAddresses(Model $subject): void
    {
        if (! app(AddressConfig::class)->enabled()) {
            return;
        }

        $this->normalizeAddressValues();

        $service = app(AddressService::class);

        foreach ($this->addressKinds() as $kind) {
            if (! $this->addressHasAnswer($kind)) {
                continue;
            }

            $service->save($subject, $kind, $this->addresses[$kind]);
        }
    }

    /**
     * A country and nothing else is not an address — it is a default the member
     * never touched. Persisting it would write `formatted = "Nepal"` and DUAL-WRITE
     * that string onto the ID card, replacing a real address the tenant already had
     * with the name of a country. An optional kind left blank must leave no trace.
     */
    private function addressHasAnswer(string $kind): bool
    {
        $values = $this->addresses[$kind] ?? [];

        if (blank($values['country_code'] ?? null)) {
            return false;
        }

        foreach ($values as $key => $value) {
            if ($key !== 'country_code' && filled($value)) {
                return true;
            }
        }

        return false;
    }
}
