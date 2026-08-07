<?php

return [
    // -------------------------------------------------------------------------
    // Custom Fields page  (Task 6)
    // Tasks 7 and 8 will append their own sections below this one.
    // -------------------------------------------------------------------------

    // Page heading & toolbar
    'custom_fields' => 'Custom Fields',
    'add_field' => 'Add Field',

    // Table columns
    'col_key' => 'Key',
    'col_label' => 'Label',
    'col_type' => 'Type',
    'col_required' => 'Required',

    // Boolean display
    'yes' => 'Yes',
    'no' => 'No',

    // Row actions
    'move_up' => 'Move Up',
    'move_down' => 'Move Down',
    'edit' => 'Edit',
    'delete' => 'Delete',
    'delete_confirm' => 'Are you sure you want to delete this field? This cannot be undone.',

    // Empty state
    'no_custom_fields' => 'No custom fields have been added yet.',

    // Slide-out / modal form heading
    'edit_field' => 'Edit Field',

    // Key field note
    'key_immutable_note' => 'The internal key is generated once and never changes when you rename the label.',

    // Form field labels
    'label_en' => 'Label (English)',
    'label_ne' => 'Label (Nepali)',
    'label_ko' => 'Label (Korean)',
    'type' => 'Type',
    'required' => 'Required',

    // Options editor (select / multiselect)
    'options' => 'Options',
    'option_value' => 'Value',
    'option_label_en' => 'Label (English)',
    'option_label_ne' => 'Label (Nepali)',
    'add_option' => 'Add Option',

    // Allowed calendars (date fields)
    'allowed_calendars' => 'Allowed Calendars',
    'calendar_ad' => 'AD (Gregorian)',
    'calendar_bs' => 'BS (Bikram Sambat)',

    // Form actions
    'save' => 'Save',
    'cancel' => 'Cancel',

    // Toast messages
    'field_saved' => 'Field saved.',
    'field_deleted' => 'Field deleted.',

    // -------------------------------------------------------------------------
    // Service Categories page  (Task 7)
    // -------------------------------------------------------------------------

    // Page heading & toolbar
    'categories' => 'Service Categories',
    'add_category' => 'Add Category',

    // Form headings
    'edit_category' => 'Edit Category',

    // Form field labels
    'category_name_en'          => 'Name (English)',
    'category_name_ne'          => 'Name (Nepali)',
    'category_name_ko'          => 'Name (Korean)',
    'sort_order'                => 'Sort Order',
    'active'                    => 'Active',

    // Empty state
    'no_categories' => 'No service categories have been added yet.',

    // Delete confirmation
    'confirm_delete_category' => 'Are you sure you want to delete this category? Services in this category will become uncategorised.',

    // Toast messages
    'category_saved' => 'Category saved.',
    'category_deleted' => 'Category deleted.',

    // -------------------------------------------------------------------------
    // Services (Add/Edit) page  (Task 8)
    // -------------------------------------------------------------------------

    // Page headings & toolbar
    'services' => 'Services',
    'add_service' => 'Add Service',
    'edit_service' => 'Edit Service',

    // Table columns
    'col_title' => 'Title',
    'col_category' => 'Category',
    'col_status' => 'Active',

    // Category select
    'category' => 'Category',
    'no_category' => '— None —',

    // Example badge
    'example' => 'Example',

    // Empty state
    'no_services' => 'No services have been added yet.',

    // Delete confirmation
    'confirm_delete_service' => 'Are you sure you want to delete this service? This cannot be undone.',

    // Toast messages
    'service_saved' => 'Service saved.',
    'service_deleted' => 'Service deleted.',

    // -------------------------------------------------------------------------
    // Public Services page (nav + table)
    // -------------------------------------------------------------------------

    // Public page hero
    'public_title' => 'Our Services',
    'public_subtitle' => 'The services we offer to our members and community.',
    'public_eyebrow' => 'Services',

    // Category filter tabs
    'all_categories' => 'All',
    'uncategorised' => 'Uncategorised',

    // Table
    'public_empty_title' => 'No services available yet',
    'public_empty_body' => 'Services will appear here once they are published.',

    // Type-aware cells
    'show_more' => 'Show more',
    'show_less' => 'Show less',
    'empty_value' => '—',
    'free' => 'Free',
    'currency_prefix' => 'Rs',

    // -------------------------------------------------------------------------
    // Admin hub (3-card landing)
    // -------------------------------------------------------------------------
    'hub_title' => 'Services',
    'hub_subtitle' => 'Manage your services, categories and the custom fields that describe them.',
    'hub_services_desc' => 'Create and edit the services shown on your public page.',
    'hub_categories_desc' => 'Group services into categories for filtering.',
    'hub_fields_desc' => 'Define the custom fields that make up each service.',
    'hub_count_services' => '{0}No services|{1}:count service|[2,*]:count services',
    'hub_count_categories' => '{0}No categories|{1}:count category|[2,*]:count categories',
    'hub_count_fields' => '{0}No fields|{1}:count field|[2,*]:count fields',
    'back_to_services' => 'Services',
];
