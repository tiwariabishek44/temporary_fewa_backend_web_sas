<?php

/*
|--------------------------------------------------------------------------
| Registration intake schema (manifest)
|--------------------------------------------------------------------------
|
| Single source of truth for the canonical registration fields and
| document types asked during membership intake. Consumed by:
|
|   - Database\Seeders\RegistrationFieldSeeder  (seeds registration_fields + per-type requirements)
|   - Database\Seeders\DocumentTypeSeeder       (seeds document_types + per-type requirements)
|
| Both seeders are idempotent (firstOrCreate / updateOrCreate). Edit this
| manifest to add new canonical fields or documents on fresh installs;
| existing rows keep their admin-edited values.
|
| Field types: text, number, email, phone, date, select, radio, checkbox, location
| Location field options: ['level' => 'province'|'district'|'local_level']
|
*/

return [
    'default_requirement' => 'required',

    'fields' => [
        [
            'code' => 'pan_number_en',
            'field_type' => 'text',
            'label_en' => 'PAN Number (English)',
            'label_ne' => 'प्यान नम्बर (अंग्रेजी)',
            'placeholder_en' => null,
            'placeholder_ne' => null,
            'help_text_en' => null,
            'help_text_ne' => null,
            'options' => null,
            'validation_rules' => ['max' => 32],
            'order_index' => 30,
            'is_active' => true,
        ],
        [
            'code' => 'pan_number_ne',
            'field_type' => 'text',
            'label_en' => 'PAN Number (Nepali)',
            'label_ne' => 'प्यान नम्बर (नेपाली)',
            'placeholder_en' => null,
            'placeholder_ne' => null,
            'help_text_en' => null,
            'help_text_ne' => null,
            'options' => null,
            'validation_rules' => ['max' => 32],
            'order_index' => 40,
            'is_active' => true,
        ],
    ],

    'documents' => [
        [
            'code' => 'citizenship_copy',
            'name_en' => 'Citizenship Copy',
            'name_ne' => 'नागरिकता प्रतिलिपि',
            'description_en' => 'Upload a clear photo or scan of the owner citizenship.',
            'description_ne' => 'मालिकको नागरिकताको स्पष्ट फोटो वा स्क्यान अपलोड गर्नुहोस्।',
            'allowed_mime' => ['image/jpeg', 'image/png', 'application/pdf'],
            'max_size_kb' => 4096,
            'order_index' => 10,
            'is_active' => true,
        ],
        [
            'code' => 'pan_certificate',
            'name_en' => 'PAN Certificate',
            'name_ne' => 'प्यान दर्ता प्रमाणपत्र',
            'description_en' => 'Upload the store PAN certificate issued by the government.',
            'description_ne' => 'सरकारद्वारा जारी गरिएको पसलको प्यान प्रमाणपत्र अपलोड गर्नुहोस्।',
            'allowed_mime' => ['image/jpeg', 'image/png', 'application/pdf'],
            'max_size_kb' => 4096,
            'order_index' => 20,
            'is_active' => true,
        ],
    ],
];
