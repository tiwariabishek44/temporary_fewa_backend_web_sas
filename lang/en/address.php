<?php

/**
 * Address field labels.
 *
 * The `*_types` maps mirror the libaddressinput enums exactly
 * (CommerceGuys\Addressing\AddressFormat\{AdministrativeArea,Locality,DependentLocality,PostalCode}Type).
 * A country's metadata names one of these keys and the intl driver looks the
 * human label up here — which is how the UAE says "Emirate", Japan says
 * "Prefecture" and the USA says "State" with no country-specific code.
 *
 * If libaddressinput ever adds a new type key, the driver falls back to a
 * title-cased version of the raw key rather than throwing.
 */
return [

    'country' => 'Country',

    // The two kinds. These strings are what the tenant-isolation test asserts are
    // ABSENT from a wizard whose tenant never enabled address capture — renaming
    // them means updating tests/Feature/Address/TenantIsolationTest.php too.
    'kinds' => [
        'permanent' => 'Permanent Address',
        'temporary' => 'Temporary Address',
    ],

    'optional' => 'optional',
    'select_country' => 'Select a country',
    'select_option' => 'Select…',
    'search_placeholder' => 'Type to filter…',
    'search_country_placeholder' => 'Search countries…',
    'unstructured' => 'Imported address — re-enter it to place this member on the district map.',

    'errors' => [
        // A dependent tier holding a value its parent does not offer: a district
        // from another province, an emirate's area from another emirate. Only a
        // crafted payload can produce it — the cascade cannot.
        'out_of_hierarchy' => 'The selected :field does not belong to the option chosen above it.',
    ],

    // Generic field labels (used when a country declares no specific type).
    //
    // `address_line1` / `address_line2` / `postal_code` — and the whole
    // `postal_code_types` map below — are NO LONGER REACHABLE from a form: since
    // 2026-07-14 the address is selects-only, so the intl driver emits subdivision
    // tiers and nothing else. They are kept because AddressFormatter still READS
    // those columns when rendering an existing row (see the Rolpali backfill), and a
    // future consumer that displays one deserves a label rather than a raw key.
    'fields' => [
        'address_line1' => 'Address line 1',
        'address_line2' => 'Address line 2',
        'administrative_area' => 'Province',
        'locality' => 'City',
        'dependent_locality' => 'Suburb',
        'postal_code' => 'Postal code',
    ],

    'administrative_area_types' => [
        'area' => 'Area',
        'canton' => 'Canton',
        'county' => 'County',
        'department' => 'Department',
        'district' => 'District',
        'do_si' => 'Do / Si',
        'emirate' => 'Emirate',
        'island' => 'Island',
        'parish' => 'Parish',
        'prefecture' => 'Prefecture',
        'province' => 'Province',
        'region' => 'Region',
        'state' => 'State',
    ],

    'locality_types' => [
        'city' => 'City',
        'district' => 'District',
        'post_town' => 'Post town',
        'suburb' => 'Suburb',
        'town_city' => 'Town / City',
    ],

    'dependent_locality_types' => [
        'district' => 'District',
        'neighborhood' => 'Neighbourhood',
        'village_township' => 'Village / Township',
        'suburb' => 'Suburb',
        'townland' => 'Townland',
    ],

    'postal_code_types' => [
        'eircode' => 'Eircode',
        'pin' => 'PIN code',
        'postal' => 'Postal code',
        'zip' => 'ZIP code',
    ],

    // Nepal tier — served by NepalAddressDriver off our own tables, because
    // libaddressinput carries no subdivision data for NP at all.
    //
    // `ward` and `street` are dead: both were removed from the form on 2026-07-14
    // (a ward was a number input, a tole was free text — neither can be a select).
    // `ward_number` is NOT dead: AddressFormatter still renders it for any stored row
    // that has a ward, so an address captured before the change keeps printing
    // correctly on the ID card.
    'nepal' => [
        'province' => 'Province',
        'district' => 'District',
        'local_level' => 'Local level',
        'ward' => 'Ward',
        'street' => 'Tole / Street',
        'ward_number' => 'Ward :number',
    ],
];
