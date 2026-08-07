<?php

return [
    'sms_message' => 'Your OTP code is :code. It expires in :minutes minutes.',
    'test_sms_default' => 'OTP integration test from :app.',
    'errors' => [
        'phone_required' => 'A phone number is required for SMS OTP delivery.',
        'phone_invalid' => 'Phone number must be exactly 10 digits.',
        'sms_disabled' => 'SMS delivery is currently disabled.',
        'email_required' => 'An email address is required for OTP delivery.',
        'sms_failed' => 'Could not send OTP via SMS: :message',
    ],
];
