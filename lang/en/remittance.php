<?php

return [
    // -------------------------------------------------------------------------
    // Admin hub (3-card landing)
    // -------------------------------------------------------------------------
    'hub_title' => 'Remittance',
    'hub_subtitle' => 'Manage the remittance providers, the page header content and the custom fields that describe them.',
    'hub_entries_desc' => 'Create and edit the remittance providers shown on your public page.',
    'hub_page_desc' => 'Edit the intro title, subtitle, address and note shown above the providers.',
    'hub_fields_desc' => 'Define the custom fields that make up the page and each provider.',
    'hub_count_entries' => '{0}No providers|{1}:count provider|[2,*]:count providers',
    'hub_count_fields' => '{0}No fields|{1}:count field|[2,*]:count fields',

    // -------------------------------------------------------------------------
    // Providers (entries) list + form
    // -------------------------------------------------------------------------
    'providers' => 'Providers',
    'page_content' => 'Page Content',
    'add_provider' => 'Add Provider',
    'edit_provider' => 'Edit Provider',
    'edit_page_content' => 'Edit Page Content',
    'no_providers' => 'No remittance providers have been added yet.',
    'back_to_remittance' => 'Remittance',

    // Table columns
    'col_name' => 'Name',
    'col_status' => 'Active',

    'example' => 'Example',

    // Image upload
    'current_image' => 'Current image',
    'choose_image' => 'Choose image',
    'remove_image' => 'Remove image',

    // -------------------------------------------------------------------------
    // Custom Fields page
    // -------------------------------------------------------------------------
    'custom_fields' => 'Custom Fields',
    'add_field' => 'Add Field',
    'edit_field' => 'Edit Field',

    // Scope
    'scope' => 'Scope',
    'scope_page' => 'Page header',
    'scope_entry' => 'Provider',
    'scope_immutable_note' => 'The scope is fixed once a field is created.',

    // Table columns
    'col_key' => 'Key',
    'col_scope' => 'Scope',
    'col_label' => 'Label',
    'col_type' => 'Type',
    'col_required' => 'Required',

    'no_custom_fields' => 'No custom fields have been added yet.',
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

    // Row actions
    'move_up' => 'Move Up',
    'move_down' => 'Move Down',
    'edit' => 'Edit',
    'delete' => 'Delete',
    'delete_confirm' => 'Are you sure you want to delete this field? This cannot be undone.',
    'confirm_delete_provider' => 'Are you sure you want to delete this provider? This cannot be undone.',

    // Boolean display
    'yes' => 'Yes',
    'no' => 'No',

    // Form actions
    'save' => 'Save',
    'cancel' => 'Cancel',

    // Toast messages
    'field_saved' => 'Field saved.',
    'field_deleted' => 'Field deleted.',
    'entry_saved' => 'Provider saved.',
    'entry_deleted' => 'Provider deleted.',
    'page_saved' => 'Page content saved.',

    // -------------------------------------------------------------------------
    // Public page
    // -------------------------------------------------------------------------
    'public_title' => 'Remittance Services',
    'public_subtitle' => 'The remittance providers we pay out for.',
    'public_eyebrow' => 'Remittance',
    'public_empty_title' => 'No remittance providers yet',
    'public_empty_body' => 'Providers will appear here once they are published.',
];
