<?php

return [
    'toast' => [
        'generic_error' => 'Something went wrong. Please try again.',
        'session_expired' => 'Your session has expired. Please refresh the page.',
        'session_refreshed' => 'Session refreshed — please try that again.',
        'network_error' => 'Network error. Check your connection.',
        'http_status' => 'HTTP :status',
    ],

    // Form-draft autosave banner (resources/js/admin-autosave.js). Delivered to
    // the module as data-autosave-i18n-* attributes on <main data-autosave-root>
    // in layouts/dashboard.blade.php — the JS never hardcodes user-facing copy.
    // :count is substituted in JS, so it must stay a literal placeholder here.
    'autosave' => [
        'message' => 'You have unsaved changes from a previous session (:count field(s) can be restored).',
        'restore' => 'Restore',
        'discard' => 'Discard',
        'attachments' => 'Uploaded files and images are not saved and must be attached again.',
        'skipped' => ':count more saved field(s) are not on screen right now — open the tab, panel or dialog they belong to.',

        // Save-failure notice. Shown when a Livewire request comes back non-2xx,
        // so the admin is never left thinking a 419 was merely "not saved yet".
        // :status is substituted in JS — keep it a literal placeholder here.
        'save_failed' => 'Your changes could NOT be saved (error :status). Nothing was saved.',
        'session_expired' => 'Your session expired, so your changes were NOT saved. Sign in again in another tab, then save.',
        'offline' => 'The server could not be reached, so your changes were NOT saved. Check your connection and try again.',
        'draft_kept' => 'Your typing is still stored in this browser — it will be offered for restore if you reload.',
        'dismiss' => 'Dismiss',
    ],
];
