<?php

return [

    // ── Sharing policy defaults ─────────────────────────────────────────
    // Per-module directional defaults consumed by SubOrgSharingPolicySeeder
    // and by SubOrgSharingPolicy::mode() as the fallback when no DB row
    // exists yet for a (module_key, direction) pair.
    //
    // direction: master_to_suborg | suborg_to_suborg | suborg_to_master
    // mode:      allow | deny | on_approval
    //
    // Source: docs/superpowers/specs/2026-07-03-sub-organizations-design.md §7
    // "Per-module plan" table (Default matrix M→S / S→S / S→M). Phase A only
    // wires news + notices through the ContentSharingGate; the remaining
    // T1 content modules are seeded ahead of their own gate wiring.
    'sharing_defaults' => [
        'news' => [
            'master_to_suborg' => 'allow',
            'suborg_to_suborg' => 'deny',
            'suborg_to_master' => 'on_approval',
        ],
        'notices' => [
            'master_to_suborg' => 'allow',
            'suborg_to_suborg' => 'deny',
            'suborg_to_master' => 'on_approval',
        ],
        'events' => [
            'master_to_suborg' => 'allow',
            'suborg_to_suborg' => 'deny',
            'suborg_to_master' => 'on_approval',
        ],
        'activities' => [
            'master_to_suborg' => 'allow',
            'suborg_to_suborg' => 'deny',
            'suborg_to_master' => 'on_approval',
        ],
        'media_gallery' => [
            'master_to_suborg' => 'allow',
            'suborg_to_suborg' => 'deny',
            'suborg_to_master' => 'on_approval',
        ],
        'downloads' => [
            'master_to_suborg' => 'allow',
            'suborg_to_suborg' => 'deny',
            'suborg_to_master' => 'on_approval',
        ],
        // Banners are gated individually across the codebase (never as one "banners" key).
        'ad_banner' => [
            'master_to_suborg' => 'allow',
            'suborg_to_suborg' => 'deny',
            'suborg_to_master' => 'deny',
        ],
        'announcement_banner' => [
            'master_to_suborg' => 'allow',
            'suborg_to_suborg' => 'deny',
            'suborg_to_master' => 'deny',
        ],
        'app_slider' => [
            'master_to_suborg' => 'allow',
            'suborg_to_suborg' => 'deny',
            'suborg_to_master' => 'deny',
        ],
        'press_releases' => [
            'master_to_suborg' => 'allow',
            'suborg_to_suborg' => 'deny',
            'suborg_to_master' => 'on_approval',
        ],
        // People modules are gated individually across the codebase.
        'board_members' => [
            'master_to_suborg' => 'allow',
            'suborg_to_suborg' => 'deny',
            'suborg_to_master' => 'deny',
        ],
        'founding_members' => [
            'master_to_suborg' => 'allow',
            'suborg_to_suborg' => 'deny',
            'suborg_to_master' => 'deny',
        ],
        'emergency_contacts' => [
            'master_to_suborg' => 'allow',
            'suborg_to_suborg' => 'deny',
            'suborg_to_master' => 'deny',
        ],
    ],

];
