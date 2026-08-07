<?php

namespace App\Livewire\Admin\SubOrgs;

use App\Exceptions\SubOrgLimitExceededException;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\SubOrg;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use App\Support\SubOrgs\ReservedLabelGuard;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Task 11 (Sub-Organizations P0): create/edit form for a master tenant's
 * sub-organizations. Registered directly on `/admin/sub-orgs/create` and
 * `/admin/sub-orgs/{subOrgId}/edit` (mirrors RemittanceEntryForm/ActivityForm
 * — an int route param resolved manually in mount(), not implicit model
 * binding, matching every other direct-route Livewire form in this app).
 *
 * Master-only: gated at the route by `module:suborgs` + `admin.permission:
 * suborgs.manage`, and again here (defense in depth, mirrors every other
 * admin Livewire component) plus `isMasterAdmin()` so a suborg-scoped admin
 * can never manage sub-organizations even if a permission row is misassigned.
 */
class SubOrgForm extends Component
{
    use InteractsWithToasts;

    /**
     * Subdomain labels that would collide with a real route/host segment or
     * with the parent tenant's own slug. Checked against the parent tenant's
     * slug dynamically in isReservedSlug() since that value isn't static.
     */
    private const RESERVED_SLUGS = ['app', 'admin', 'superadmin'];

    #[Locked]
    public ?int $subOrgId = null;

    public string $slug = '';

    public string $name_en = '';

    public ?string $name_ne = null;

    // Layer B/C (dynamic i18n): the third language slot, only rendered +
    // validated when 'ko' is active in the registry. Persists into the
    // canonical `name` JSON column (surfaced via the `name_ko` generated
    // column). KO is always optional.
    public ?string $name_ko = null;

    public bool $koActive = false;

    public string $status = SubOrg::STATUS_ACTIVE;

    public function mount(?int $subOrgId = null): void
    {
        $this->guardMasterOnly();

        if ($subOrgId !== null) {
            $subOrg = SubOrg::query()->withoutGlobalScopes()->find($subOrgId);
            if ($subOrg === null) {
                abort(404);
            }

            $this->subOrgId = $subOrg->id;
            $this->slug = $subOrg->slug;
            $this->name_en = $subOrg->name_en;
            $this->name_ne = $subOrg->name_ne;
            $this->name_ko = $subOrg->name_ko;
            $this->status = $subOrg->status;
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $rules = [
            'slug' => ['required', 'alpha_dash:ascii', 'max:63', Rule::unique('sub_orgs', 'slug')->ignore($this->subOrgId)],
            'name_en' => ['required', 'string', 'max:255'],
            'name_ne' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in([SubOrg::STATUS_ACTIVE, SubOrg::STATUS_SUSPENDED])],
        ];

        // KO is always optional; rules exist only when the language is active.
        if ($this->koActive) {
            $rules['name_ko'] = ['nullable', 'string', 'max:255'];
        }

        return $rules;
    }

    public function save(): void
    {
        $this->guardMasterOnly();

        // Subdomain labels are case-insensitive, so normalize BEFORE validating
        // (uniqueness) and BEFORE the reserved-slug check below — otherwise
        // 'Admin'/'ACME' bypass both the reserved-word list and the parent
        // tenant's own slug, since alpha_dash allows mixed case.
        $this->slug = strtolower(trim($this->slug));

        $validated = $this->validate();

        if ($this->isReservedSlug($validated['slug'])) {
            $this->addError('slug', __('suborgs.reserved_slug'));

            return;
        }

        // Layer B (dynamic i18n): write the canonical `name` JSON map instead of
        // the (now read-only generated) `_en`/`_ne`/`_ko` columns. When KO is
        // inactive, preserve any stored KO value so toggling the language off
        // never wipes it.
        $nameKo = $this->koActive
            ? ($validated['name_ko'] ?? null)
            : ($this->subOrgId !== null
                ? (SubOrg::query()->withoutGlobalScopes()->find($this->subOrgId)?->translations('name')['ko'] ?? null)
                : null);

        $attributes = collect($validated)->except(['name_en', 'name_ne', 'name_ko'])->all();
        $attributes['name'] = ['en' => $validated['name_en'], 'ne' => $validated['name_ne'] ?: null, 'ko' => $nameKo ?: null];

        try {
            SubOrg::query()->updateOrCreate(
                ['id' => $this->subOrgId],
                $attributes + ($this->subOrgId === null ? ['created_by' => auth('admin')->id()] : [])
            );
        } catch (SubOrgLimitExceededException $e) {
            // Friendly inline error instead of a 500 — the tenant's
            // max_suborgs cap (Task 4) was reached (SubOrgObserver, Task 10).
            $this->addError('slug', $e->getMessage());

            return;
        }

        $this->toastSuccess($this->subOrgId ? __('suborgs.updated') : __('suborgs.created'));

        $this->redirectRoute('admin.sub-orgs.index', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.admin.sub-orgs.sub-org-form')
            ->layout('layouts.dashboard', [
                'title' => $this->subOrgId ? __('suborgs.edit_title') : __('suborgs.create_title'),
            ]);
    }

    /**
     * Sub-Orgs Phase D task D7 (docs/superpowers/plans/2026-07-06-suborgs-
     * phaseD-nested-host.md §3.3): folds in `ReservedLabelGuard::
     * suborgSlugCollidesWithTenant()` (D5) so a sub-org slug can never
     * collide with ANY top-level tenant's slug — not just the parent
     * tenant's own slug, which the local RESERVED_SLUGS/parent-slug check
     * below already covered pre-Phase-D and is kept for backward-compat. The
     * guard also duplicates the reserved-central-word check, which is
     * harmless (short-circuits the same as the local list).
     */
    private function isReservedSlug(string $slug): bool
    {
        $parentSlug = tenant()?->slug;
        $reserved = array_merge(self::RESERVED_SLUGS, array_filter([$parentSlug !== null ? strtolower($parentSlug) : null]));

        return in_array(strtolower($slug), $reserved, true)
            || ReservedLabelGuard::suborgSlugCollidesWithTenant($slug);
    }

    private function guardMasterOnly(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'suborgs.manage'), 403);
        abort_unless((bool) auth('admin')->user()?->isMasterAdmin(), 403);
    }
}
