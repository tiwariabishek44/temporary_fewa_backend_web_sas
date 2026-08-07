<?php

return [
    // Member-portal page title (layouts.dashboard <title>). Dotted key on
    // purpose: bare __('Notifications') collides with this notifications.php group.
    'title' => 'Notifications',

    'feed' => [
        'page_title' => 'Notification centre',
        'page_subtitle' => 'Review your in-app, push, SMS, and email alerts in one place.',
        'unread_badge' => 'Unread: :count',
        'filter_all' => 'All',
        'filter_unread' => 'Unread',
        'action_mark_all' => 'Mark all as read',
        'action_mark_read' => 'Mark as read',
        'action_view' => 'Open',
        'empty' => 'You are all caught up!',
        'unread_label' => 'Unread',
        'channel_in_app' => 'In-app',
        'channel_push' => 'Push',
        'channel_sms' => 'SMS',
        'channel_email' => 'Email',
        'sent_time' => ':time',
        'toast_marked' => 'Notification marked as read.',
        'toast_marked_all' => 'All notifications marked as read.',
        'no_title' => 'Notification',
    ],
    'mail' => [
        'subject' => 'New notice published',
    ],
    'membership_request_submitted' => [
        'title' => 'Application received',
        'body' => 'We have received your membership application. You can track its status from your profile.',
    ],
    'webpush' => [
        'enable' => 'Enable notifications',
        'enabled' => 'Notifications on',
        'blocked' => 'Notifications blocked in browser',
        'unsupported' => 'Notifications not supported',
        'enabling' => 'Enabling…',
        'toast_enabled' => 'Browser notifications enabled.',
        'toast_denied' => 'Notification permission was denied. Enable it in your browser settings to receive alerts.',
        'toast_error' => 'Could not enable notifications. Please try again.',
    ],
    'errors' => [
        'sms_invalid_phone' => 'Recipient phone number must be exactly 10 digits.',
    ],
];
