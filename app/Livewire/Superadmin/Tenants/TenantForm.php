<?php

namespace App\Livewire\Superadmin\Tenants;

use App\Jobs\ProvisionTenantJob;
use App\Models\Plan;
use App\Models\SduiLayout;
use App\Models\Sector;
use App\Models\SeedTemplate;
use App\Models\Tenant;
use App\Support\Modules\ModuleRegistry;
use App\Support\SubOrgs\ReservedLabelGuard;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;

class TenantForm extends Component
{
    public ?string $tenantId = null;

    public string $name = '';

    public string $slug = '';

    public string $admin_name = '';

    public string $admin_email = '';

    public string $admin_username = '';

    public string $admin_password = '';

    public string $status = 'active';

    public ?int $sector_id = null;

    public ?int $plan_id = null;

    public ?int $seed_template_id = null;

    /**
     * The SDUI layout this tenant's app renders — chosen here, at creation.
     *
     * Null means "let provisioning derive it from the sector", which is what
     * always happened before: the layout was never chosen, only guessed, and it
     * was editable afterwards on a separate tab. An explicit choice now wins over
     * the sector default (see ProvisionTenantJob::stepAssignSduiLayout, which
     * used to overwrite it).
     *
     * Only published layouts can be assigned. A draft cannot reach an app.
     */
    public ?string $sdui_layout_key = null;

    public bool $editing = false;

    public function mount(?string $tenant = null, ?string $mode = null): void
    {
        if ($tenant) {
            $model = Tenant::findOrFail($tenant);
            $this->tenantId = $model->id;
            $this->name = $model->name;
            $this->slug = $model->slug;
            $this->admin_name = $model->admin_name ?? '';
            $this->admin_email = $model->admin_email ?? '';
            $this->status = $model->status;
            $this->sector_id = $model->sector_id;
            $this->editing = true;
        } elseif ($mode === 'edit') {
            // explicit edit mode without tenant — tested error path
            $this->editing = true;
        }
    }

    public function updatedName(string $value): void
    {
        if (! $this->editing) {
            $this->slug = Str::slug($value);
        }
    }

    public function rules(): array
    {
        $slugRule = $this->editing
            ? Rule::unique('central.tenants', 'slug')->ignore($this->tenantId)
            : Rule::unique('central.tenants', 'slug');

        $idRule = $this->editing
            ? Rule::unique('central.tenants', 'id')->ignore($this->tenantId)
            : Rule::unique('central.tenants', 'id');

        return [
            'name' => ['required', 'string', 'max:255'],
            // Phase E review fix I-2 (root cause): the slug becomes the
            // primary subdomain and, via SubOrgObserver::created(), is
            // interpolated verbatim into every nested sub-org host
            // (<suborg>.<slug>.<domain>) — it MUST be a valid lowercase DNS
            // label. `alpha_dash:ascii` previously allowed uppercase and `_`,
            // either of which produces a host the wildcard-TLS provisioner
            // (deploy/custom-domain/provision-suborg-wildcard-tls.sh, whose
            // own tenant-slug regex is exactly this pattern) rejects forever.
            // save() also lowercases the slug before validating (parity with
            // SubOrgForm::save()); this regex is the second line of defense
            // that rejects characters lowercasing alone can't fix.
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', $slugRule, $idRule, $this->reservedLabelRule()],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'max:255'],
            'admin_username' => $this->editing
                ? ['nullable', 'string']
                : ['nullable', 'string', 'min:3', 'max:50', 'alpha_dash'],
            'admin_password' => $this->editing
                ? ['nullable', 'string']
                : ['nullable', 'string', 'min:8', 'max:255'],
            'status' => ['required', Rule::in(['active', 'suspended', 'trial', 'pending_deletion', 'provisioning'])],
            'sector_id' => ['required', 'exists:central.sectors,id'],
            'plan_id' => ['nullable', 'exists:central.plans,id'],
            'seed_template_id' => ['nullable', 'integer', Rule::exists('central.seed_templates', 'id')],
            // Nullable = "derive from the sector". A draft layout is not assignable.
            'sdui_layout_key' => [
                'nullable',
                'string',
                Rule::exists('central.sdui_layouts', 'key')->where('status', 'published'),
            ],
        ];
    }

    /**
     * Sub-Orgs Phase D task D6 (docs/superpowers/plans/2026-07-06-suborgs-
     * phaseD-nested-host.md §3.3): a new tenant slug must never collide with
     * a live sub-org's first label (would make stancl's leftmost-label
     * fallback matcher ambiguous — the cross-tenant fallback-boot hazard in
     * plan §3.1) or with a reserved central host label (`app`/`admin`/
     * `superadmin`), which closes a pre-existing gap (no reserved-word check
     * existed here before Phase D).
     */
    private function reservedLabelRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (in_array(Str::lower($value), ReservedLabelGuard::RESERVED_WORDS, true)) {
                $fail('That slug is reserved for a central host and cannot be used.');

                return;
            }

