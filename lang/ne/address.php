<?php

/**
 * ठेगाना फिल्डका लेबलहरू — English counterpart: lang/en/address.php.
 *
 * The `*_types` keys mirror the libaddressinput enums exactly; only the values
 * are translated. Do not rename a key here without renaming it there.
 */
return [

    'country' => 'देश',

    'kinds' => [
        'permanent' => 'स्थायी ठेगाना',
        'temporary' => 'अस्थायी ठेगाना',
    ],

    'optional' => 'ऐच्छिक',
    'select_country' => 'देश छान्नुहोस्',
    'select_option' => 'छान्नुहोस्…',
    'search_placeholder' => 'खोज्न टाइप गर्नुहोस्…',
    'search_country_placeholder' => 'देश खोज्नुहोस्…',
    'unstructured' => 'आयात गरिएको ठेगाना — जिल्ला नक्सामा देखाउन पुनः प्रविष्ट गर्नुहोस्।',

    'errors' => [
        'out_of_hierarchy' => 'छानिएको :field माथि छानिएको विकल्पअन्तर्गत पर्दैन।',
    ],

    'fields' => [
        'address_line1' => 'ठेगाना पङ्क्ति १',
        'address_line2' => 'ठेगाना पङ्क्ति २',
        'administrative_area' => 'प्रदेश',
        'locality' => 'सहर',
        'dependent_locality' => 'टोल',
        'postal_code' => 'हुलाक कोड',
    ],

    'administrative_area_types' => [
        'area' => 'क्षेत्र',
        'canton' => 'क्यान्टोन',
        'county' => 'काउन्टी',
        'department' => 'डिपार्टमेन्ट',
        'district' => 'जिल्ला',
        'do_si' => 'दो / सी',
        'emirate' => 'अमिरात',
        'island' => 'टापु',
        'parish' => 'प्यारिस',
        'prefecture' => 'प्रिफेक्चर',
        'province' => 'प्रदेश',
        'region' => 'क्षेत्र',
        'state' => 'राज्य',
    ],

    'locality_types' => [
        'city' => 'सहर',
        'district' => 'जिल्ला',
        'post_town' => 'हुलाक सहर',
        'suburb' => 'उपनगर',
        'town_city' => 'नगर / सहर',
    ],

    'dependent_locality_types' => [
        'district' => 'जिल्ला',
        'neighborhood' => 'छिमेक',
        'village_township' => 'गाउँ / टोल',
        'suburb' => 'उपनगर',
        'townland' => 'टाउनल्यान्ड',
    ],

    'postal_code_types' => [
        'eircode' => 'आयरकोड',
        'pin' => 'पिन कोड',
        'postal' => 'हुलाक कोड',
        'zip' => 'जिप कोड',
    ],

    'nepal' => [
        'province' => 'प्रदेश',
        'district' => 'जिल्ला',
        'local_level' => 'स्थानीय तह',
        'ward' => 'वडा',
        'street' => 'टोल / मार्ग',
        'ward_number' => 'वडा नं. :number',
    ],
];
