<?php

return [
    // Member-portal page title (layouts.dashboard <title>). Dotted key on
    // purpose: bare __('Downloads') collides with this downloads.php group.
    'title' => 'Downloads',

    'public' => [
        'index' => [
            'title' => 'Downloads',
            'pill' => 'Resources',
            'heading' => 'Downloads',
            'subheading' => 'Access and download official documents, forms, and templates.',
            'download' => 'Download',
            'downloads_label' => 'downloads',
            'empty_title' => 'No downloads available',
            'empty_body' => 'Check back later for downloadable documents and forms.',
            'previous' => 'Previous',
            'next' => 'Next',
        ],
    ],
    'admin' => [
        'page_title' => 'Downloads',
        'page_subtitle' => 'Manage downloadable documents, forms, and templates for the public website and mobile app.',
        'create_title' => 'New Download',
        'edit_title' => 'Edit: :title',
        'search_placeholder' => 'Search downloads...',
        'empty' => 'No downloads found. Create your first download to get started.',
        'sections' => [
            'content' => 'Content',
            'file' => 'File',
            'settings' => 'Settings',
        ],
        'fields' => [
            'title_en' => 'Title (English)',
            'title_ne' => 'Title (Nepali)',
            'title_ko' => 'Title (Korean)',
            'description_en' => 'Description (English)',
            'description_ne' => 'Description (Nepali)',
            'description_ko' => 'Description (Korean)',
            'file' => 'File',
            'replace_file' => 'Replace file',
            'sort_order' => 'Sort order',
        ],
        'help' => [
            'file_hint' => 'Max 2 MB. Supported formats: PDF, Word, Excel, images, and more.',
            'replace_file' => 'Upload a new file to replace the current one.',
        ],
        'table' => [
            'title' => 'Title',
            'file' => 'File',
            'downloads' => 'Downloads',
            'status' => 'Status',
            'actions' => 'Actions',
        ],
        'filters' => [
            'all' => 'All statuses',
            'draft' => 'Draft',
            'published' => 'Published',
            'archived' => 'Archived',
        ],
        'status' => [
            'draft' => 'Draft',
            'published' => 'Published',
            'archived' => 'Archived',
        ],
        'actions' => [
            'create' => 'New Download',
            'save_draft' => 'Save as Draft',
            'save_publish' => 'Save & Publish',
            'publish' => 'Publish',
            'archive' => 'Archive',
            'preview' => 'Preview',
        ],
        'confirm' => [
            'publish' => 'Are you sure you want to publish this download?',
            'archive' => 'Are you sure you want to archive this download?',
            'delete' => 'Are you sure you want to delete this download? This action cannot be undone.',
        ],
        'notifications' => [
            'saved' => 'Download saved successfully.',
            'published' => 'Download published.',
            'archived' => 'Download archived.',
            'drafted' => 'Download moved to draft.',
            'deleted' => 'Download deleted.',
        ],
    ],
    'api' => [
        'not_found' => 'Download not found.',
        'file_missing' => 'File not found for this download.',
    ],
    'home' => [
        'title' => 'Downloads',
        'subtitle' => 'Documents & Forms',
        'view_all' => 'View All Downloads',
        'empty' => 'No downloads available at the moment.',
    ],
];
