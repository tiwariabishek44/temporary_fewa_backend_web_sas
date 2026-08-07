<?php

namespace App\Livewire\Superadmin\Domains;

use App\Models\Domain;
use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

class DomainForm extends Component
{
    public ?int $domainId = null;

    public string $tenant_id = '';

    public string $domain = '';

    public bool $is_primary = false;

    public bool $is_verified = false;

    public string $is_subdomain = 'yes'; // 'yes' or 'no' (custom domain)

    public bool $editing = false;

    public function mount(?int $domain = null, ?string $tenant_id = null): void
    {
        if ($domain) {
            $model = Domain::findOrFail($domain);
            $this->domainId = $model->id;
            $this->tenant_id = (string) $model->tenant_id;
            $this->domain = $model->domain;
            $this->is_primary = $model->is_primary;
            $this->is_verified = $model->is_verified;
            $this->editing = true;
        } elseif ($tenant_id) {
            $this->tenant_id = $tenant_id;
        }
    }

    public function rules(): array
    {
        $domainUnique = $this->editing
            ? Rule::unique('central.domains', 'domain')->ignore($this->domainId)
            : Rule::unique('central.domains', 'domain');

        return [
            'tenant_id' => ['required', 'exists:central.tenants,id'],
            'domain' => ['required', 'string', 'max:255', $domainUnique],
            'is_primary' => ['boolean'],
            'is_verified' => ['boolean'],
        ];
    }

    public function save(): mixed
    {
        $this->validate();

        $isSubdomain = $this->is_subdomain === 'yes';

        if ($this->editing) {
            $domain = Domain::findOrFail($this->domainId);
            $domain->update([
                'domain' => $this->domain,
                'is_primary' => $this->is_primary,
                'is_verified' => $isSubdomain ? true : $this->is_verified,
            ]);
            session()->flash('message', "Domain '{$this->domain}' updated.");
        } else {
            // If marking as primary, unset other primaries for this tenant
            if ($this->is_primary) {
                Domain::where('tenant_id', $this->tenant_id)->update(['is_primary' => false]);
            }

            Domain::create([
                'tenant_id' => $this->tenant_id,
                'domain' => $this->domain,
                'is_primary' => $this->is_primary,
                'is_verified' => $isSubdomain, // Subdomains auto-verified
                'ssl_status' => $isSubdomain ? 'active' : 'pending',
            ]);
            session()->flash('message', "Domain '{$this->domain}' added.");
        }

        return $this->redirect(route('superadmin.domains.index'), navigate: false);
    }

    public function render(): View
    {
        return view('livewire.superadmin.domains.domain-form', [
            'tenants' => Tenant::orderBy('name')->get(['id', 'name', 'slug']),
        ])->layout('layouts.superadmin-dashboard', [
            'title' => $this->editing ? 'Edit Domain' : 'Add Domain',
        ]);
    }
}
