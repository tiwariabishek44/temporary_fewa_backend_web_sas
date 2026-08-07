<?php

namespace App\Livewire\Admin\IdCards;

use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * ID Cards — the tenant-admin surface.
 *
 * TWO tabs only: the Generator and the Generated-cards gallery. The old "Design"
 * tab is GONE: ID-card design is assigned centrally by the platform superadmin
 * (App\Livewire\Superadmin\Tenants\TenantIdCard), and the migration
 * 2026_07_12_000002_revoke_id_cards_design_from_tenant_roles revokes
 * `id_cards.design` from every tenant role — so the tab it gated was dead weight.
 *
 * The page is therefore gated on `id_cards.generate` ALONE (it used to also let
 * `id_cards.design` in, a permission no tenant admin holds any more).
 */
class IdCardsPage extends Component
{
    /** The only tabs this page has. `design` is retired — see the class docblock. */
    public const TABS = ['generate', 'issued'];

    public const DEFAULT_TAB = 'generate';

    #[Url(except: self::DEFAULT_TAB)]
    public string $tab = self::DEFAULT_TAB;

    public function mount(?string $tab = null): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'id_cards.generate'),
            403
        );

        // Entry point 1 — the ROUTE param (`/admin/id-cards/{tab?}`).
        if ($tab !== null && in_array($tab, self::TABS, true)) {
            $this->tab = $tab;
        }

        // Entry point 2 — the #[Url] QUERY STRING (`?tab=design`). Livewire's
        // SupportAttributes hook writes the query-string value onto $this->tab
        // BEFORE this mount() runs (LivewireServiceProvider registers
        // SupportQueryString/SupportAttributes ahead of SupportLifecycleHooks),
        // so a retired tab can arrive here without ever passing through the
        // route-param branch above.
        //
        // Clamping AFTER both therefore covers BOTH doors: a legacy
        // `/admin/id-cards/design` or `?tab=design` link lands on the generator
        // instead of blank-rendering an @if chain that matches nothing.
        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = self::DEFAULT_TAB;
        }
    }

    public function switchTab(string $tab): void
    {
        if (in_array($tab, self::TABS, true)) {
            $this->tab = $tab;
        }
    }

    public function render(): View
    {
        return view('livewire.admin.id-cards.id-cards-page')
            ->layout('layouts.dashboard', [
                'title' => __('ID Cards'),
            ]);
    }
}
