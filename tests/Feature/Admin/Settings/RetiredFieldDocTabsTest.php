<?php

namespace Tests\Feature\Admin\Settings;

use App\Livewire\Admin\Settings\SettingsPage;
use App\Models\AdminUser;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

/**
 * Verifies that the tenant-admin Settings page still does NOT expose the
 * `documents` tab (retired on 2026-06-12 and moved to superadmin).
 *
 * NOTE: the sibling `registration-fields` tab was retired in the same commit
 * but has since been RESTORED to tenant admin (full parity — see
 * RegistrationFieldManagementTest + the 2026-07-22 restore spec), so its
 * retirement assertions were removed from this guard. Only `documents` stays
 * retired here.
 *
 * Fallback behaviour: when an unknown/retired tab is requested via `mount()`
 * the component stays on the default tab ('general') because the ALLOWED_TABS
 * guard silently ignores invalid values. setTab() behaves identically.
 */
class RetiredFieldDocTabsTest extends TestCase
{
    use RefreshTwoDatabases;

    private function admin(): AdminUser
    {
        return AdminUser::factory()->create(['is_active' => true]);
    }

    // -----------------------------------------------------------------------
    // Fallback: the retired `documents` slug is ignored — default tab loads
    // -----------------------------------------------------------------------

    public function test_documents_tab_is_not_allowed_on_mount(): void
    {
        $admin = $this->admin();

        Livewire::actingAs($admin, 'admin')
            ->test(SettingsPage::class, ['tab' => 'documents'])
            ->assertSet('activeTab', 'general');
    }

    public function test_documents_tab_is_not_allowed_via_set_tab(): void
    {
        $admin = $this->admin();

        Livewire::actingAs($admin, 'admin')
            ->test(SettingsPage::class)
            ->call('setTab', 'documents')
            ->assertSet('activeTab', 'general');
    }

    // -----------------------------------------------------------------------
    // Rendered HTML: the documents tab button should not appear
    // -----------------------------------------------------------------------

    public function test_rendered_page_does_not_contain_documents_tab_button(): void
    {
        $admin = $this->admin();

        $html = Livewire::actingAs($admin, 'admin')
            ->test(SettingsPage::class)
            ->html();

        // The button calls setTab('documents') — assert it is absent
        $this->assertStringNotContainsString("setTab('documents')", $html);
    }
}
