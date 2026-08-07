<?php

return [
    'welcome' => [
        'eyebrow' => 'Welcome To',
    ],
    'cards' => [
        'latest_news' => 'Latest News',
        'press_releases' => 'Press Releases',
        'downloads' => 'Downloads',
        'view_all' => 'View all',
        'download' => 'Download',
    ],
    'slider' => [
        'go_to' => 'Go to slide',
    ],
    'empty' => [
        'banners' => 'Banners will appear here once they are published.',
        'associates' => 'Associates will appear here soon.',
        'news' => 'News highlights will be listed here after publishing.',
        'notices' => 'No notices at this time.',
        'press_releases' => 'No press releases yet.',
        'downloads' => 'No downloads available.',
    ],
    'sections' => [
        'latest_news' => 'Latest News',
        'associates' => 'Our Associates',
        'mobile_app' => 'Download our mobile app',
        'vision_mission_objectives' => 'Vision, Mission & Objectives',
        // Per-card headings for the vision section. MUST be dotted keys: bare
        // __('Vision')/__('Mission')/__('Objectives') work only by luck today
        // (no matching group file), and would break the moment a vision.php /
        // mission.php / objectives.php group is added on a case-insensitive FS.
        'vision' => 'Vision',
        'mission' => 'Mission',
        'objectives' => 'Objectives',
    ],
    // Column headings for the news_grid section. These MUST be dotted keys:
    // bare keys like __('News') collide with the top-level news.php / notices.php
    // / downloads.php translation groups and resolve to the whole array on a
    // case-insensitive filesystem, which then crashes htmlspecialchars().
    'news_grid' => [
        'news' => 'News',
        'notices' => 'Notices',
        'downloads' => 'Downloads',
    ],
    // NCDA Network section (Medicine Availability module showcase).
    'network' => [
        'title' => 'NCDA Network',
        'subtitle' => 'Find where medicines are available across our member network.',
        'cta' => 'Explore availability',
    ],
    'subcopy' => [
        'latest_news' => 'Stay updated with announcements and stories from the association.',
    ],
    // Auto-opening homepage recall-notice modal (parity with the mobile app).
    'recall' => [
        'badge' => 'Recall Notice',
        'view' => 'View details',
        'dismiss' => 'Dismiss',
    ],
    // Guest-only, mobile-only "join us" CTA box above the banner. Admin-gated
    // (home.guest_cta.enabled), default off; on for Rolpali out of the box.
    'guest_cta' => [
        'title' => 'Join our organization',
        'subtitle' => 'Sign in to your account or apply to become a member.',
        'login' => 'Login',
        'register' => 'Register application',
        'dismiss' => 'Dismiss',
    ],
    'actions' => [
        'view_all_news' => 'View all news',
        'read_more' => 'Read more',
        'read_less' => 'Read less',
        'download_app' => 'Download the app',
        'view_all_associates' => 'View all',
        'view_more' => 'View more',
        'view_less' => 'View less',
    ],
    'mobile_app' => [
        'eyebrow' => 'Get the app',
        'features' => [
            'one_tap' => 'All services, one tap away',
            'realtime' => 'Real-time notices & updates',
            'bilingual' => 'Available in English & Nepali',
        ],
        'badges' => [
            // Official store-badge microcopy. Brand names ("App Store",
            // "Google Play") stay literal in the component.
            'ios_prefix' => 'Download on the',
            'android_prefix' => 'Get it on',
            'apk' => 'Download APK',
        ],
        'cards' => [
            'one_tap' => [
                'title' => 'Everything in one tap',
                'text' => 'All member services, renewals and payments in a single app.',
            ],
            'realtime' => [
                'title' => 'Real-time updates',
                'text' => 'Get notices, alerts and announcements the moment they publish.',
            ],
            'bilingual' => [
                'title' => 'English & Nepali',
                'text' => 'Use the app comfortably in your preferred language.',
            ],
        ],
    ],
];
