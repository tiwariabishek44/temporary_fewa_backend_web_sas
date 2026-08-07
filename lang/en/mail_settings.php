<?php

return [
    'page' => [
        'heading' => 'Mail Settings',
        'subheading' => 'Configure the SMTP server used for outbound email (account verification, password resets, notifications). Saved values override your .env defaults at runtime.',
        'fallback_notice' => 'Falls back to .env',
    ],
    'sections' => [
        'transport' => 'Transport',
        'credentials' => 'Credentials',
        'from' => 'Sender identity',
        'test' => 'Send test email',
    ],
    'fields' => [
        'mailer' => 'Mailer',
        'host' => 'SMTP host',
        'port' => 'SMTP port',
        'encryption' => 'Encryption',
        'username' => 'Username',
        'password' => 'Password',
        'from_address' => 'From address',
        'from_name' => 'From name',
        'test_recipient' => 'Test recipient',
    ],
    'options' => [
        'mailer' => [
            'smtp' => 'SMTP',
            'log' => 'Log file (no delivery)',
        ],
        'encryption' => [
            'tls' => 'TLS',
            'ssl' => 'SSL',
            'null' => 'None',
        ],
    ],
    'placeholders' => [
        'password_keep' => 'Leave blank to keep the existing password',
        'password_new' => 'Paste new SMTP password',
    ],
    'badges' => [
        'password_set' => 'Set',
        'password_missing' => 'Not set',
    ],
    'help' => [
        'password' => 'Stored encrypted in the tenant secret store. Never displayed back.',
        'test' => 'Save your changes first, then send a probe to confirm the credentials reach the relay.',
    ],
    'actions' => [
        'save' => 'Save mail settings',
        'send_test' => 'Send test email',
        'reset' => 'Reset to .env defaults',
    ],
    'confirm' => [
        'reset' => 'Clear all admin-configured mail settings and the stored password? The .env values will take effect again.',
    ],
    'messages' => [
        'saved' => 'Mail settings saved.',
        'reset_done' => 'Mail settings cleared. .env defaults are in effect.',
        'test_sent' => 'Test email dispatched to :email.',
        'test_failed' => 'Test email failed: :message',
    ],
    'test' => [
        'subject' => 'Mail configuration test from :app',
        'body' => "Mail configuration test from :app admin at :timestamp.\n\nIf you received this message, your SMTP settings are working correctly.",
    ],
];
