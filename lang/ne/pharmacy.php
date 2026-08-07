<?php

return [
    // Pharmacy DDA (Department of Drug Administration) profile — mirrors
    // mobile ARB pharmacy* keys so /api/v1/* responses and web fallbacks can
    // share a single string source. Keep in sync with
    // fewaoms_clients_apps/<client>/lib/l10n/arb/app_{en,ne}.arb.
    'dda' => [
        'page_title' => 'फार्मेसी DDA जानकारी',
        'save_cta' => 'बचत गर्नुहोस्',
        'saved_toast' => 'DDA जानकारी बचत भयो।',
        'error_load' => 'तपाईंको DDA जानकारी लोड गर्न सकिएन।',
        'error_save' => 'बचत गर्न सकिएन। कृपया फेरि प्रयास गर्नुहोस्।',
        'field' => [
            'license' => 'DDA लाइसेन्स नम्बर',
            'pharmacist_name' => 'इन्चार्ज फार्मासिस्ट — नाम',
        ],
        'tile' => [
            'title_empty' => 'फार्मेसी DDA लाइसेन्स थप्नुहोस्',
            'title_filled' => 'फार्मेसी DDA लाइसेन्स',
            'subtitle_required' => 'ADR रिपोर्टिङका लागि आवश्यक',
            'subtitle_edit' => 'सम्पादन गर्न ट्याप गर्नुहोस्',
        ],
    ],
];