            if (ReservedLabelGuard::tenantSlugCollidesWithSuborg($value)) {
                $fail('That slug is already in use as a sub-organization subdomain and cannot be reused for a tenant.');
            }
        };
    }

    public function save(): mixed
    {
        // Subdomain labels are case-insensitive, so normalize BEFORE
        // validating (uniqueness + the DNS-label regex above) — mirrors
        // SubOrgForm::save() (Phase E review fix I-2): otherwise 'ACME'/
        // 'Acme-Org' would sail past a naive case check and land in the DB
        // uppercase, corrupting every nested sub-org host built from it.
        $this->slug = strtolower(trim($this->slug));

        $this->validate();

        if ($this->editing) {
            return $this->updateTenant();
        }

        return $this->createTenant();
    }

    protected function createTenant(): mixed
    {
        // Create tenant record — this triggers the TenancyServiceProvider event pipeline
        // (CreateDatabase -> MigrateDatabase -> SeedDatabase). Status is `provisioning`
        // until ProvisionTenantJob completes and flips it to `active` / `trial`.
        $tenant = Tenant::create([
            'id' => $this->slug,
            'name' => $this->name,
            'slug' => $this->slug,
            'sector_id' => $this->sector_id,
            'status' => 'provisioning',
            'admin_email' => $this->admin_email,
            'admin_name' => $this->admin_name,
            'settings' => [],
            'data' => ['created_by' => auth('superadmin')->id()],
        ]);

        // Record the explicit layout choice before provisioning runs, so
        // stepAssignSduiLayout honours it instead of the sector default.
        if ($this->sdui_layout_key !== null && $this->sdui_layout_key !== '') {
            $settings = $tenant->platform_settings ?? [];
            data_set($settings, 'sdui.layout_key', $this->sdui_layout_key);
            $tenant->forceFill(['platform_settings' => $settings])->save();
        }

        // Create the primary subdomain
        $tenant->domains()->create([
            'domain' => $this->slug,
            'is_primary' => true,
            'is_verified' => true,
            'ssl_status' => 'pending',
        ]);

        // Hash the operator-supplied password BEFORE dispatch so plaintext
        // never lands in the queue payload (the queue table lives in central DB).
        $passwordHash = $this->admin_password !== ''
            ? Hash::make($this->admin_password)
            : null;

        $username = $this->admin_username !== '' ? $this->admin_username : null;

        // Dispatch provisioning job (seeds + creates admin user + installs modules)
        ProvisionTenantJob::dispatch(
            $tenant->id,
            $this->plan_id,
            auth('superadmin')->id(),
            $this->seed_template_id,
            $passwordHash,
            $username,
        );

        session()->flash('message', "Tenant '{$this->name}' created and provisioning started.");

        return $this->redirect(route('superadmin.tenants.provisioning', $tenant), navigate: false);
    }

    protected function updateTenant(): mixed
    {
        $tenant = Tenant::findOrFail($this->tenantId);

        $tenant->update([
            'name' => $this->name,
            'slug' => $this->slug,
            'sector_id' => $this->sector_id,
            'admin_email' => $this->admin_email,
            'admin_name' => $this->admin_name,
            'status' => $this->status,
        ]);

        session()->flash('message', "Tenant '{$this->name}' updated successfully.");

        return $this->redirect(route('superadmin.tenants.index'), navigate: false);
    }

    /**
     * Compute a preview of which modules will be pre-installed and which will be
     * locked behind the chosen plan when this tenant is provisioned.
     *
     * Only called from render() for the not-yet-created path (`! $this->editing
     * && $this->sector_id`), i.e. a tenant that doesn't exist yet — it can't be
     * `ncda` (or any other `only_tenants`-allowlisted slug) since that tenant
     * already exists. So the tenant-slug overlay on `forSector()` is
     * deliberately omitted here (default `null`); tenant-locked modules like
     * `ncda_business_directory` correctly never appear in this creation-time
     * preview.
     *
     * @return array{installed: array<int, string>, locked: array<int, string>, sector_key: string}
     */
    private function buildPreview(): array
    {
        $sector = $this->sector_id ? Sector::find($this->sector_id) : null;
        $sectorKey = $sector?->key ?? 'generic';

        $modules = ModuleRegistry::forSector($sectorKey);

        $plan = $this->plan_id ? Plan::find($this->plan_id) : null;
        $allowed = $plan?->included_modules;
        $allowedSet = is_array($allowed) ? array_values(array_filter($allowed, 'is_string')) : null;

        $installed = [];
        $locked = [];

        foreach ($modules as $module) {
            $override = $sector
                ? DB::connection('central')->table('module_sector')
                    ->where('module_key', $module->key)
                    ->where('sector_id', $sector->id)
                    ->value('override_default_install')
                : null;
            $shouldInstall = $override ?? $module->defaultInstall;

            $isAllowedByPlan = $allowedSet === null || in_array($module->key, $allowedSet, true);

            if (! $isAllowedByPlan) {
                $locked[] = $module->name;

                continue;
            }

            if ($shouldInstall) {
                $installed[] = $module->name;
            }
        }

        return [
            'installed' => $installed,
            'locked' => $locked,
            'sector_key' => $sectorKey,
        ];
    }

    public function render(): View
    {
        $preview = (! $this->editing && $this->sector_id)
            ? $this->buildPreview()
            : null;

        return view('livewire.superadmin.tenants.tenant-form', [
            // Only published layouts are assignable — a draft cannot reach an app.
            'sduiLayouts' => SduiLayout::on('central')
                ->where('status', 'published')
                ->orderBy('name')
                ->get(['key', 'name']),
            'sectors' => Sector::where('is_active', true)->orderBy('sort_order')->get(),
            'plans' => Plan::where('is_active', true)->orderBy('sort_order')->get(),
            'availableTemplates' => SeedTemplate::on('central')
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get(['id', 'name', 'is_default']),
            'preview' => $preview,
        ])->layout('layouts.superadmin-dashboard', [
            'title' => $this->editing ? 'Edit Tenant' : 'Create Tenant',
        ]);
    }
}
