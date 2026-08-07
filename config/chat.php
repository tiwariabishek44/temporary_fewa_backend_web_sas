<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Content Moderation (AC-UGC-1 — Apple Guideline 1.2 UGC requirement)
    |--------------------------------------------------------------------------
    |
    | Server-side objectionable-content filter applied to every chat message
    | BEFORE it is persisted or delivered. A message containing any blocklisted
    | term is rejected outright (HTTP 422, error code CHAT_MESSAGE_BLOCKED) so
    | it never reaches the database or the push fan-out.
    |
    | Matching is case-insensitive and word-boundary aware to avoid the
    | "Scunthorpe problem" (innocent words that merely contain a banned
    | substring must not be flagged).
    |
    */

    'moderation' => [

        // Master switch. When false the filter is bypassed entirely.
        'enabled' => env('CHAT_MODERATION_ENABLED', true),

        // Banned terms / phrases. Case-insensitive, matched on word boundaries.
        // Keep this a moderate, real default set; tenants/ops can extend it.
        'blocklist' => [
            'fuck',
            'fucker',
            'fucking',
            'motherfucker',
            'shit',
            'bullshit',
            'bitch',
            'bastard',
            'asshole',
            'dickhead',
            'cunt',
            'slut',
            'whore',
            'faggot',
            'nigger',
            'nigga',
            'retard',
            'rape',
            'pedophile',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Zero-Tolerance EULA Gate (AC-UGC-4 — Apple Guideline 1.2 UGC requirement)
    |--------------------------------------------------------------------------
    |
    | A user must accept a versioned "no objectionable content / no abuse"
    | EULA before using chat. Acceptance is stored per-user WITH the version
    | accepted (users.chat_eula_version + chat_eula_accepted_at). The chat-use
    | surface is gated by EnsureChatEulaAccepted, which blocks the request with
    | HTTP 403 + error code CHAT_EULA_NOT_ACCEPTED whenever the user's accepted
    | version is null or LESS THAN current_version below.
    |
    | Bump current_version whenever the EULA text changes materially — every
    | user is then forced to re-accept before chatting again.
    |
    */

    'eula' => [

        // The EULA version a user must have accepted to use chat. Increment to
        // force a re-accept across all users after the terms change.
        'current_version' => (int) env('CHAT_EULA_VERSION', 1),

        // Hosted URL of the human-readable EULA text the app links to from the
        // acceptance prompt. Null until ops supplies the published URL.
        'url' => env('CHAT_EULA_URL'),
    ],
];
