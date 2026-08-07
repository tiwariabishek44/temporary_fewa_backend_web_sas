<?php

return [

    // ── Content ──────────────────────────────────────────────────────
    'cms_pages' => [
        'name' => 'CMS Pages',
        'description' => 'Static pages — about, contact, terms, privacy.',
        'icon' => 'document-text',
        'color' => 'blue',
        'category' => 'Content',
        'default_sectors' => ['*'],
        'default_install' => true,
        'plan_capability' => 'content',
    ],

    'app_slider' => [
        'name' => 'App Slider',
        'icon' => 'photo',
        'color' => 'purple',
        'category' => 'Content',
        'default_sectors' => ['*'],
        'default_install' => true,
        'plan_capability' => 'content',
    ],

    'media_gallery' => [
        'name' => 'Media Gallery',
        'icon' => 'photo',
        'color' => 'pink',
        'category' => 'Content',
        'default_sectors' => ['*'],
        'default_install' => true,
        'plan_capability' => 'media',
    ],

    'press_releases' => [
        'name' => 'Press Releases',
        'icon' => 'newspaper',
        'color' => 'amber',
        'category' => 'Content',
        'default_sectors' => ['cooperative', 'ngo', 'trade'],
        'default_install' => false,
        'plan_capability' => 'content',
    ],

    'community_alerts' => [
        'name' => 'Community Alerts',
        'icon' => 'megaphone',
        'color' => 'red',
        'category' => 'Content',
        'default_sectors' => ['cooperative', 'ngo'],
        'default_install' => false,
        'plan_capability' => 'content',
    ],

    'ad_banner' => [
        'name' => 'Ad Banner',
        'description' => 'Promotional banners with page targeting and first-visit overlay; renders on web and mobile.',
        'icon' => 'rectangle-stack',
        'color' => 'amber',
        'category' => 'Content',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => 'content',
    ],

    'announcement_banner' => [
        'name' => 'Announcement Banner',
        'description' => 'Scheduled announcement banners shown as a carousel or modal on the mobile home screen.',
        'icon' => 'megaphone',
        'color' => 'amber',
        'category' => 'Content',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => 'content',
        'requires' => [],
    ],

    'business_directory' => [
        'name' => 'Business Directory',
        'icon' => 'building-storefront',
        'color' => 'teal',
        'category' => 'Content',
        'default_sectors' => ['tourism', 'trade'],
        'default_install' => false,
        // NCDA runs the NCDA-only fork `ncda_business_directory` instead of this
        // generic module. Both were installed on NCDA at once, producing duplicate
        // admin sidebar groups, duplicate public pages and duplicate API surface.
        //
        // The `module_sector` pivot wires this module to the `pharma` sector, and
        // NCDA lives in `pharma` — so it kept surfacing in NCDA's own App Store,
        // one click away from re-creating the duplicate. The pivot CANNOT be
        // removed (tenants `002` and `api` are also `pharma`, and `api` has this
        // module installed), so the tenant is excluded instead. `exclude_tenants`
        // is the inverse of `only_tenants`: hidden in ModuleRegistry::forSector()
        // and refused by ModuleStateService::guardTenantNotExcluded(). Uninstall
        // stays allowed, which is how NCDA's legacy install row is cleaned up.
        //
        // KNOCK-ON: excluding a module also makes any module that `requires` it
        // impossible to INSTALL for the excluded tenant. Dependencies are never
        // auto-installed; guardDependenciesMet() simply refuses the dependent
        // with MissingDependenciesException while its requirement is absent —
        // and here the requirement can never be present. Today that means
        // `product_listings` (requires business_directory) can never be
        // installed for `ncda`. This is intentional and acceptable (NCDA does
        // not use product_listings); noted so the coupling isn't a surprise if a
        // future NCDA-relevant module ever declares this dependency.
        'exclude_tenants' => ['ncda'],
        'plan_capability' => 'content',
    ],

    'ncda_business_directory' => [
        'name' => 'NCDA Business Directory',
        'icon' => 'building-storefront',
        'color' => 'teal',
        'category' => 'Content',
        'default_sectors' => [],
        'default_install' => false,
        'only_tenants' => ['ncda'],
        'plan_capability' => 'content',
    ],

    // ── People ───────────────────────────────────────────────────────
    'members' => [
        'name' => 'Members',
        'icon' => 'user-group',
        'color' => 'indigo',
        'category' => 'People',
        'default_sectors' => ['*'],
        'default_install' => true,
        'plan_capability' => 'membership',
    ],

    'board_members' => [
        'name' => 'Board Members',
        'icon' => 'users',
        'color' => 'sky',
        'category' => 'People',
        'default_sectors' => ['cooperative', 'ngo', 'trade'],
        'default_install' => false,
        'plan_capability' => 'membership',
    ],

    'founding_members' => [
        'name' => 'Founding Members',
        'icon' => 'star',
        'color' => 'yellow',
        'category' => 'People',
        'default_sectors' => ['cooperative', 'ngo', 'trade'],
        'default_install' => false,
        'plan_capability' => 'membership',
    ],

    'emergency_contacts' => [
        'name' => 'Emergency Contacts',
        'icon' => 'phone',
        'color' => 'rose',
        'category' => 'People',
        'default_sectors' => ['cooperative', 'tourism', 'ngo'],
        'default_install' => false,
        'plan_capability' => 'membership',
    ],

    // ── Documents ────────────────────────────────────────────────────
    'certificates' => [
        'name' => 'Certificates',
        'icon' => 'document-check',
        'color' => 'green',
        'category' => 'Documents',
        'default_sectors' => ['cooperative', 'trade'],
        'default_install' => false,
        'plan_capability' => 'certificates',
        'requires' => ['members'],
    ],

    'id_cards' => [
        'name' => 'ID Cards',
        'icon' => 'identification',
        'color' => 'cyan',
        'category' => 'Documents',
        'default_sectors' => ['cooperative', 'trade'],
        'default_install' => false,
        'plan_capability' => 'documents',
        'requires' => ['members'],
    ],

    'legal_documents' => [
        'name' => 'Compliance & Regulation',
        'description' => 'Publish laws, policies, and compliance documents in bilingual rich text with PDF attachments.',
        'icon' => 'shield-check',
        'color' => 'sky',
        'category' => 'Compliance',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => 'documents',
    ],

    'adr_reporting' => [
        'name' => 'ADR Reporting',
        'description' => 'Adverse Drug Reaction reporting for pharmacies. Members submit reports via mobile; admin reviews and exports for DDA.',
        'icon' => 'shield-exclamation',
        'color' => 'red',
        'category' => 'Documents',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => null,
        'requires' => ['members'],
    ],

    'downloads' => [
        'name' => 'Downloads',
        'icon' => 'arrow-down-tray',
        'color' => 'slate',
        'category' => 'Documents',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => 'documents',
    ],

    'training' => [
        'name' => 'Training',
        'description' => 'Training programs with enrollment, materials, and completion certificates.',
        'icon' => 'academic-cap',
        'color' => 'indigo',
        'category' => 'Documents',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => 'documents',
        'requires' => ['certificates'],
    ],

    'medicines' => [
        'name' => 'Medicines Catalog',
        'description' => 'Companies → Generics → Medicines with clinical classification. Powers ADR/Recall drug pickers.',
        'icon' => 'beaker',
        'color' => 'teal',
        'category' => 'Documents',
        // Hard-locked to the NCDA tenant, exactly like ncda_business_directory
        // and availability_networks. This is an NCDA-domain catalog (it exists to
        // power the ADR / Recall drug pickers of the pharmacovigilance vertical),
        // so `only_tenants` locks it at visibility (ModuleRegistry::forSector() —
        // App Store / superadmin lists), at install time
        // (ModuleStateService::guardSectorAllowsModule()) and at runtime
        // (Settings::isModuleEnabled() → the `module:medicines` route gate + nav).
        // Its previous `default_sectors => ['medical', 'pharmacy']` referenced two
        // sector keys that do not exist in SectorSeeder, so no sector legitimately
        // depended on them; `[]` now means the module belongs to no sector pivot
        // and ModuleSectorSeeder never attaches it.
        'default_sectors' => [],
        'default_install' => false,
        'only_tenants' => ['ncda'],
        'plan_capability' => 'documents',
    ],

    // ── Messaging ────────────────────────────────────────────────────
    'chats' => [
        'name' => 'Chats',
        'icon' => 'chat-bubble-left-right',
        'color' => 'blue',
        'category' => 'Messaging',
        'default_sectors' => ['*'],
        'default_install' => true,
        'plan_capability' => 'messaging',
    ],

    'admin_mailbox' => [
        'name' => 'Admin Mailbox',
        'icon' => 'envelope',
        'color' => 'indigo',
        'category' => 'Messaging',
        'default_sectors' => ['*'],
        'default_install' => true,
        'plan_capability' => 'messaging',
    ],

    'bulk_sms' => [
        'name' => 'Bulk SMS',
        'icon' => 'paper-airplane',
        'color' => 'orange',
        'category' => 'Messaging',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => 'messaging',
    ],

    // ── Engagement ───────────────────────────────────────────────────
    'voting' => [
        'name' => 'Voting',
        'description' => 'Member polls and ballots with anonymous tallies and per-poll audiences.',
        'icon' => 'check-square',
        'color' => '#7C3AED',
        'category' => 'Engagement',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => null,
        'requires' => ['members'],
        'permissions' => [
            'voting.view',
            'voting.create',
            'voting.update',
            'voting.publish',
            'voting.close',
            'voting.delete',
            'voting.view_results',
        ],
        'routes' => [
            'admin_prefix' => 'admin/voting',
            'api_prefix' => 'api/v1/polls',
        ],
        'version' => '1.0',
    ],

    // ── Productivity ─────────────────────────────────────────────────
    'admin_todos' => [
        'name' => 'Admin Todos',
        'icon' => 'check-circle',
        'color' => 'emerald',
        'category' => 'Productivity',
        'default_sectors' => ['*'],
        'default_install' => true,
        'plan_capability' => null,
    ],

    'admin_notes' => [
        'name' => 'Admin Notes',
        'icon' => 'pencil-square',
        'color' => 'lime',
        'category' => 'Productivity',
        'default_sectors' => ['*'],
        'default_install' => true,
        'plan_capability' => null,
    ],

    'events' => [
        'name' => 'Events',
        'icon' => 'calendar',
        'color' => 'fuchsia',
        'category' => 'Productivity',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => 'content',
    ],

    'projects' => [
        'name' => 'Projects',
        'icon' => 'briefcase',
        'color' => 'violet',
        'category' => 'Productivity',
        'default_sectors' => ['ngo'],
        'default_install' => false,
        'plan_capability' => null,
    ],

    // ── Finance ──────────────────────────────────────────────────────
    'payments' => [
        'name' => 'Payments',
        'icon' => 'credit-card',
        'color' => 'green',
        'category' => 'Finance',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => 'finance',
    ],

    'fund_raiser' => [
        'name' => 'Fund Raiser',
        'icon' => 'heart',
        'color' => 'rose',
        'category' => 'Finance',
        'default_sectors' => ['cooperative', 'ngo'],
        'default_install' => false,
        'requires' => ['payments'],
        'plan_capability' => 'finance',
    ],

    // ── Tracking ─────────────────────────────────────────────────────
    'gps_tracking' => [
        'name' => 'GPS Tracking',
        'icon' => 'map-pin',
        'color' => 'red',
        'category' => 'Tracking',
        'default_sectors' => ['tourism', 'trade'],
        'default_install' => false,
        'plan_capability' => 'ai',
    ],

    // ── Finance ──────────────────────────────────────────────────────
    'accounting' => [
        'name' => 'Accounting',
        'description' => 'Track income and expenses with categories, attachments, reports and charts.',
        'icon' => 'calculator',
        'color' => 'emerald',
        'category' => 'Finance',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => 'finance',
        'permissions' => [
            'accounting.view',
            'accounting.create',
            'accounting.update',
            'accounting.delete',
            'accounting.view_reports',
            'accounting.manage_categories',
            'accounting.export',
        ],
        'routes' => [
            'admin_prefix' => 'admin/accounting',
        ],
        'version' => '1.0',
        'requires' => [],
    ],

    'loans' => [
        'name' => 'Loans',
        'description' => 'Member loan management with reducing-balance repayment schedules and due reminders.',
        'icon' => 'bank',
        'color' => '#2563EB',
        'category' => 'Finance',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => 'finance',
        'permissions' => [
            'loans.view',
            'loans.create',
            'loans.update',
            'loans.record_payment',
            'loans.delete',
            'loans.view_reports',
        ],
        'routes' => [
            'admin_prefix' => 'admin/loans',
            'api_prefix' => 'api/v1/loans',
        ],
        'version' => '1.0',
    ],

    'saving_schemes' => [
        'name' => 'Saving Schemes',
        'description' => 'Cooperative savings-scheme catalogue (बचत किसिम) — types, interest rates, and deposit terms.',
        'icon' => 'bank',
        'color' => '#0F766E',
        'category' => 'Finance',
        'default_sectors' => ['cooperative'],
        'default_install' => false,
        'plan_capability' => 'finance',
        'permissions' => [
            'saving_schemes.view',
            'saving_schemes.create',
            'saving_schemes.update',
            'saving_schemes.delete',
        ],
        'routes' => [
            'admin_prefix' => 'admin/saving-schemes',
            'api_prefix' => 'api/v1/saving-schemes',
        ],
        'version' => '1.0',
    ],

    // ── Compliance ───────────────────────────────────────────────────
    'recall_reporting' => [
        'name' => 'Recall Reporting',
        'description' => 'Broadcast medicine recalls to pharmacies and collect stock-status reports back.',
        'icon' => 'shield-exclamation',
        'color' => 'red',
        'category' => 'Compliance',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => 'compliance',
        'permissions' => [
            'recall.notices.manage',
            'recall.notices.view',
            'recall.reports.view',
            'setting.visibility.edit',
        ],
        'routes' => [
            'admin_prefix' => 'admin/recalls',
            'api_prefix' => 'api/v1/recalls',
        ],
    ],

    // ── Engagement ───────────────────────────────────────────────────
    'form_generator' => [
        'name' => 'Form Generator',
        'description' => 'Build custom forms, share public links, collect & export submissions.',
        'icon' => 'list-checks',
        'color' => '#0EA5E9',
        'category' => 'Engagement',
        'default_sectors' => ['*'],
        'default_install' => false,
        // INTENTIONAL: null so unbilled tenants aren't 404'd by the plan gate
        // (see memory project_plan_gate_unbilled).
        'plan_capability' => null,
        'permissions' => [
            'form_generator.view',
            'form_generator.create',
            'form_generator.update',
            'form_generator.delete',
            'form_generator.publish',
            'form_generator.submissions.view',
            'form_generator.submissions.export',
        ],
        'routes' => [
            'admin_prefix' => 'admin/forms',
        ],
        'requires' => [],
        'version' => '1.0',
    ],

    // ── Content (services) ───────────────────────────────────────────
    'services' => [
        'name' => 'Services',
        'description' => 'Tenant-defined service catalogue with custom typed fields and categories.',
        'icon' => 'briefcase',
        'color' => 'indigo',
        'category' => 'Content',
        'default_sectors' => ['*'],
        'default_install' => false,
        // INTENTIONAL: null so unbilled tenants are not 403'd by the plan gate
        // (see memory project_plan_gate_unbilled). CheckModuleEnabled only checks
        // tenant_module install state — plan_capability is not read by that middleware;
        // it is read by a separate plan-capability gate. null = not plan-gated.
        'plan_capability' => null,
        'requires' => [],
        'permissions' => [
            'services.view',
            'services.manage',
            'services.categories.manage',
            'services.fields.manage',
        ],
        'routes' => [
            'admin_prefix' => 'admin/services',
        ],
        'version' => '1.0',
    ],

    'remittance' => [
        'name' => 'Remittance Services',
        'description' => 'Public page listing the remittance providers (IME, Western Union, Prabhu, …) the tenant pays out for, with admin-managed custom fields.',
        'icon' => 'currency-dollar',
        'color' => 'green',
        'category' => 'Content',
        'default_sectors' => ['*'],
        'default_install' => false,
        // INTENTIONAL: null so unbilled tenants are not 403'd by the plan gate
        // (see memory project_plan_gate_unbilled). CheckModuleEnabled only checks
        // tenant_module install state — plan_capability is not read by that middleware;
        // it is read by a separate plan-capability gate. null = not plan-gated.
        'plan_capability' => null,
        'requires' => [],
        'permissions' => [
            'remittance.view',
            'remittance.manage',
            'remittance.fields.manage',
        ],
        'routes' => [
            'admin_prefix' => 'admin/remittance',
        ],
        'version' => '1.0',
    ],

    'availability_networks' => [
        'name' => 'Availability Networks',
        'description' => 'Duplicatable networks where approved businesses self-report item availability, shown on a per-district Nepal map. NCDA label: Medicine Availability Locator.',
        'icon' => 'map-pin',
        'color' => 'teal',
        'category' => 'Content',
        // Hard-locked to the NCDA tenant. `only_tenants` is what makes this
        // module invisible AND non-installable for every other tenant — it is
        // checked FIRST (and short-circuits) in every code path: the final
        // filter in ModuleRegistry::forSector() (App Store / superadmin lists),
        // Settings::isModuleEnabled() (runtime nav/routes), the install-time
        // ModuleStateService::guardSectorAllowsModule(), and AppStoreDetailPage.
        // `default_sectors => []` means the module belongs to no sector pivot, so
        // ModuleSectorSeeder never attaches it to any sector.
        'default_sectors' => [],
        'default_install' => false,
        'only_tenants' => ['ncda'],
        // Belt-and-suspenders only. `sector_exempt` gates runtime enablement
        // PURELY on per-tenant install state; it does NOT hide the module from
        // App Store lists nor restrict who may install it (that is `only_tenants`
        // above — the earlier comment that credited sector_exempt with hiding the
        // module from sibling tenants was WRONG). Because only_tenants
        // short-circuits before this flag in every path, it is inert for
        // availability_networks and kept only as defense-in-depth / documentation
        // of the reusable single-tenant install-state primitive.
        'sector_exempt' => true,
        // INTENTIONAL: null so unbilled tenants are not 403'd by the plan gate
        // (see memory project_plan_gate_unbilled).
        'plan_capability' => null,
        'requires' => [],
        'permissions' => [
            'availability.view',
            'availability.manage',
            'availability.moderate',
        ],
        'routes' => [
            'admin_prefix' => 'admin/availability',
        ],
        'version' => '1.0',
    ],

    // ── Content (product listings) ───────────────────────────────────
    'product_listings' => [
        'name' => 'Product Listings',
        'description' => 'Businesses publish products as social-style posts; admin-verified, with Call/WhatsApp and in-chat enquiry.',
        'icon' => 'shopping-bag',
        'color' => 'amber',
        'category' => 'Content',
        'default_sectors' => ['*'],
        'default_install' => false,
        // INTENTIONAL: null so unbilled tenants are not 403'd by the plan gate
        // (see memory project_plan_gate_unbilled).
        'plan_capability' => null,
        'requires' => ['business_directory'],
        'permissions' => [
            'product_listings.view',
            'product_listings.moderate',
            'product_listings.categories.manage',
            'product_listings.settings.manage',
        ],
        'routes' => [
            'admin_prefix' => 'admin/product-listings',
            'api_prefix' => 'api/v1/products',
        ],
        'version' => '1.0',
    ],

    // ── Content (activities) ─────────────────────────────────────────
    'activities' => [
        'name' => 'Activities',
        'description' => 'Portfolio of works/activities grouped in categories, shown publicly as "Our Works".',
        'icon' => 'photo',
        'color' => 'rose',
        'category' => 'Content',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => null,
        'requires' => [],
        'permissions' => [
            'activities.view',
            'activities.manage',
            'activities.categories.manage',
        ],
        'routes' => [
            'admin_prefix' => 'admin/activities',
        ],
        'version' => '1.0',
    ],

    // ── Commerce (price list) ────────────────────────────────────────
    'price_list' => [
        'name' => 'Price List',
        'description' => 'Wholesaler-to-retailer rate sheet with tier prices (stockist/distributor/wholesale/retail/MRP).',
        'icon' => 'tag',
        'color' => 'amber',
        'category' => 'Content',
        'default_sectors' => ['trade'],
        'default_install' => false,
        // INTENTIONAL: null so unbilled tenants are not 403'd by the plan gate
        // (see memory project_plan_gate_unbilled).
        'plan_capability' => null,
        'requires' => [],
        'permissions' => [
            'price_list.view',
            'price_list.manage',
            'price_list.categories.manage',
        ],
        'routes' => [
            'admin_prefix' => 'admin/price-list',
            'api_prefix' => 'api/v1/prices',
        ],
        'version' => '1.0',
    ],

    // ── People (healthcare) ──────────────────────────────────────────
    'professionals' => [
        'name' => 'Professionals',
        'description' => 'Licensed individual registry — pharmacists, doctors, nurses, lab techs.',
        'icon' => 'identification',
        'color' => 'emerald',
        'category' => 'People',
        'default_sectors' => ['healthcare'],
        // Specialty module: default_install=false so it is sector-gated like
        // every other non-foundational module. (Was true — that made it
        // surface for any tenant with no explicit row, even out-of-sector.)
        'default_install' => false,
        'plan_capability' => 'people',
        'permissions' => [
            'professionals.view',
            'professionals.manage',
            'professionals.approve',
        ],
        'routes' => [
            'admin_prefix' => 'admin/professionals',
            'api_prefix' => 'api/v1/professionals',
        ],
        'version' => '1.0',
    ],

    // ── Sub-Organizations ────────────────────────────────────────────
    'suborgs' => [
        'name' => 'Sub-Organizations',
        'description' => 'Branches / chapters under this organization, each with its own subdomain, CMS and admins.',
        'icon' => 'building-office-2',
        'color' => 'indigo',
        'category' => 'Governance',
        'default_sectors' => ['*'],
        'default_install' => false,
        'plan_capability' => null,
        'suborg_capable' => false,
        'permissions' => [
            'suborgs.view',
            'suborgs.manage',
        ],
        'routes' => [
            'admin_prefix' => 'admin/sub-orgs',
        ],
        'version' => '1.0',
    ],
];
