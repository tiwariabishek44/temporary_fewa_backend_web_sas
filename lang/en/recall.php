<?php

return [
    // Page titles (browser <title>)
    'title' => 'Recall Notices',
    'title_form_new' => 'New Recall',
    'title_form_edit' => 'Edit Recall',
    'title_detail' => 'Recall Detail',
    'title_reports_inbox' => 'Recall Reports Inbox',

    // Tab labels (recall-page segmented control). Dotted keys on purpose: bare
    // __('Notices')/__('Reports') collide with the notices.php / reports.php
    // groups and return the whole array (500) on a case-insensitive filesystem.
    'tab_notices' => 'Notices',
    'tab_reports' => 'Reports',

    // Index
    'recall_notices' => 'Recall Notices',
    'new_recall' => '+ New recall',
    'all_statuses' => 'All statuses',
    'status_draft' => 'Draft',
    'status_published' => 'Published',
    'status_withdrawn' => 'Withdrawn',
    'search_title' => 'Search title…',
    'col_title' => 'Title',
    'col_items' => 'Items',
    'col_status' => 'Status',
    'col_scope' => 'Scope',
    'col_published' => 'Published',
    'col_reports' => 'Reports',
    'col_action' => 'Action',
    'view' => 'View',
    'no_recalls_yet' => 'No recalls yet.',

    // Form
    'edit_recall' => 'Edit recall',
    'new_recall_heading' => 'New recall',
    'title_en' => 'Title (English)',
    'title_ne' => 'शीर्षक (नेपाली)',
    'description_en' => 'Description (English)',
    'description_ne' => 'विवरण (नेपाली)',
    'reason_en' => 'Reason (English, optional)',
    'reason_ne' => 'कारण (नेपाली, वैकल्पिक)',
    'title_ko' => 'Title (Korean)',
    'description_ko' => 'Description (Korean)',
    'reason_ko' => 'Reason (Korean, optional)',
    'link_medicine_heading' => 'Link medicine from catalog (optional)',
    'search_catalog' => 'Search catalog',
    'catalog_placeholder' => 'Type 2+ chars…',
    'catalog_medicine_linked' => 'Catalog medicine linked:',
    'recalled_medicines' => 'Recalled medicines',
    'medicine_name' => 'Medicine name',
    'batch_number' => 'Batch number',
    'manufacturer' => 'Manufacturer',
    'mfg_date' => 'Mfg date',
    'exp_date' => 'Exp date',
    'item_reason' => 'Item-specific reason (optional)',
    'remove' => 'Remove',
    'add_another_medicine' => '+ Add another medicine',
    'save_draft' => 'Save draft',
    'publish_now' => 'Publish now',

    // Reports inbox
    'standalone_reports' => 'Standalone recall reports',
    'standalone_reports_hint' => 'Reports submitted by pharmacies that are not tied to a published recall notice.',
    'col_submitted' => 'Submitted',
    'col_pharmacy' => 'Pharmacy',
    'col_product' => 'Product',
    'col_batch' => 'Batch',
    'col_stock_in' => 'Stock-in',
    'convert_to_notice' => 'Convert to recall notice',
    'inbox_empty' => 'Inbox empty.',
];
