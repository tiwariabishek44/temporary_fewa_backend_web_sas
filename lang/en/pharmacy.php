<?php

return [
    // Pharmacy DDA (Department of Drug Administration) profile — mirrors
    // mobile ARB pharmacy* keys so /api/v1/* responses and web fallbacks can
    // share a single string source. Keep in sync with
    // fewaoms_clients_apps/<client>/lib/l10n/arb/app_{en,ne}.arb.
    'dda' => [
        'page_title' => 'Pharmacy DDA info',
        'save_cta' => 'Save',
        'saved_toast' => 'DDA info saved.',
        'error_load' => 'Could not load your DDA info.',
        'error_save' => 'Could not save. Please try again.',
        'field' => [
            'license' => 'DDA license number',
            'pharmacist_name' => 'Pharmacist in charge — name',
        ],
        'tile' => [
            'title_empty' => 'Add pharmacy DDA license',
            'title_filled' => 'Pharmacy DDA license',
            'subtitle_required' => 'Required for ADR reporting',
            'subtitle_edit' => 'Tap to edit',
        ],
    ],
];
