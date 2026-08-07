<?php

return [
    // Nav / page headings
    'title' => 'उप-संस्थाहरू',
    'create_title' => 'उप-संस्था थप्नुहोस्',
    'edit_title' => 'उप-संस्था सम्पादन गर्नुहोस्',
    'back_to_list' => '← उप-संस्थाहरूमा फर्कनुहोस्',

    // Table columns
    'col_name' => 'नाम',
    'col_slug' => 'सबडोमेन',
    'col_status' => 'स्थिति',
    'col_admin' => 'प्रशासक',
    'no_suborgs' => 'हालसम्म कुनै उप-संस्था छैन।',
    'add_suborg' => '+ उप-संस्था थप्नुहोस्',

    // Status
    'active' => 'सक्रिय',
    'suspended' => 'निलम्बित',

    // Actions
    'edit' => 'सम्पादन',
    'suspend' => 'निलम्बन गर्नुहोस्',
    'activate' => 'सक्रिय गर्नुहोस्',
    'unassign' => 'हटाउनुहोस्',
    'assign' => 'तोक्नुहोस्',
    'no_admin_assigned' => '— कोही छैन —',
    'choose_admin' => '— प्रशासक छान्नुहोस् —',

    // Form fields
    'slug' => 'सबडोमेन लेबल',
    'slug_help' => 'नेस्टेड होस्टको रूपमा प्रयोग हुन्छ, जस्तै label.yourtenant.example.com। अक्षर, अंक, ड्यास मात्र।',
    'name_en' => 'नाम (अंग्रेजी)',
    'name_ne' => 'नाम (नेपाली)',
    'name_ko' => 'नाम (कोरियन)',
    'status' => 'स्थिति',
    'save' => 'सेभ गर्नुहोस्',
    'cancel' => 'रद्द गर्नुहोस्',

    // Toasts / errors
    'created' => 'उप-संस्था सिर्जना भयो।',
    'updated' => 'उप-संस्था अपडेट भयो।',
    'activated' => ':name सक्रिय गरियो।',
    'suspended_toast' => ':name निलम्बित गरियो।',
    'reserved_slug' => 'त्यो सबडोमेन लेबल आरक्षित छ। कृपया अर्को छान्नुहोस्।',
    'admin_appointed' => ':admin लाई :suborg को प्रशासक तोकियो।',
    'admin_unassigned' => ':admin अब उप-संस्था प्रशासक होइन।',
    'cannot_appoint_self' => 'तपाईं आफैलाई तोक्न सक्नुहुन्न — यसले तपाईंलाई यो पृष्ठबाट बाहिर राख्नेछ।',

    // Sharing Policy page (Task 10)
    'sharing_title' => 'साझेदारी नीति',
    'sharing_help' => 'मास्टर संस्था र यसका उप-संस्थाहरू बीच सामग्री कसरी प्रवाह हुन्छ भन्ने कुरा मोड्युल अनुसार नियन्त्रण गर्नुहोस्।',
    'sharing_updated' => 'साझेदारी नीति अपडेट भयो।',
    'col_module' => 'मोड्युल',
    'direction_labels' => [
        'master_to_suborg' => 'मास्टर → उप-संस्था',
        'suborg_to_suborg' => 'उप-संस्था → उप-संस्था',
        'suborg_to_master' => 'उप-संस्था → मास्टर',
    ],
    'mode_labels' => [
        'allow' => 'अनुमति',
        'deny' => 'अस्वीकार',
        'on_approval' => 'स्वीकृतिमा',
    ],
    'module_labels' => [
        'news' => 'समाचार',
        'notices' => 'सूचनाहरू',
        'events' => 'कार्यक्रमहरू',
        'activities' => 'गतिविधिहरू',
        'media_gallery' => 'मिडिया ग्यालेरी',
        'downloads' => 'डाउनलोडहरू',
        'ad_banner' => 'विज्ञापन ब्यानर',
        'announcement_banner' => 'घोषणा ब्यानर',
        'app_slider' => 'एप स्लाइडर',
        'press_releases' => 'प्रेस विज्ञप्तिहरू',
        'board_members' => 'बोर्ड सदस्यहरू',
        'founding_members' => 'संस्थापक सदस्यहरू',
        'emergency_contacts' => 'आपतकालीन सम्पर्कहरू',
    ],

    // Content Approval Queue page (Task 12)
    'approvals_title' => 'सामग्री स्वीकृतिहरू',
    'approvals_help' => 'उप-संस्थाहरूले पेश गरेको र मास्टर स्वीकृतिको प्रतीक्षामा रहेको सामग्री।',
    'col_title' => 'शीर्षक',
    'col_suborg' => 'उप-संस्था',
    'col_submitted' => 'पेश गरिएको',
    'approve' => 'स्वीकृत गर्नुहोस्',
    'reject' => 'अस्वीकार गर्नुहोस्',
    'no_pending_approvals' => 'स्वीकृतिको प्रतीक्षामा कुनै सामग्री छैन।',
    'approval_approved' => 'सामग्री स्वीकृत भयो र अब मास्टरबाट देखिने भयो।',
    'approval_rejected' => 'सामग्री अस्वीकार गरियो र उप-संस्थामा फर्काइयो।',
    'unknown_suborg' => '— अज्ञात —',

    // Per-item share-scope control on News/Notice forms (Task 11)
    'share_scope' => [
        'heading' => 'साझेदारी',
        'label' => 'साझा दायरा',
        'master_hint' => 'यो वस्तु तपाईंका उप-संस्थाहरूसँग कसरी साझा गर्ने भन्ने छान्नुहोस्।',
        'suborg_hint' => 'तपाईंले साझा गर्न नछानेसम्म यो तपाईंको उप-संस्थामा मात्र निजी रहन्छ।',
        'targets_label' => 'यिनीहरूसँग साझा गर्नुहोस्',
        'targets_help' => 'कुन उप-संस्थाहरूले यो वस्तु देख्न सक्छन् भनी छान्नुहोस्।',
        'options' => [
            'master_all' => 'सबै उप-संस्थाहरूमा प्रसारण गर्नुहोस्',
            'master_selected' => 'छानिएका उप-संस्थाहरूसँग मात्र साझा गर्नुहोस्',
            'master_only' => 'मास्टर मात्र — उप-संस्थाहरूसँग साझा गरिएको छैन',
            'suborg_private' => 'मेरो उप-संस्थामा मात्र निजी',
            'suborg_shared' => 'छानिएका सहोदर उप-संस्थाहरूसँग साझा गर्नुहोस्',
            'submitted_up' => 'स्वीकृतिको लागि मास्टरलाई पेश गर्नुहोस्',
        ],
    ],
];
