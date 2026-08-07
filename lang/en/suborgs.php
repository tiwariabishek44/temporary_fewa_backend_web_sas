<?php

return [
    // Nav / page headings
    'title' => 'Sub-Organizations',
    'create_title' => 'Add Sub-Organization',
    'edit_title' => 'Edit Sub-Organization',
    'back_to_list' => '← Back to Sub-Organizations',

    // Table columns
    'col_name' => 'Name',
    'col_slug' => 'Subdomain',
    'col_status' => 'Status',
    'col_admin' => 'Admin',
    'no_suborgs' => 'No sub-organizations yet.',
    'add_suborg' => '+ Add Sub-Organization',

    // Status
    'active' => 'Active',
    'suspended' => 'Suspended',

    // Actions
    'edit' => 'Edit',
    'suspend' => 'Suspend',
    'activate' => 'Activate',
    'unassign' => 'Remove',
    'assign' => 'Assign',
    'no_admin_assigned' => '— none —',
    'choose_admin' => '— choose an admin —',

    // Form fields
    'slug' => 'Subdomain label',
    'slug_help' => 'Used as the nested host, e.g. label.yourtenant.example.com. Letters, numbers, dashes only.',
    'name_en' => 'Name (EN)',
    'name_ne' => 'Name (NE)',
    'name_ko' => 'Name (KO)',
    'status' => 'Status',
    'save' => 'Save',
    'cancel' => 'Cancel',

    // Toasts / errors
    'created' => 'Sub-organization created.',
    'updated' => 'Sub-organization updated.',
    'activated' => ':name activated.',
    'suspended_toast' => ':name suspended.',
    'reserved_slug' => 'That subdomain label is reserved. Please choose another.',
    'admin_appointed' => ':admin appointed as admin of :suborg.',
    'admin_unassigned' => ':admin is no longer a sub-organization admin.',
    'cannot_appoint_self' => 'You cannot appoint yourself — that would lock you out of this page.',

    // Sharing Policy page (Task 10)
    'sharing_title' => 'Sharing Policy',
    'sharing_help' => 'Control how content flows between the master organization and its sub-organizations, module by module.',
    'sharing_updated' => 'Sharing policy updated.',
    'col_module' => 'Module',
    'direction_labels' => [
        'master_to_suborg' => 'Master → Sub-Org',
        'suborg_to_suborg' => 'Sub-Org → Sub-Org',
        'suborg_to_master' => 'Sub-Org → Master',
    ],
    'mode_labels' => [
        'allow' => 'Allow',
        'deny' => 'Deny',
        'on_approval' => 'On Approval',
    ],
    'module_labels' => [
        'news' => 'News',
        'notices' => 'Notices',
        'events' => 'Events',
        'activities' => 'Activities',
        'media_gallery' => 'Media Gallery',
        'downloads' => 'Downloads',
        'ad_banner' => 'Ad Banner',
        'announcement_banner' => 'Announcement Banner',
        'app_slider' => 'App Slider',
        'press_releases' => 'Press Releases',
        'board_members' => 'Board Members',
        'founding_members' => 'Founding Members',
        'emergency_contacts' => 'Emergency Contacts',
    ],

    // Content Approval Queue page (Task 12)
    'approvals_title' => 'Content Approvals',
    'approvals_help' => 'Content submitted up by sub-organizations awaiting master approval.',
    'col_title' => 'Title',
    'col_suborg' => 'Sub-Organization',
    'col_submitted' => 'Submitted',
    'approve' => 'Approve',
    'reject' => 'Reject',
    'no_pending_approvals' => 'No content is waiting for approval.',
    'approval_approved' => 'Content approved and is now master-visible.',
    'approval_rejected' => 'Content rejected and returned to the sub-organization.',
    'unknown_suborg' => '— unknown —',

    // Per-item share-scope control on News/Notice forms (Task 11)
    'share_scope' => [
        'heading' => 'Sharing',
        'label' => 'Share scope',
        'master_hint' => 'Choose how this item is shared with your sub-organizations.',
        'suborg_hint' => 'This is private to your sub-organization unless you choose to share it.',
        'targets_label' => 'Share with',
        'targets_help' => 'Choose which sub-organizations can see this item.',
        'options' => [
            'master_all' => 'Broadcast to all sub-organizations',
            'master_selected' => 'Share with selected sub-organizations only',
            'master_only' => 'Master only — not shared with sub-organizations',
            'suborg_private' => 'Private to my sub-organization',
            'suborg_shared' => 'Share with selected sibling sub-organizations',
            'submitted_up' => 'Submit to master for approval',
        ],
    ],
];
