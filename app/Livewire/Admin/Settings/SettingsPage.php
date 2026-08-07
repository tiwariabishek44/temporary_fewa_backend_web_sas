<?php

namespace App\Livewire\Admin\Settings;

use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\Response;

class SettingsPage extends Component
{
    // 'renewal-anchor' was rendered by the tab strip and by the blade's render
    // arms but was missing here, so setTab('renewal-anchor') silently no-op'd —
    // the tab was unclickable. Listing it makes the strip entry work and keeps
    // the render()-time normalisation below from resetting a legitimate tab.
    private const ALLOWED_TABS = ['general', 'theme', 'mail', 'integrations', 'membership', 'registration-fields', 'security', 'configuration', 'guest-access', 'location', 'chat', 'business-directory', 'business-directory-fields', 'visibility', 'date-calendar', 'renewal-anchor', 'payment'];

    private const DEFAULT_TAB = 'general';

    /**
     * Tabs that belong to an optional MODULE → the module key gating them.
     *
     * Why this exists: the route (`/admin/settings/{tab?}` in
     * routes/tenant-web.php) is gated on `admin.permission:settings.manage`
     * ONLY — it carries no `module:` middleware — and while the Blade tab STRIP
     * hides these entries when the module is off, the RENDER arms in
     * settings-page.blade.php were never module-guarded. An admin of a tenant
     * without the module could therefore still reach the module's settings UI by
     * typing the URL (`/admin/settings/business-directory`). That is the leak
     * NCDA hits the moment the legacy `business_directory` module is uninstalled:
     * hidden tab, live page. `chat` had exactly the same hole.
     *
     * Enforcing it here — once, in the component — rather than per blade branch
     * covers every entry path (full-page mount, `#[Url]` query-string hydration,
     * and the `setTab()` action), and a future module tab only costs one line.
     *
     * @var array<string, string>
     */
    private const TAB_MODULES = [
        'chat' => 'chats',
        'business-directory' => 'business_directory',
        'business-directory-fields' => 'business_directory',
    ];

    #[Url(as: 'tab')]
    public string $activeTab = self::DEFAULT_TAB;

    public function mount(?string $tab = null): void
    {
        // Unknown or omitted tab keeps the historical behaviour: quietly fall
        // back to the default tab (the route regex still allows a couple of tab
        // names this component never had, e.g. `documents`).
        if ($tab === null || ! in_array($tab, self::ALLOWED_TABS, true)) {
            return;
        }

        // An explicit request for a REAL tab whose module this tenant does not
        // have is a 404 — the same answer the `module:` middleware gives for
        // every other surface of a disabled module.
        abort_unless($this->tabIsAvailable($tab), Response::HTTP_NOT_FOUND);

        $this->activeTab = $tab;
    }

    public function setTab(string $tab): void
    {
        if ($this->tabIsAvailable($tab)) {
            $this->activeTab = $tab;
        }
    }

    public function render(): View
    {
        // Last line of defence, re-checked on EVERY render: `#[Url]` hydrates
        // $activeTab straight from the query string, and a Livewire update
        // payload carries the previous value — neither path goes through mount()
        // or setTab(). Normalising here is what guarantees the blade's render
        // arms can never fire for a module this tenant does not have.
        if (! $this->tabIsAvailable($this->activeTab)) {
            $this->activeTab = self::DEFAULT_TAB;
        }

        return view('livewire.admin.settings.settings-page')
            ->layout('layouts.dashboard', [
                'title' => __('settings.page.heading'),
            ]);
    }

    /**
     * A tab is available when it is known AND — if it belongs to a module — that
     * module is enabled for the current tenant.
     */
    private function tabIsAvailable(string $tab): bool
    {
        if (! in_array($tab, self::ALLOWED_TABS, true)) {
            return false;
        }

        $module = self::TAB_MODULES[$tab] ?? null;

        return $module === null || Settings::isModuleEnabled($module);
    }
}
