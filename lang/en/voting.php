<?php

return [
    // Common
    'polls' => 'Polls',
    'new_poll' => 'New Poll',
    'view' => 'View',
    'edit' => 'Edit',
    'results' => 'Results',
    'publish' => 'Publish',
    'close' => 'Close',
    'delete' => 'Delete',
    'cancel' => 'Cancel',
    'back' => 'Back',
    'clear' => 'Clear filters',
    'loading' => 'Loading…',

    // Status labels
    'status_draft' => 'Draft',
    'status_published' => 'Published',
    'status_closed' => 'Closed',
    'all_statuses' => 'All statuses',

    // List
    'list_heading' => 'Polls',
    'search_placeholder' => 'Search by title',
    'col_title' => 'Title',
    'col_status' => 'Status',
    'col_audience' => 'Audience',
    'col_votes' => 'Votes',
    'col_window' => 'Open / Close',
    'col_actions' => 'Actions',
    'no_polls_found' => 'No polls found',
    'no_polls_hint' => 'Create your first poll to start gathering member input.',
    'members_count' => ':count members',
    'no_schedule' => 'No schedule',
    'opens_label' => 'Opens',
    'closes_label' => 'Closes',
    'confirm_delete' => 'Delete this poll? This cannot be undone.',
    'confirm_close' => 'Close this poll now? Members will no longer be able to vote.',
    'confirm_publish' => 'Publish this poll and notify the eligible audience?',

    // Form
    'create_heading' => 'Create Poll',
    'edit_heading' => 'Edit Poll',
    'field_title' => 'Title',
    'field_title_placeholder' => 'e.g. Where should we hold the AGM?',
    'field_description' => 'Description',
    'field_description_placeholder' => 'Optional context for members (plain text).',
    'field_options' => 'Options',
    'field_option_placeholder' => 'Option label',
    'add_option' => 'Add option',
    'remove_option' => 'Remove',
    'move_up' => 'Move up',
    'move_down' => 'Move down',
    'field_max_selections' => 'Maximum selections',
    'field_max_selections_hint' => '1 = single choice. Higher allows multi-select up to this many options.',
    'field_allow_revote' => 'Allow members to change their vote before close',
    'field_schedule' => 'Schedule (optional)',
    'field_opens_at' => 'Opens at',
    'field_closes_at' => 'Closes at',
    'field_schedule_hint' => 'Times are in Nepal time (Asia/Kathmandu). Leave blank to open immediately on publish and stay open until you close it.',
    'save_draft' => 'Save draft',
    'publish_now' => 'Publish',
    'update_draft' => 'Save changes',

    // Audience picker
    'audience_heading' => 'Audience',
    'audience_broadcast' => 'All active members (broadcast)',
    'audience_broadcast_hint' => 'Every active member can see and vote in this poll.',
    'audience_membership_status' => 'Membership status',
    'audience_membership_type' => 'Membership type',
    'audience_multi_select_hint' => 'Hold Ctrl / Cmd to select multiple.',
    'audience_user_search' => 'Specific members',
    'audience_user_search_placeholder' => 'Search by name, email, or member code',
    'audience_user_search_empty' => 'No matching members.',
    'audience_user_add' => 'Add',
    'audience_user_remove' => 'Remove',
    'audience_users' => 'Selected members',
    'eligible_count' => ':count eligible members',
    'eligible_count_hint' => 'Live estimate of who can vote with the current audience.',

    // Results
    'results_heading' => 'Results',
    'results_anonymous_note' => 'Results are anonymous — only aggregate counts are shown, never who voted.',
    'total_votes' => 'Total votes',
    'turnout' => 'Turnout',
    'eligible_voters' => 'Eligible voters',
    'option_votes' => ':count votes',
    'no_votes_yet' => 'No votes have been cast yet.',

    // Validation
    'validation_title_required' => 'A poll title is required.',
    'validation_options_min' => 'Add at least two options.',
    'validation_option_label_required' => 'Each option needs a label.',
    'validation_closes_after_opens' => 'The close time must be after the open time.',
    'validation_max_selections_min' => 'Maximum selections must be at least 1.',

    // Flash
    'flash.draft_saved' => 'Poll draft saved.',
    'flash.published' => 'Poll published and the audience has been notified.',
    'flash.closed' => 'Poll closed.',
    'flash.deleted' => 'Poll deleted.',

    // Notification (member-facing)
    'notify.opened_title' => 'New poll: :title',
    'notify.opened_body' => 'A new poll is open for voting. Tap to cast your vote.',
];
