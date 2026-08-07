<?php

return [

    'enums' => [
        'gender' => [
            ['value' => 'male',   'label' => 'Male'],
            ['value' => 'female', 'label' => 'Female'],
            ['value' => 'other',  'label' => 'Other'],
        ],

        'route_of_administration' => [
            ['value' => 'oral',          'label' => 'Oral'],
            ['value' => 'intravenous',   'label' => 'Intravenous (IV)'],
            ['value' => 'intramuscular', 'label' => 'Intramuscular (IM)'],
            ['value' => 'subcutaneous',  'label' => 'Subcutaneous (SC)'],
            ['value' => 'topical',       'label' => 'Topical'],
            ['value' => 'inhalation',    'label' => 'Inhalation'],
            ['value' => 'rectal',        'label' => 'Rectal'],
            ['value' => 'ophthalmic',    'label' => 'Ophthalmic'],
            ['value' => 'other',         'label' => 'Other'],
        ],

        'seriousness' => [
            ['value' => 'serious',     'label' => 'Serious'],
            ['value' => 'non_serious', 'label' => 'Non-serious'],
        ],

        'outcome' => [
            ['value' => 'recovered',              'label' => 'Recovered'],
            ['value' => 'recovering',             'label' => 'Recovering'],
            ['value' => 'not_recovered',          'label' => 'Not Recovered'],
            ['value' => 'recovered_with_sequelae','label' => 'Recovered with sequelae'],
            ['value' => 'fatal',                  'label' => 'Fatal'],
            ['value' => 'unknown',                'label' => 'Unknown'],
        ],

        'report_status' => [
            ['value' => 'submitted',    'label' => 'Submitted'],
            ['value' => 'under_review', 'label' => 'Under Review'],
            ['value' => 'reviewed',     'label' => 'Reviewed'],
        ],
    ],

    'attachments' => [
        'max_count' => 3,
        'max_size_kb' => 5120,
        'allowed_mimes' => [
            'image/jpeg',
            'image/png',
            'image/gif',
            'image/webp',
            'image/heic',
            'image/heif',
            'image/bmp',
            'application/pdf',
        ],
        'allowed_extensions' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'heif', 'bmp', 'pdf'],
    ],

    'field_limits' => [
        'patient_initials_max' => 20,
        'patient_age_min' => 0,
        'patient_age_max' => 150,
        'patient_weight_min' => 0,
        'patient_weight_max' => 500,
        'drug_name_max' => 255,
        'drug_strength_dose_max' => 120,
        'reaction_description_max' => 5000,
        'other_medicines_max' => 2000,
        'medical_history_max' => 2000,
        'other_comments_max' => 2000,
    ],

    'storage_disk' => 'private',
    'storage_path_prefix' => 'adr/reports',
];
