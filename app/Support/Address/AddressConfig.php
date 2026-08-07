<?php

namespace App\Support\Address;

use App\Models\Address;
use App\Support\Settings\Settings;

/**
 * The single gate for address capture — per tenant, per membership type.
 *
 * ISOLATION IS STRUCTURAL, NOT CONVENTIONAL. The values are rows in the tenant's
 * OWN `app_settings` table and the config default (config/settings.php →
 * membership.address) is `enabled => false`. A tenant that never flips the toggle
 * never enters the new code path, so the other 27 behave byte-for-byte as they do
 * today. That is why this class contains no tenant allowlist, no sector check and
 * no `rolpali` string: any tenant can adopt the feature by flipping a toggle, and
 * none can be dragged into it by a code change.
 *
 * Every host (wizard, admin create/edit, profile) asks the same two questions:
 *
 *     $kinds = $config->kindsFor($membershipTypeId);   // [] ⇒ render nothing at all
 *     $config->isRequired($kind);                      // ⇒ add the `required` rule
 */
class AddressConfig
{
    private const MASTER_KEY = 'membership.address.enabled';

    /** The master gate. Everything else is dead config while this is false. */
    public function enabled(): bool
    {
        return (bool) Settings::getBool(self::MASTER_KEY, false);
    }

    /**
     * The address kinds to collect for a membership type — a subset of
     * ['permanent', 'temporary'], in the order a form collects them.
     *
     * A kind's `membership_type_ids` list is an ALLOWLIST: empty means every type.
     * A restricted kind is NOT collected when no type is in play ($membershipTypeId
     * === null, e.g. a tenant with membership.has_types = false), because there is
     * nothing to match it against — collecting it anyway would ask a renewing member
     * for a permanent address the tenant deliberately excluded.
     *
     * @return list<string>
     */
    public function kindsFor(?int $membershipTypeId = null): array
    {
        if (! $this->enabled()) {
            return [];
        }

        $kinds = [];

        foreach (Address::KINDS as $kind) {
            if (! $this->kindEnabled($kind)) {
                continue;
            }

            $typeIds = $this->membershipTypeIds($kind);

            if ($typeIds === []) {
                $kinds[] = $kind;

                continue;
            }

            if ($membershipTypeId !== null && in_array((int) $membershipTypeId, $typeIds, true)) {
                $kinds[] = $kind;
            }
        }

        return $kinds;
    }

    /**
     * Whether a kind, once collected, may be left blank. Callers must gate on
     * kindsFor() first — a kind that is not collected is never required.
     */
    public function isRequired(string $kind): bool
    {
        if (! $this->kindEnabled($kind)) {
            return false;
        }

        return (bool) Settings::getBool($this->key($kind, 'required'), false);
    }

    /**
     * The country the picker preselects, or null to force an explicit choice.
     * Normalised to upper case: `np` and `NP` must not both be able to exist.
     */
    public function defaultCountry(string $kind): ?string
    {
        $value = Settings::get($this->key($kind, 'default_country'));

        $value = is_string($value) ? strtoupper(trim($value)) : null;

        return ($value === null || $value === '') ? null : $value;
    }

    /**
     * The countries a kind's picker floats to the top of its ~200-country list,
     * most-preferred first.
     *
     * DERIVED, NOT A NEW SETTING. It is the tenant's own `default_country` — the one
     * fact they have already stated about where their members live — so a tenant in
     * Qatar reorders their own picker by editing a setting, with no release and no
     * effect on the other 27. There is no country named here, and none may be: a
     * constant would bake the first client's identity into shared code that every
     * tenant inherits.
     *
     * A kind with NO default of its own (temporary, deliberately: the tenant wants an
     * explicit pick) inherits the other kinds' defaults as pins. PINNING IS NOT
     * PRESELECTING — initAddresses() still seeds `country_code` from defaultCountry(),
     * so that picker still opens on the "select a country" placeholder. Forcing a
     * choice is not the same as making the likeliest choice hard to find: the member
     * filling a temporary address is overwhelmingly the one whose permanent address is
     * in the tenant's home country.
     *
     * @return list<string>
     */
    public function pinnedCountries(string $kind): array
    {
        if (! $this->enabled()) {
            return [];
        }

        $codes = [$this->defaultCountry($kind)];

        foreach (Address::KINDS as $other) {
            if ($other !== $kind) {
                $codes[] = $this->defaultCountry($other);
            }
        }

        return array_values(array_unique(array_filter($codes)));
    }

    /** Whether the master gate AND this kind's own toggle are both on. */
    public function kindEnabled(string $kind): bool
    {
        if (! in_array($kind, Address::KINDS, true) || ! $this->enabled()) {
            return false;
        }

        return (bool) Settings::getBool($this->key($kind, 'enabled'), false);
    }

    /**
     * The membership types a kind is collected for. `[]` = every type.
     *
     * @return list<int>
     */
    public function membershipTypeIds(string $kind): array
    {
        $ids = Settings::getArray($this->key($kind, 'membership_type_ids'), []);

        return array_values(array_unique(array_map('intval', array_filter($ids, 'is_numeric'))));
    }

    private function key(string $kind, string $leaf): string
    {
        return "membership.address.{$kind}.{$leaf}";
    }
}
