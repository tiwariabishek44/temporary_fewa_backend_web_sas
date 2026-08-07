<?php

return [
    // Account menu/modal heading in the shared dashboard shell. Dotted key on
    // purpose: bare __('Profile') collides with this profile.php group and
    // returns the whole array (500) on a case-insensitive filesystem.
    'title' => 'Profile',

    // Facebook-style member "you-page" hero header.
    'hero' => [
        'verified' => 'Verified member',
        'pending' => 'Under review',
        'member_since' => 'Member since',
        'member_code' => 'Member code',
        'edit' => 'Edit profile',
        // The cover and the photo are now edited SEPARATELY, each by its own
        // cropper in the hero. `edit_cover` used to label a single pill that
        // linked down to a form owning both — hence the old "& photo" wording.
        'edit_cover' => 'Edit cover',
        'edit_photo' => 'Edit photo',
        'remove_photo' => 'Remove photo',
        'remove_cover' => 'Remove cover',
        'photo_updated' => 'Profile photo updated.',
        'photo_removed' => 'Profile photo removed.',
        'cover_updated' => 'Cover photo updated.',
        'cover_removed' => 'Cover photo removed.',
        'no_membership_type' => 'No membership type',
        'cover_alt' => 'Cover photo',
        'avatar_alt' => 'Profile photo',
    ],

    // The account/details form below the hero on /you, behind a disclosure so the
    // hub does not open on a wall of inputs.
    'details' => [
        'summary' => 'Edit profile details',
        'hint' => 'Name, phone, language and address. Your photo and cover are edited above.',
    ],
];
