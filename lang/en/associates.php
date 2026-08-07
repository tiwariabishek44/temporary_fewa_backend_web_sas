<?php

return [
    'title' => 'Associates',

    // Generic alt text for a logo when the associate has no name (name is optional).
    'logo_fallback_alt' => 'Associate logo',

    'tabs' => [
        'associates' => 'Associates',
        'types' => 'Types',
    ],

    'actions' => [
        'add' => 'Add associate',
        'add_type' => 'Add type',
        'edit' => 'Edit',
        'save' => 'Save',
        'cancel' => 'Cancel',
        'remove' => 'Remove',
    ],

    'associates' => [
        'heading' => 'Associates',
        'subheading' => 'Manage partner and associate logos grouped by type.',
        'add_heading' => 'Add associate',
        'edit_heading' => 'Edit associate',
        'empty_title' => 'No associates yet',
        'empty_body' => 'Add your first associate to display its logo on the public site.',
    ],

    'types' => [
        'heading' => 'Associate types',
        'subheading' => 'Group associates by type and choose where each type appears.',
        'add_heading' => 'Add type',
        'edit_heading' => 'Edit type',
        'empty_title' => 'No types yet',
        'empty_body' => 'Create a type before adding associates — every associate belongs to a type.',
        'none_available' => 'Create an associate type first, then add associates to it.',
    ],

    'fields' => [
        'name_en' => 'Name (English)',
        'name_ne' => 'Name (Nepali)',
        'name_ko' => 'Name (Korean)',
        'description_en' => 'Description (English)',
        'description_ne' => 'Description (Nepali)',
        'description_ko' => 'Description (Korean)',
        'logo' => 'Logo',
        'logo_hint' => 'JPG, PNG, or WEBP up to 1 MB.',
        'link_url' => 'Link URL',
        'type' => 'Type',
        'placement' => 'Placement',
        'is_active' => 'Active',
        'order_index' => 'Order',
    ],

    'placements' => [
        'home_section' => 'Home page section',
        'above_footer' => 'Above the footer (all pages)',
        'in_footer' => 'Inside the footer (all pages)',
        'hidden' => 'Only on the Associates page',
    ],

    'notifications' => [
        'associate_saved' => 'Associate saved.',
        'associate_deleted' => 'Associate removed.',
        'type_saved' => 'Type saved.',
        'type_deleted' => 'Type removed.',
    ],

    'validation' => [
        'logo_required' => 'Add a logo image for the associate.',
        'type_required' => 'Choose a type for the associate.',
    ],

    'table' => [
        'logo' => 'Logo',
        'name' => 'Name',
        'type' => 'Type',
        'placement' => 'Placement',
        'status' => 'Status',
        'count' => 'Associates',
        'actions' => 'Actions',
    ],

    'status' => [
        'active' => 'Active',
        'inactive' => 'Inactive',
    ],

    'public' => [
        'page_title' => 'Our Associates',
        'page_intro' => 'The partners, sponsors, and organizations we work with.',
        'empty' => 'Associates will appear here soon.',
        'visit' => 'Visit website',
    ],
];
