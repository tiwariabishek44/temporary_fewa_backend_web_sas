<?php

declare(strict_types=1);

namespace App\Livewire\Superadmin\Tenants;

use App\Models\Domain;
use App\Models\Tenant;
use App\Services\Domains\DomainVerificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Superadmin custom-domain workflow for a single tenant.
 *
 * Replaces the old "Add Domain" CRUD page. Walks the operator through a single
 * state machine — Link → Verify DNS → Auto TLS → Active (Redirect Live) — using
 * the existing DomainVerificationService and ops-side tls-watch.sh pipeline.
 *
 * Stages (derived from the Domain row, no extra column needed):
 *   0  not_linked      no custom domain attached yet
 *   1  pending_dns     row exists, is_verified = false
 *   2  provisioning    is_verified = true, ssl_status != 'active'
 *   3  active          is_verified = true, ssl_status = 'active'
 *
 * Only ONE custom domain per tenant is allowed in this UX. The platform
 * subdomain (e.g. "acme.fewaoms.com") is shown read-only — it is created at
 * tenant provisioning and never edited from here.
 */
class DomainsPane extends Component
{
    public Tenant $tenant;

    public string $newDomain = '';

    public function mount(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function rules(): array
    {
        return [
            // Bare FQDN; must contain a dot, lowercased, unique across all tenants.
            'newDomain' => [
                'required',
                'string',
                'max:255',
                'regex:/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.(?!-)[a-z0-9-]{1,63}(?<!-))+$/',
                Rule::unique('central.domains', 'domain'),
            ],
        ];
    }

    public function linkCustomDomain(DomainVerificationService $verifier): void
    {
        $this->newDomain = strtolower(trim($this->newDomain));
        $this->validate();

        // Guard: refuse if a custom domain is already linked. Operator must
        // unlink it first — keeps the state machine single-track and avoids
        // ambiguous "which one is canonical" decisions.
        if ($this->currentCustomDomain() !== null) {
            session()->flash('domain-error', 'This tenant already has a custom domain linked. Unlink it before linking another.');

            return;
        }

        $domain = Domain::create([
            'tenant_id' => $this->tenant->id,
            'domain' => $this->newDomain,
            'is_primary' => true,         // single custom domain = the canonical
            'is_verified' => false,
            'ssl_status' => 'pending',
        ]);

        // Generate the verification token up front so DNS instructions render
        // immediately on the next view pass.
        $verifier->ensureToken($domain);

        // If any *other* domain row was previously is_primary (e.g. the
        // subdomain via a legacy seeder), demote it. Canonical redirect only
        // fires when a verified+ssl-active custom domain is is_primary.
        Domain::where('tenant_id', $this->tenant->id)
            ->where('id', '!=', $domain->id)
            ->update(['is_primary' => false]);

        $this->newDomain = '';
        session()->flash('domain-message', 'Linked. Publish the DNS record below at your registrar, then click Verify DNS.');
    }

    public function verifyDns(DomainVerificationService $verifier): void
    {
        $domain = $this->currentCustomDomain();
        if ($domain === null) {
            return; // Stale UI; render will re-show the not-linked state.
        }

        if ($verifier->verify($domain)) {
            session()->flash('domain-message', 'DNS verified. HTTPS certificate is being issued — this usually completes within a few minutes.');
        } else {
            session()->flash('domain-error', 'DNS records not found yet. DNS changes can take 5–30 minutes to propagate; try again shortly.');
        }
    }

    public function refreshStatus(): void
    {
        // Render re-queries; just nudge Livewire to redraw with fresh data.
        $this->tenant->refresh();
    }

    public function unlinkCustomDomain(): void
    {
        $domain = $this->currentCustomDomain();
        if ($domain === null) {
            return;
        }

        $domain->delete();
        session()->flash('domain-message', 'Custom domain unlinked. Visitors will land on the platform subdomain again.');
    }

    /**
     * The single custom-domain row for this tenant, or null. A custom domain
     * is any Domain whose value contains a "." (FQDN); bare subdomain labels
     * stored as just "acme" never count.
     */
    private function currentCustomDomain(): ?Domain
    {
        return Domain::query()
            ->where('tenant_id', $this->tenant->id)
            ->where('domain', 'like', '%.%')
            ->orderByDesc('is_primary')
            ->orderByDesc('id')
            ->first();
    }

    public function render(DomainVerificationService $verifier): View
    {
        $custom = $this->currentCustomDomain();

        // Compute the workflow stage from row state (see class docblock).
        $stage = match (true) {
            $custom === null => 'not_linked',
            ! $custom->is_verified => 'pending_dns',
            $custom->ssl_status !== 'active' => 'provisioning',
            default => 'active',
        };

        $dnsInstructions = null;
        if ($custom !== null && $stage !== 'active') {
            $dnsInstructions = [
                'a_target' => (string) config('custom_domain.server_ip', ''),
                'txt_host' => $verifier->txtRecordHost($custom),
                'txt_value' => $verifier->txtRecordValue($custom),
            ];
        }

        return view('livewire.superadmin.tenants.domains-pane', [
            'customDomain' => $custom,
            'stage' => $stage,
            'platformHost' => $this->tenant->slug.'.'.config('app.domain', 'fewaoms.com'),
            'dnsInstructions' => $dnsInstructions,
        ]);
    }
}
