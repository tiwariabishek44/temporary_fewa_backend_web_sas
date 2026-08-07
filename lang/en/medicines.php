<?php

return [
    // Public medicine directory page title / breadcrumb label. Dotted key on
    // purpose: bare __('Medicines') collides with this medicines.php group and
    // returns the whole array (500) on a case-insensitive filesystem.
    'title' => 'Medicines',

    // Common
    'save' => 'Save',
    'back_to_list' => 'Back to list',
    'active' => 'Active',
    'edit' => 'Edit',
    'delete' => 'Delete',
    'cancel' => 'Cancel',
    'change' => 'Change',
    'yes' => 'Yes',
    'no' => 'No',
    'search_name' => 'Search name...',
    'view_all' => 'View all →',
    'choose' => '— Choose —',
    'none' => '— None —',
    'col_name' => 'Name',
    'col_active' => 'Active',
    'col_actions' => 'Actions',

    // Generic form
    'edit_generic' => 'Edit Generic',
    'new_generic' => 'New Generic',
    'name' => 'Name',
    'therapeutic_class' => 'Therapeutic Class',
    'therapeutic_search_placeholder' => 'Search therapeutic classes…',
    'therapeutic_browse' => 'Or pick from the list',
    'also_classified_under' => 'Also classified under',
    'pregnancy_category' => 'Pregnancy category',
    'clinical_details' => 'Clinical Details',
    'description' => 'Description',
    'adult_dose' => 'Adult Dose',
    'child_dose' => 'Child Dose',
    'renal_dose' => 'Renal Dose',
    'side_effects' => 'Side Effects',
    'precautions' => 'Precautions',
    'administration' => 'Administration',
    'mode_of_action' => 'Mode of Action',
    'indications' => 'Indications',
    'remove' => 'Remove',
    'add' => 'Add',
    'indication' => 'Indication',
    'contra_indication' => 'Contra-indication',
    'indication_search_placeholder' => 'Search indications…',
    'no_indications' => 'No indications available.',
    'no_indications_match' => 'No indications match your search.',
    'confirm_delete_generic' => 'Delete this generic?',

    // Medicine table
    'medicines' => 'Medicines',
    'new_medicine' => '+ New Medicine',
    'all_companies' => 'All companies',
    'all_generics' => 'All generics',
    'all_forms' => 'All forms',
    'all_units' => 'All units',
    'col_strength' => 'Strength',
    'col_company' => 'Company',
    'col_generic' => 'Generic',
    'col_form' => 'Form',
    'col_mrp' => 'MRP',
    'col_unit' => 'Unit',
    'no_medicines_found' => 'No medicines found.',
    'confirm_delete_medicine' => 'Delete this medicine?',
    'new_medicine_short' => 'New Medicine',
    'col_status' => 'Status',
    'status_incomplete' => 'Incomplete',
    'status_active' => 'Active',
    'status_inactive' => 'Inactive',

    // Quick-add modal
    'quick_add_title' => 'Add new medicine',
    'quick_add_hint' => 'Enter the name and company to start. You can fill in the rest on the next screen.',
    'company_search_placeholder' => 'Search company…',
    'no_companies_match' => 'No matching company.',
    'add_new_company' => 'Add new company',
    'new_company_name' => 'New company name',
    'create_company' => 'Create company',
    'create_and_continue' => 'Create & continue',
    'company_created' => 'Company created.',
    'draft_created' => 'Draft created — finish the details to publish.',

    // Medicine form
    'edit_medicine' => 'Edit Medicine',
    'new_medicine_heading' => 'New Medicine',
    'strength' => 'Strength',
    'strength_placeholder' => 'e.g. 500mg',
    'company' => 'Company',
    'generic' => 'Generic',
    'form' => 'Form',
    'pack_size' => 'Pack Size',
    'unit' => 'Unit',
    'units' => 'Units',
    'prices' => 'Prices',
    'per_unit' => 'per :unit',

    // Landing
    'medicines_module' => 'Medicines Module',
    'tab_medicines' => 'Medicines',
    'tab_generics' => 'Generics',
    'tab_companies' => 'Companies',
    'tab_classification' => 'Classification',
    'tab_lookups' => 'Lookups',
    'tab_import' => 'Import',
    'stat_medicines' => 'Medicines',
    'stat_generics' => 'Generics',
    'stat_companies' => 'Companies',
    'recently_updated' => 'Recently Updated Medicines',
    'col_updated' => 'Updated',
    'no_medicines_yet' => 'No medicines yet.',

    // Admin shell — App\Livewire\Admin\Medicines\MedicinesPage (spec §3.4).
    //
    // These are the LABELS only. The tab KEYS/slugs (`definitions`, `generics`,
    // `brands`, `settings`) are a separate namespace: they are public `$tab` /
    // `$subTab` values, are whitelisted by the `{tab?}` regex in
    // routes/tenant-web.php, and are aliased by MedicinesPage::LEGACY_TABS.
    // Renaming a key here renames nothing there, and vice versa.
    //
    // WHY DOTTED, NOT BARE: TABS used to carry bare labels ('Settings') and the
    // view rendered `{{ __($label) }}`. Laravel reads a key with no dot as a lang
    // GROUP name, so on a case-INSENSITIVE filesystem (macOS) __('Settings')
    // resolved group `Settings` → lang/en/settings.php and returned that whole
    // 16-element array → `htmlspecialchars(): Argument #1 ($string) must be of
    // type string, array given`. Linux never saw it, so the landmine sat latent.
    // Same trap already bit __('Services') vs lang/en/services.php, and is why
    // `title` above is dotted. NEVER label a tab with a bare capitalised word.
    //
    // Note also that `medicines.definitions` (further down) is an ARRAY — the
    // public glossary chrome — so the Definitions TAB must be `tabs.definitions`,
    // not `definitions`, or it re-creates the identical array-render crash.
    'tabs' => [
        'definitions' => 'Definitions',
        'generics' => 'Generics',
        'brands' => 'Brands',
        'settings' => 'Settings',
    ],

    // Row-2 sub-tabs, keyed <tab>_<subtab> so Generics → About and Brands →
    // About stay independently translatable.
    'sub_tabs' => [
        'generics_about' => 'About',
        'generics_generics' => 'Generics',
        'generics_classification' => 'Classification',
        'generics_indications' => 'Indications',
        'generics_pregnancy' => 'Pregnancy',
        'brands_about' => 'About',
        'brands_brands' => 'Brands',
        'brands_companies' => 'Companies',
        'brands_units' => 'Units & Tiers',
        'brands_submissions' => 'Submissions',
        'brands_claims' => 'Claims',
    ],

    // Shell chrome (medicines-page.blade.php).
    'new_company' => 'New Company',
    'new_indication' => 'New Indication',
    'create' => 'Create',
    'therapeutics' => 'Therapeutics',
    'coming_in_track' => 'Coming in track :track.',
    'not_available_yet' => 'Not available yet.',

    // Generic table
    'generics_heading' => 'Generics — Medicines',
    'new_generic_button' => '+ New Generic',
    'all_therapeutics' => 'All therapeutics',
    'col_therapeutic' => 'Therapeutic',
    'no_generics_found' => 'No generics found.',

    // Systemic table
    'systemics' => 'Systemics',
    'new_systemic' => '+ New Systemic',
    'col_parent' => 'Parent',
    'col_sort' => 'Sort',
    'no_systemics_found' => 'No systemics found.',
    'confirm_delete_systemic' => 'Delete this systemic?',

    // Pack size form
    'edit_pack_size' => 'Edit Pack Size',
    'new_pack_size' => 'New Pack Size',
    'label' => 'Label',
    'label_placeholder' => 'e.g. 10 tablets',
    'sort_order' => 'Sort Order',

    // Delete guards (referenced lookup still in use)
    'cannot_delete_in_use' => "Can't delete \":name\" — still in use by :count medicine.|Can't delete \":name\" — still in use by :count medicines.",
    'cannot_delete_in_use_generic' => "Can't delete \":name\" — it's still in use.",

    // Public glossary page — /medicines/definitions.
    //
    // This block is the page CHROME (Layer A — static strings). The TERM CONTENT
    // is Layer B: it lives in `definitions` as translatable JSON columns and is
    // edited by NCDA, NOT here. The glossary is the ONE bilingual exception in an
    // otherwise English-only catalog — see App\Models\Definition.
    //
    // Terms seed English-only from DIMS and fall back to English until NCDA
    // supplies the Nepali, so this chrome may well render in Nepali around
    // English term text. That is intended: a Nepali heading over an English
    // definition still teaches; a blank cell does not.
    'definitions' => [
        'nav_label' => 'Medicine Glossary',
        'page_title' => 'Medicine Glossary',
        'heading' => 'The words used to describe medicines',
        'subheading' => 'A plain-language guide to the 16 terms behind every medicine in this catalog — what each one means, one example, and a short walk through that example.',
        'on_this_page' => 'On this page',
        'ladder_heading' => 'The ladder, from top to bottom',
        'other_words_heading' => 'Other important words',
        'medical_details_heading' => 'The medical details each medicine carries',
        'closing_heading' => 'How the words relate to each other',
        'level' => 'Level :level',
        'example' => 'Example',
        'example_explained' => 'What that means',
        'expand_hint' => 'Select a term to read it',
        'empty_title' => 'The glossary is not available yet',
        'empty_body' => 'The terminology has not been imported for this site. Please check back shortly.',
    ],

    // Admin glossary editor — Medicines → Definitions (DefinitionTable).
    //
    // A SEPARATE block from `definitions` above on purpose: that one is the
    // PUBLIC page's chrome, this one is the admin editor's. Merging them would
    // put admin-only strings ("Deactivate", "Sort order") one typo away from
    // rendering on a page pharmacists read.
    //
    // Note there is no `delete` key here, and that is not an omission — the
    // editor has no delete affordance (deactivate replaces it). See
    // App\Livewire\Admin\Medicines\DefinitionTable.
    'definitions_admin' => [
        'heading' => 'Glossary',
        'intro' => 'The terms the public glossary teaches. English is seeded from DIMS; the Nepali is written here. A term with no Nepali falls back to English on the page — it never renders blank.',
        'add_term' => 'Add term',
        'edit_term' => 'Edit term',
        'new_term' => 'New term',
        'group' => 'Group',
        'group_ladder' => 'The ladder',
        'group_other_words' => 'Other words',
        'group_medical_details' => 'Medical details',
        'level' => 'Level',
        'level_hint' => 'The ladder’s depth, 1–5. Ignored for other groups.',
        'sort_order' => 'Sort order',
        'term' => 'Term',
        'name_en' => 'Term (English)',
        'name_ne' => 'Term (Nepali)',
        'explanation_en' => 'Explanation (English)',
        'explanation_ne' => 'Explanation (Nepali)',
        'example_en' => 'Example (English)',
        'example_ne' => 'Example (Nepali)',
        'example_explained_en' => 'Example explained (English)',
        'example_explained_ne' => 'Example explained (Nepali)',
        'english_required' => 'English is required — the public page falls back to it.',
        'nepali_optional' => 'Optional. Leave blank to fall back to English.',
        'status' => 'Status',
        'active' => 'Active',
        'inactive' => 'Hidden',
        'activate' => 'Show',
        'deactivate' => 'Hide',
        'translated' => 'Nepali',
        'untranslated' => 'English only',
        'move_up' => 'Move up',
        'move_down' => 'Move down',
        'edit' => 'Edit',
        'save' => 'Save term',
        'cancel' => 'Cancel',
        'saved' => 'Term saved.',
        'activated' => 'Term is now visible on the public glossary.',
        'deactivated' => 'Term is now hidden from the public glossary.',
        'empty' => 'No terms yet. Run the DIMS import, or add one by hand.',
        'hidden_note' => 'Hidden from the public glossary.',
    ],

    // ---------------------------------------------------------------------
    // Contributor API (me/medicines/*) — messages rendered by the mobile app.
    //
    // `capability_denied` is deliberately VAGUE, and must stay that way. The one
    // exception behind it covers "your role may not do this", "you have no
    // approved listing" and "this is not your brand"; a message that told the
    // three apart would hand back exactly the oracle the shared status code
    // exists to deny. See CapabilityDeniedException.
    // ---------------------------------------------------------------------
    'api' => [
        'capability_denied' => 'Your business is not permitted to do this.',
        'company_already_claimed' => 'Another business has already claimed this company.',
        'business_already_represents_company' => 'Your business already represents another company.',
        'claim_medicine_unavailable' => 'This medicine is not available to claim.',
    ],

    // ---------------------------------------------------------------------
    // Admin → Brands → Submissions (the moderation queue) and → Claims.
    // ---------------------------------------------------------------------
    'submissions' => [
        'heading' => 'Pending submissions',
        'intro' => 'Member-contributed brands and company identity claims awaiting review.',
        'tab_brands' => 'Brands',
        'tab_company_claims' => 'Company claims',
        'col_brand' => 'Brand',
        'col_company' => 'Company',
        'col_generic' => 'Generic',
        'col_business' => 'Submitted by',
        'col_submitted' => 'Submitted',
        'col_actions' => 'Actions',
        'col_claimed_company' => 'Claims to be',
        'approve' => 'Approve',
        'reject' => 'Reject',
        'reject_reason' => 'Reason for rejection',
        'reject_reason_placeholder' => 'Tell the member what to fix.',
        'reject_confirm' => 'Reject',
        'cancel' => 'Cancel',
        'empty_brands' => 'No brands are waiting for review.',
        'empty_company_claims' => 'No company claims are waiting for review.',
        'brand_approved' => 'Brand published.',
        'brand_rejected' => 'Brand rejected.',
        'claim_approved' => 'Company claim approved.',
        'claim_rejected' => 'Company claim rejected.',
        'unknown_business' => 'Unknown business',
    ],

    'claims' => [
        'heading' => 'Medicine claims',
        'intro' => 'Businesses that have declared they supply a brand.',
        'col_medicine' => 'Medicine',
        'col_business' => 'Business',
        'col_price' => 'Own price',
        'col_available' => 'In stock',
        'col_status' => 'Status',
        'col_actions' => 'Actions',
        'filter_status' => 'All statuses',
        'search_placeholder' => 'Search medicine or business...',
        'status_pending' => 'Pending',
        'status_approved' => 'Approved',
        'status_rejected' => 'Rejected',
        'status_revoked' => 'Revoked',
        'approve' => 'Approve',
        'reject' => 'Reject',
        'revoke' => 'Revoke',
        'revoke_reason' => 'Reason for revoking (optional)',
        'revoke_confirm' => 'Revoke',
        'reject_reason' => 'Reason for rejection',
        'reject_confirm' => 'Reject',
        'cancel' => 'Cancel',
        'empty' => 'No claims yet.',
        'approved' => 'Claim approved.',
        'rejected' => 'Claim rejected.',
        'revoked' => 'Claim revoked.',
        'no_price' => '—',
        'unknown_business' => 'Unknown business',
    ],

    // ── Public catalog (Wave 3, spec §9 + §7.3) ──────────────────────────────
    // Every key here is DOTTED under `public.`, never a bare capitalized
    // __('Search'): on a case-insensitive filesystem that resolves to a lang
    // GROUP file and returns the whole ARRAY, which blade fatals on inside
    // htmlspecialchars(). It has cost this repo two outages.
    'public' => [
        // The middleware's refusal message (403 on the API). Deliberately says
        // nothing about WHY — an anonymous visitor learns only that this is not
        // for them, never whether the row exists.
        'not_available' => 'This part of the medicine catalog is not publicly available.',

        'library_title' => 'Medicine library',
        'library_intro' => 'Search generic drugs by name, body system, or therapeutic class.',
        'glossary_link' => 'What do these words mean? →',
        'search' => 'Search',
        'search_generic_placeholder' => 'Generic name…',
        'system' => 'System',
        'all_systems' => 'All systems',
        'therapeutic_class' => 'Therapeutic class',
        'all_classes' => 'All classes',
        'clear' => 'Clear',
        'no_generics' => 'No generic drugs found.',
        'pregnancy_badge' => 'Pregnancy :code',
        // trans_choice — a brand count of exactly 1 must not read "1 brands".
        'brand_count' => '{1} :count brand|[2,*] :count brands',
        'available_as' => 'Available as',
        'brands_not_public' => 'Brand listings are not publicly available.',
        'no_company_medicines' => 'No medicines listed for this company.',

        // Suppliers page
        'who_stocks_this' => 'Who stocks this?',
        'suppliers' => 'Suppliers',
        'suppliers_title' => 'Suppliers of :name',
        'no_suppliers' => 'No supplier has listed this medicine yet.',
        'contact_supplier' => 'Contact supplier',
        'rs' => 'Rs',
        // Shown when supplier_phone_requires_login withholds the numbers. Says
        // "log in", NOT "no contact on file" — the numbers exist; the visitor is
        // simply not being given them. Conflating the two is the exact mislabel
        // Appendix B decision #4 exists to prevent.
        'contacts_require_login' => 'Log in to see supplier phone numbers.',
    ],
];
