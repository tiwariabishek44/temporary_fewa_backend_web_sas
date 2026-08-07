<?php

return [
    // Eyebrow/breadcrumb label; was a bare __('Support') that collided with
    // support.php (this very file) on case-insensitive filesystems.
    'title' => 'Support',
    'list_heading' => 'Open tickets',
    'empty_list' => 'No tickets yet.',
    'new_ticket_heading' => 'New ticket',
    'conversation_heading' => 'Conversation',
    'select_prompt' => 'Select a ticket from the left or create a new one to get started.',
    'statuses' => [
        'open' => 'Open',
        'pending_admin' => 'Pending admin review',
        'waiting_member' => 'Waiting for you',
        'resolved' => 'Resolved',
        'closed' => 'Closed',
    ],
    'filters' => [
        'all' => 'All tickets',
    ],
    'actions' => [
        'submit_ticket' => 'Submit ticket',
        'submit_ticket_loading' => 'Submitting…',
        'send_message' => 'Send message',
        'send_message_loading' => 'Sending…',
    ],
    'fields' => [
        'subject' => 'Subject',
        'category' => 'Category',
        'message' => 'Message',
        'reply' => 'Reply',
        'updated_label' => 'Updated :time ago',
    ],
    'categories' => [
        'general' => 'General',
        'billing' => 'Billing',
        'technical' => 'Technical',
    ],
    'messages' => [
        'ticket_created' => 'Support ticket created.',
        'reply_sent' => 'Message sent to support.',
        'you' => 'You',
        'support' => 'Support',
        'no_messages' => 'No messages yet. Start the conversation below.',
    ],
];
