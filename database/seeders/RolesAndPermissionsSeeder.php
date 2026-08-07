<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            ['name' => 'admin.dashboard.view', 'display_name' => 'View admin dashboard', 'group' => 'admin'],
            ['name' => 'membership.requests.view', 'display_name' => 'View membership requests', 'group' => 'membership'],
            ['name' => 'membership.requests.review', 'display_name' => 'Review membership requests', 'group' => 'membership'],
            ['name' => 'membership.documents.review', 'display_name' => 'Review membership documents', 'group' => 'membership'],
            ['name' => 'documents.review', 'display_name' => 'Review documents', 'group' => 'documents'],
            ['name' => 'documents.type.manage', 'display_name' => 'Manage document types', 'group' => 'documents'],
            ['name' => 'membership.members.manage', 'display_name' => 'Manage members', 'group' => 'membership'],
            ['name' => 'membership.types.manage', 'display_name' => 'Manage membership types', 'group' => 'membership'],
            ['name' => 'membership.plan.manage', 'display_name' => 'Manage membership plans', 'group' => 'membership'],
            ['name' => 'membership.term.activate', 'display_name' => 'Activate membership terms', 'group' => 'membership'],
            ['name' => 'membership.suspend', 'display_name' => 'Suspend members', 'group' => 'membership'],
            ['name' => 'membership.unsuspend', 'display_name' => 'Unsuspend members', 'group' => 'membership'],
            ['name' => 'membership.renewals.view', 'display_name' => 'View membership renewals', 'group' => 'membership'],
            ['name' => 'reports.financial.view', 'display_name' => 'View financial reports', 'group' => 'reports'],
            ['name' => 'reports.financial.export', 'display_name' => 'Export financial reports', 'group' => 'reports'],
            ['name' => 'reports.membership.view', 'display_name' => 'View membership reports', 'group' => 'reports'],
            ['name' => 'reports.membership.export', 'display_name' => 'Export membership reports', 'group' => 'reports'],
            ['name' => 'reports.location.view', 'display_name' => 'View location analytics', 'group' => 'reports'],
            ['name' => 'settings.manage', 'display_name' => 'Manage all settings', 'group' => 'settings'],
            ['name' => 'settings.terminology.manage', 'display_name' => 'Manage terminology overrides', 'group' => 'settings'],
            ['name' => 'rbac.manage', 'display_name' => 'Manage roles and permissions', 'group' => 'admin'],
            ['name' => 'invoices.view', 'display_name' => 'View invoices', 'group' => 'finance'],
            ['name' => 'invoices.manage', 'display_name' => 'Manage invoices', 'group' => 'finance'],
            ['name' => 'invoice.issue', 'display_name' => 'Issue invoices', 'group' => 'finance'],
            ['name' => 'payments.review', 'display_name' => 'Review payments', 'group' => 'finance'],
            ['name' => 'payment.verify', 'display_name' => 'Verify payments', 'group' => 'finance'],
            ['name' => 'payments.methods.manage', 'display_name' => 'Manage payment methods', 'group' => 'payments'],
            ['name' => 'banners.manage', 'display_name' => 'Manage banners', 'group' => 'content'],
            ['name' => 'board.manage', 'display_name' => 'Manage board members and vision pages', 'group' => 'content'],
            ['name' => 'board.publish', 'display_name' => 'Publish board content', 'group' => 'content'],
            ['name' => 'founders.manage', 'display_name' => 'Manage founding members', 'group' => 'content'],
            ['name' => 'founders.publish', 'display_name' => 'Publish founding members', 'group' => 'content'],
            ['name' => 'media.manage', 'display_name' => 'Manage media albums', 'group' => 'content'],
            ['name' => 'media.publish', 'display_name' => 'Publish media albums', 'group' => 'content'],
            ['name' => 'media.upload', 'display_name' => 'Upload media assets', 'group' => 'content'],
            ['name' => 'cms.about.manage', 'display_name' => 'Manage About page content', 'group' => 'content'],
            ['name' => 'cms.home.manage', 'display_name' => 'Manage Home page content', 'group' => 'content'],
            ['name' => 'cms.news.manage', 'display_name' => 'Manage news articles', 'group' => 'content'],
            ['name' => 'cms.news.publish', 'display_name' => 'Publish news articles', 'group' => 'content'],
            ['name' => 'cms.press_releases.manage', 'display_name' => 'Manage press releases', 'group' => 'content'],
            ['name' => 'cms.press_releases.publish', 'display_name' => 'Publish press releases', 'group' => 'content'],
            ['name' => 'cms.notices.manage', 'display_name' => 'Manage notices', 'group' => 'content'],
            ['name' => 'cms.notices.publish', 'display_name' => 'Publish notices', 'group' => 'content'],
            ['name' => 'cms.app-slider.manage', 'display_name' => 'Manage app slider', 'group' => 'content'],
            ['name' => 'cms.associates.manage', 'display_name' => 'Manage associates and associate types', 'group' => 'content'],
            ['name' => 'cms.privacy.manage', 'display_name' => 'Manage Privacy Policy page', 'group' => 'content'],
            ['name' => 'cms.terms.manage', 'display_name' => 'Manage Terms & Conditions page', 'group' => 'content'],
            ['name' => 'cms.contact.manage', 'display_name' => 'Manage Contact page content', 'group' => 'content'],
            ['name' => 'cms.contact.messages.view', 'display_name' => 'View contact messages', 'group' => 'content'],
            ['name' => 'cms.removal-requests.view', 'display_name' => 'View account/data removal requests', 'group' => 'content'],
            ['name' => 'cms.removal-requests.manage', 'display_name' => 'Action account/data removal requests', 'group' => 'content'],
            ['name' => 'downloads.manage', 'display_name' => 'Manage downloads', 'group' => 'content'],
            ['name' => 'cms.events.manage', 'display_name' => 'Manage events', 'group' => 'content'],
            ['name' => 'cms.events.publish', 'display_name' => 'Publish events', 'group' => 'content'],
            ['name' => 'messaging.sms.manage', 'display_name' => 'Manage bulk SMS messaging', 'group' => 'messaging'],
            ['name' => 'certificates.design', 'display_name' => 'Design certificate templates', 'group' => 'certificates'],
            ['name' => 'certificates.generate', 'display_name' => 'Generate certificates', 'group' => 'certificates'],
            ['name' => 'support.tickets.manage', 'display_name' => 'Manage support tickets', 'group' => 'support'],
            ['name' => 'mailbox.access', 'display_name' => 'Access mailbox', 'group' => 'mailbox'],
            ['name' => 'mailbox.send', 'display_name' => 'Send emails via mailbox', 'group' => 'mailbox'],
            ['name' => 'mailbox.contacts.manage', 'display_name' => 'Manage mailbox contacts', 'group' => 'mailbox'],
            ['name' => 'fundraiser.campaigns.manage', 'display_name' => 'Manage fundraiser campaigns', 'group' => 'fundraiser'],
            ['name' => 'fundraiser.campaigns.publish', 'display_name' => 'Publish fundraiser campaigns', 'group' => 'fundraiser'],
            ['name' => 'fundraiser.donations.view', 'display_name' => 'View fundraiser donations', 'group' => 'fundraiser'],
            ['name' => 'fundraiser.payments.review', 'display_name' => 'Review fundraiser payments', 'group' => 'fundraiser'],
            ['name' => 'fundraiser.reports.view', 'display_name' => 'View fundraiser reports', 'group' => 'fundraiser'],
            ['name' => 'fundraiser.reports.export', 'display_name' => 'Export fundraiser reports', 'group' => 'fundraiser'],
            ['name' => 'fundraiser.settings.manage', 'display_name' => 'Manage fundraiser settings', 'group' => 'fundraiser'],
            ['name' => 'chats.manage', 'display_name' => 'Manage chats', 'group' => 'chats'],
            ['name' => 'chats.settings', 'display_name' => 'Manage chat settings', 'group' => 'chats'],
            ['name' => 'id_cards.design', 'display_name' => 'Design ID card templates', 'group' => 'id_cards'],
            ['name' => 'id_cards.generate', 'display_name' => 'Generate ID cards', 'group' => 'id_cards'],
            ['name' => 'training.manage', 'display_name' => 'Manage training programs and enrollments', 'group' => 'training'],

            // Emergency Contacts module
            ['name' => 'emergency_contacts.view', 'display_name' => 'View emergency contacts', 'group' => 'emergency_contacts'],
            ['name' => 'emergency_contacts.create', 'display_name' => 'Create emergency contacts', 'group' => 'emergency_contacts'],
            ['name' => 'emergency_contacts.update', 'display_name' => 'Update emergency contacts', 'group' => 'emergency_contacts'],
            ['name' => 'emergency_contacts.delete', 'display_name' => 'Delete emergency contacts', 'group' => 'emergency_contacts'],
            ['name' => 'emergency_contacts.reorder', 'display_name' => 'Reorder emergency contacts', 'group' => 'emergency_contacts'],

            // Legal Documents module
            ['name' => 'legal.view', 'display_name' => 'View legal documents', 'group' => 'legal'],
            ['name' => 'legal.manage', 'display_name' => 'Manage legal documents and categories', 'group' => 'legal'],
            ['name' => 'legal.publish', 'display_name' => 'Publish legal documents', 'group' => 'legal'],

            // Community Alerts module
            ['name' => 'alerts.view', 'display_name' => 'View community alerts', 'group' => 'alerts'],
            ['name' => 'alerts.publish', 'display_name' => 'Publish community alerts', 'group' => 'alerts'],
            ['name' => 'alerts.moderate', 'display_name' => 'Moderate community alerts', 'group' => 'alerts'],
            ['name' => 'alerts.settings.manage', 'display_name' => 'Manage alerts settings', 'group' => 'alerts'],

            // Chat moderation
            ['name' => 'chats.moderate', 'display_name' => 'Moderate chat messages and join requests', 'group' => 'chats'],
            ['name' => 'chats.suspend', 'display_name' => 'Suspend users from chats', 'group' => 'chats'],

            // Business Directory module
            ['name' => 'business_directory.view', 'display_name' => 'View business directory', 'group' => 'business_directory'],
            ['name' => 'business_directory.moderate', 'display_name' => 'Moderate business listings', 'group' => 'business_directory'],
            ['name' => 'business_directory.fields.manage', 'display_name' => 'Manage business directory custom fields', 'group' => 'business_directory'],
            ['name' => 'business_directory.settings.manage', 'display_name' => 'Manage business directory settings', 'group' => 'business_directory'],
            ['name' => 'business_directory.categories.view', 'display_name' => 'View business categories', 'group' => 'business_directory'],
            ['name' => 'business_directory.categories.manage', 'display_name' => 'Manage business categories', 'group' => 'business_directory'],

            // NCDA Business Directory module (tenant-exclusive fork)
            ['name' => 'ncda_business_directory.view', 'display_name' => 'View NCDA business directory', 'group' => 'ncda_business_directory'],
            ['name' => 'ncda_business_directory.moderate', 'display_name' => 'Moderate NCDA business listings', 'group' => 'ncda_business_directory'],
            ['name' => 'ncda_business_directory.fields.manage', 'display_name' => 'Manage NCDA business directory custom fields', 'group' => 'ncda_business_directory'],
            ['name' => 'ncda_business_directory.settings.manage', 'display_name' => 'Manage NCDA business directory settings', 'group' => 'ncda_business_directory'],
            ['name' => 'ncda_business_directory.categories.view', 'display_name' => 'View NCDA business categories', 'group' => 'ncda_business_directory'],
            ['name' => 'ncda_business_directory.categories.manage', 'display_name' => 'Manage NCDA business categories', 'group' => 'ncda_business_directory'],

            // Ad Banner module
            ['name' => 'ad_banner.view', 'display_name' => 'View ad banners', 'group' => 'ad_banner'],
            ['name' => 'ad_banner.manage', 'display_name' => 'Create, edit, and delete ad banners', 'group' => 'ad_banner'],

            // Loans module
            ['name' => 'loans.view', 'display_name' => 'View loans', 'group' => 'loans'],
            ['name' => 'loans.create', 'display_name' => 'Create loans', 'group' => 'loans'],
            ['name' => 'loans.update', 'display_name' => 'Update loans', 'group' => 'loans'],
            ['name' => 'loans.record_payment', 'display_name' => 'Record loan repayments', 'group' => 'loans'],
            ['name' => 'loans.delete', 'display_name' => 'Delete loans', 'group' => 'loans'],
            ['name' => 'loans.view_reports', 'display_name' => 'View loan reports', 'group' => 'loans'],
            ['name' => 'loans.settings.manage', 'display_name' => 'Manage loan settings', 'group' => 'loans'],

            // Recall reporting module
            ['name' => 'recall.notices.manage', 'display_name' => 'Manage recall notices', 'group' => 'recall'],
            ['name' => 'recall.notices.view', 'display_name' => 'View recall notices', 'group' => 'recall'],
            ['name' => 'recall.reports.view', 'display_name' => 'View recall reports', 'group' => 'recall'],
            ['name' => 'setting.visibility.edit', 'display_name' => 'Edit visibility settings', 'group' => 'settings'],

            // Professionals module
            ['name' => 'professionals.view', 'display_name' => 'View professionals', 'group' => 'professionals'],
            ['name' => 'professionals.manage', 'display_name' => 'Manage professionals', 'group' => 'professionals'],
            ['name' => 'professionals.approve', 'display_name' => 'Approve professionals', 'group' => 'professionals'],

            // Saving Schemes module
            ['name' => 'saving_schemes.view', 'display_name' => 'View saving schemes', 'group' => 'saving_schemes'],
            ['name' => 'saving_schemes.create', 'display_name' => 'Create saving schemes', 'group' => 'saving_schemes'],
            ['name' => 'saving_schemes.update', 'display_name' => 'Update saving schemes', 'group' => 'saving_schemes'],
            ['name' => 'saving_schemes.delete', 'display_name' => 'Delete saving schemes', 'group' => 'saving_schemes'],

            // Form Generator module
            ['name' => 'form_generator.view', 'display_name' => 'View forms', 'group' => 'form_generator'],
            ['name' => 'form_generator.create', 'display_name' => 'Create forms', 'group' => 'form_generator'],
            ['name' => 'form_generator.update', 'display_name' => 'Update forms', 'group' => 'form_generator'],
            ['name' => 'form_generator.delete', 'display_name' => 'Delete forms', 'group' => 'form_generator'],
            ['name' => 'form_generator.publish', 'display_name' => 'Publish or close forms', 'group' => 'form_generator'],
            ['name' => 'form_generator.submissions.view', 'display_name' => 'View form submissions', 'group' => 'form_generator'],
            ['name' => 'form_generator.submissions.export', 'display_name' => 'Export form submissions', 'group' => 'form_generator'],

            // Member Types module
            ['name' => 'member_types.view',           'display_name' => 'View member types',          'group' => 'member_types'],
            ['name' => 'member_types.manage_entries',  'display_name' => 'Manage member type entries', 'group' => 'member_types'],
            ['name' => 'member_types.publish',         'display_name' => 'Publish member types',       'group' => 'member_types'],

            // Activities module
            ['name' => 'activities.view',               'display_name' => 'View activities',              'group' => 'activities'],
            ['name' => 'activities.manage',             'display_name' => 'Manage activities',            'group' => 'activities'],
            ['name' => 'activities.categories.manage',  'display_name' => 'Manage activity categories',   'group' => 'activities'],

            // Price List module
            ['name' => 'price_list.view',               'display_name' => 'View price list',              'group' => 'price_list'],
            ['name' => 'price_list.manage',             'display_name' => 'Manage price list items',      'group' => 'price_list'],
            ['name' => 'price_list.categories.manage',  'display_name' => 'Manage price list categories', 'group' => 'price_list'],
        ];

        foreach ($permissions as $permissionData) {
            Permission::query()->updateOrCreate(
                ['name' => $permissionData['name']],
                [
                    'display_name' => $permissionData['display_name'],
                    'group' => $permissionData['group'],
                ]
            );
        }

        $allPermissionIds = Permission::query()->pluck('id', 'name');

        // Permissions kept DEFINED (superadmin assignment flow / rendering
        // already-issued cards still reference them) but NOT granted to any
        // tenant admin role — including the tenant "superadmin" owner role.
        // id_cards.design moved to the platform superadmin surface, so tenant
        // admins can view but never edit their assigned ID-card design.
        $tenantRevokedPermissions = ['id_cards.design'];

        $tenantSuperadminPermissions = $allPermissionIds
            ->except($tenantRevokedPermissions)
            ->keys()
            ->all();

        $roles = [
            'superadmin' => [
                'display_name' => 'Super Admin',
                'permissions' => $tenantSuperadminPermissions,
            ],
            'membership_officer' => [
                'display_name' => 'Membership Officer',
                'permissions' => [
                    'admin.dashboard.view',
                    'membership.requests.view',
                    'membership.requests.review',
                    'membership.documents.review',
                    'documents.review',
                    'membership.members.manage',
                    'membership.types.manage',
                    'membership.plan.manage',
                    'membership.term.activate',
                    'membership.suspend',
                    'membership.unsuspend',
                    'membership.renewals.view',
                    'invoices.view',
                    'invoice.issue',
                    'payments.review',
                    'payment.verify',
                    'messaging.sms.manage',
                    'reports.membership.view',
                    'reports.membership.export',
                    'reports.financial.view',
                    'reports.financial.export',
                    'certificates.design',
                    'certificates.generate',
                    'support.tickets.manage',
                    'mailbox.access',
                    'mailbox.send',
                    'mailbox.contacts.manage',
                    'chats.manage',
                    // id_cards.design intentionally NOT granted: ID-card design
                    // is assigned centrally by the platform superadmin. Tenant
                    // admins keep id_cards.generate to issue member cards.
                    'id_cards.generate',
                    'training.manage',
                ],
            ],
            'settings_manager' => [
                'display_name' => 'Settings Manager',
                'permissions' => [
                    'admin.dashboard.view',
                    'settings.manage',
                    'settings.terminology.manage',
                    'documents.type.manage',
                ],
            ],
            'board_editor' => [
                'display_name' => 'Board Editor',
                'permissions' => [
                    'admin.dashboard.view',
                    'board.manage',
                    'board.publish',
                    'founders.manage',
                    'founders.publish',
                    'banners.manage',
                    'downloads.manage',
                    'media.manage',
                    'media.publish',
                    'media.upload',
                    'cms.about.manage',
                    'cms.home.manage',
                    'cms.app-slider.manage',
                    'cms.associates.manage',
                    'cms.news.manage',
                    'cms.news.publish',
                    'cms.notices.manage',
                    'cms.notices.publish',
                    'cms.privacy.manage',
                    'cms.terms.manage',
                    'cms.contact.manage',
                    'cms.contact.messages.view',
                    'cms.removal-requests.view',
                    'cms.removal-requests.manage',
                    'cms.events.manage',
                    'cms.events.publish',
                    // Member types replace the legacy board/founding members managed above.
                    'member_types.view',
                    'member_types.manage_entries',
                    'member_types.publish',
                ],
            ],
            'fundraiser_manager' => [
                'display_name' => 'Fundraiser Manager',
                'permissions' => [
                    'admin.dashboard.view',
                    'fundraiser.campaigns.manage',
                    'fundraiser.campaigns.publish',
                    'fundraiser.donations.view',
                    'fundraiser.payments.review',
                    'fundraiser.reports.view',
                    'fundraiser.reports.export',
                    'fundraiser.settings.manage',
                ],
            ],
            'media_editor' => [
                'display_name' => 'Media Editor',
                // Ensure media editors retain CRUD access for albums (guards the /admin/media/albums routes).
                'permissions' => [
                    'admin.dashboard.view',
                    'media.manage',
                    'media.publish',
                    'media.upload',
                ],
            ],
        ];

        foreach ($roles as $name => $roleData) {
            $role = Role::query()->updateOrCreate(
                ['name' => $name],
                ['display_name' => $roleData['display_name']]
            );

            $permissionIds = collect($roleData['permissions'])
                ->map(fn (string $permissionName) => $allPermissionIds->get($permissionName))
                ->filter()
                ->all();

            if ($name === 'superadmin') {
                // Every permission EXCEPT the tenant-revoked ones (id_cards.design).
                $permissionIds = $allPermissionIds
                    ->except($tenantRevokedPermissions)
                    ->values()
                    ->all();
            }

            $role->permissions()->sync($permissionIds);
        }
    }
}
