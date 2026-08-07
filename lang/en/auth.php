<?php

return [
    'forgot' => [
        'title' => 'Forgot Password',
        'heading' => 'Reset your password',
        'description' => 'Enter your registered email address to receive a one-time code.',
        'email_label' => 'Email address',
        'link' => 'Forgot password?',
        'submit' => 'Send OTP',
        'back_to_login' => 'Back to login',
        'sent' => 'We have sent an OTP to your registered channel. Use it within the next few minutes.',
        'invalid_credentials' => 'We could not find an account with that email.',
        'account_inactive' => 'Your account is inactive. Please contact support.',
        'otp_error' => 'Could not send OTP: :message',
    ],
    'reset' => [
        'title' => 'Update Password',
        'heading' => 'Enter the OTP and your new password',
        'description' => 'Use the 6-digit OTP you received and choose a new password to continue.',
        'email_label' => 'Email address',
        'code_label' => 'OTP code',
        'password_label' => 'New password',
        'password_confirm_label' => 'Confirm password',
        'submit' => 'Update password',
        'back_to_request' => 'Need a new code?',
        'invalid_credentials' => 'We could not find an account with that email.',
        'account_inactive' => 'Your account is inactive. Please contact support.',
        'otp_error' => 'OTP verification failed: :message',
        'success' => 'Your password has been updated. Please sign in with the new password.',
    ],
    'google' => [
        'disabled' => 'Google sign-in is not currently enabled.',
        'failed' => 'Could not sign in with Google. Please try again.',
        'invalid_token' => 'The Google authentication token is invalid or expired.',
    ],
    'account_inactive' => 'Your account is inactive. Please contact support.',
];
