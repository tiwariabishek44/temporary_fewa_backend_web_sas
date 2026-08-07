<?php

return [
    // Member-facing digital ID card screen (/dashboard/id-card).
    'title' => 'ID Card',

    'header' => [
        'membership' => 'Membership',
        'id_card' => 'ID Card',
    ],

    'fields' => [
        'member_id' => 'Member ID',
        'address' => 'Address',
        'phone' => 'Phone',
        'email' => 'Email',
    ],

    'validity' => [
        'label' => 'Validity',
        'lifetime' => 'Lifetime member',
        'valid_until' => 'Valid until :date',
        'active' => 'Active',
    ],

    'qr_alt' => 'Verification QR code',
    'verify_hint' => 'Scan the QR or verify at',

    // The REAL, admin-issued card: the rendered front/back PNGs.
    'card' => [
        'title' => 'Your official ID card',
        'front' => 'Front',
        'back' => 'Back',
        'download_front' => 'Download front',
        'download_back' => 'Download back',
        'serial' => 'Card number',
    ],

    // render_status pending/rendering — the page polls until it flips.
    'preparing' => [
        'title' => 'Your card is being prepared',
        'body' => 'We are generating your official ID card. This page updates by itself as soon as it is ready.',
    ],

    // Render failed, or the card is on record but its image is not retrievable.
    // Deliberately neutral: the underlying reason is never shown to the member.
    'unavailable' => [
        'title' => 'Card not available yet',
        'body' => 'Your ID card cannot be shown right now. Please contact the office for help.',
    ],

    // Verified member with no issued card yet: the built-from-profile lookalike.
    'preview' => [
        'badge' => 'Preview',
        'title' => 'Preview — not your official card',
        'body' => 'This is built from your profile so you can check your details. Your official ID card will appear here once the office issues it.',
    ],

    'not_verified' => [
        'title' => 'Your ID card is on the way',
        'body' => 'Your digital ID card will be available here once your membership has been verified.',
        'cta' => 'View profile',
    ],
];
