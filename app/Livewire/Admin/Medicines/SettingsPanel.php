<?php

namespace App\Livewire\Admin\Medicines;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\BusinessCategory;
use App\Models\NcdaBusinessCategory;
use App\Services\Medicines\MedicineCatalogSettings as S;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;

/**
 * Medicines → Settings (spec §7). One page, no sub-tabs, five sections:
 *
 *   1. Capability matrix        (business category × submit/claim-medicine/claim-company)
 *   2. Moderation               (queue vs publish instantly; company claims are always queued)
 *   3. Public visibility        (what anonymous visitors see)
 *   4. Communication matrix     (sender category × recipient category)
 *   5. Catalog defaults         (default price tiers, propose-company, generic-required)
 *
 * All reads/writes go through App\Services\Medicines\MedicineCatalogSettings —
 * this component owns no storage logic of its own.
 */
class SettingsPanel extends Component
{
    use InteractsWithToasts;

    /**
     * slug => display label, for the four fixed trade roles ONLY. Optional
     * admin-added categories and `others` are deliberately absent: the reader
     * denies them every capability and every message route (Appendix A.2), so a
     * row here would be a toggle that cannot do anything.
     */
    public array $categories = [];

    /**
     * Fixed trade-role slugs that do NOT exist as an active business category in
     * this tenant. Non-empty means the gates are dark: no business can carry
     * those roles, so every capability below denies regardless of what this page
     * shows. Rendered as a warning strip — a correct-looking matrix over a dead
     * feature is the failure mode this page is most likely to hide.
     *
     * @var list<string>
     */
    public array $missingTradeRoles = [];

    /**
     * Slugs the STORED settings grant but the reader refuses to honour — `others`,
     * a deleted/deactivated category, or a slug injected by tampering with the
     * public Livewire props. They are inert (the reader denies them), but this page
     * draws no row for a non-grantable slug, so without this strip the grant would
     * be invisible AND unremovable through the UI. Saving rewrites the row without
     * them.
     *
     * @var list<string>
     */
    public array $staleGrants = [];

    /** @var array<string, array<string, bool>> */
    public array $capabilities = [];

    /** @var array{brand_submissions: string, medicine_claims: array<string, string>} */
    public array $moderation = [
        'brand_submissions' => S::MODERATION_QUEUE,
        'medicine_claims' => [],
    ];

    /** @var array<string, bool> */
    public array $visibility = [];

    /** @var array<string, array<string, bool>> */
    public array $communication = [];

    /** @var array{default_price_tiers: list<string>, members_may_propose_companies: bool, require_generic_on_submission: bool} */
    public array $catalogDefaults = [
        'default_price_tiers' => [],
        'members_may_propose_companies' => true,
        'require_generic_on_submission' => true,
    ];

    public function mount(): void
    {
        $this->authorizeSettings();

        $this->categories = $this->resolveCategories();

        $stored = S::capabilities();
        $moderation = S::moderation();
        $communication = S::communication();

        foreach (array_keys($this->categories) as $slug) {
            foreach (S::capabilityKeys() as $cap) {
                $this->capabilities[$slug][$cap] = (bool) ($stored[$slug][$cap] ?? false);
            }

            $this->moderation['medicine_claims'][$slug] =
                $moderation[S::MOD_MEDICINE_CLAIMS][$slug] ?? S::MODERATION_QUEUE;

            foreach (array_keys($this->categories) as $recipient) {
                $this->communication[$slug][$recipient] = $slug === $recipient
                    ? false
                    : (bool) ($communication[$slug][$recipient] ?? false);
            }
        }

        $this->moderation['brand_submissions'] = $moderation[S::MOD_BRAND_SUBMISSIONS];
        $this->visibility = S::publicVisibility();
        $this->catalogDefaults = S::catalogDefaults();
        $this->staleGrants = S::nonGrantableStoredSlugs();
    }

    public function save(): void
    {
        // Re-checked on the action: Livewire state survives between requests, so
        // an admin whose permission is revoked mid-session must not be able to
        // write settings (same guard as FieldsConfig::save()).
        $this->authorizeSettings();

        // The matrix KEYS are as client-writable as the values: `$capabilities`,
        // `$communication` and `$moderation.medicine_claims` are public Livewire
        // props, so a settings admin can $wire.set an arbitrary slug — `others`, or
        // an invented one — and it would ride straight into the row. This page never
        // renders such a row, so the resulting grant would be INVISIBLE and could not
        // be revoked through the UI. mount() only ever builds keys from
        // $this->categories, so anything else is tampering: refuse the whole write.
        $this->assertMatrixKeysAreGrantable();

        $this->validate([
            'moderation.brand_submissions' => ['required', 'in:'.S::MODERATION_QUEUE.','.S::MODERATION_INSTANT],
            'moderation.medicine_claims.*' => ['required', 'in:'.S::MODERATION_QUEUE.','.S::MODERATION_INSTANT],
            'catalogDefaults.default_price_tiers' => ['array'],
            'catalogDefaults.default_price_tiers.*' => ['in:'.implode(',', S::PRICE_TIERS)],
        ]);

        // §5.6 — every setter accepts $updatedBy and none was ever given one, so
        // every medicine setting audited as NULL. These five rows are the catalog's
        // authorization state: who widened the capability matrix, and when, is
        // exactly what an audit needs to answer.
        $updatedBy = auth('admin')->id();

        S::saveCapabilities($this->capabilities, $updatedBy);
        S::saveModeration($this->moderation, $updatedBy);
        S::savePublicVisibility($this->visibility, $updatedBy);
        S::saveCommunication($this->communication, $updatedBy);
        S::saveCatalogDefaults($this->catalogDefaults, $updatedBy);

        // Re-read so the form shows exactly what the readers will now return
        // (e.g. MRP forced back into the default tier list). The save rewrites the
        // capability/communication rows from the rendered matrix only, so any stale
        // non-grantable grant that prompted the warning strip is gone now.
        $this->catalogDefaults = S::catalogDefaults();
        $this->staleGrants = S::nonGrantableStoredSlugs();

        $this->toastSuccess(__('Medicine catalog settings saved.'));
    }

    /**
     * Every key of every matrix must be a slug this page actually rendered — i.e.
     * one the reader would honour. Anything else arrived by tampering with a public
     * Livewire prop, so the write is refused outright rather than silently filtered:
     * a settings admin editing the form can never trip this, and an attacker gets
     * nothing.
     */
    private function assertMatrixKeysAreGrantable(): void
    {
        $slugs = [
            ...array_keys($this->capabilities),
            ...array_keys($this->communication),
            ...array_keys($this->moderation['medicine_claims'] ?? []),
        ];

        foreach ($this->communication as $recipients) {
            if (is_array($recipients)) {
                $slugs = [...$slugs, ...array_keys($recipients)];
            }
        }

        foreach ($slugs as $slug) {
            abort_unless(
                is_string($slug) && S::isGrantableCategory($slug),
                403,
                'Not a grantable business category.',
            );
        }
    }

    /** Restore every section to the spec's defaults (not persisted until Save). */
    public function resetToDefaults(): void
    {
        $this->authorizeSettings();

        $capDefaults = S::defaultCapabilities();
        $modDefaults = S::defaultModeration();
        $commDefaults = S::defaultCommunication();

        foreach (array_keys($this->categories) as $slug) {
            foreach (S::capabilityKeys() as $cap) {
                $this->capabilities[$slug][$cap] = (bool) ($capDefaults[$slug][$cap] ?? false);
            }

            $this->moderation['medicine_claims'][$slug] =
                $modDefaults[S::MOD_MEDICINE_CLAIMS][$slug] ?? S::MODERATION_QUEUE;

            foreach (array_keys($this->categories) as $recipient) {
                $this->communication[$slug][$recipient] = (bool) ($commDefaults[$slug][$recipient] ?? false);
            }
        }

        $this->moderation['brand_submissions'] = $modDefaults[S::MOD_BRAND_SUBMISSIONS];
        $this->visibility = S::defaultPublicVisibility();
        $this->catalogDefaults = S::defaultCatalogDefaults();
    }

    public function render(): View
    {
        return view('livewire.admin.medicines.settings-panel', [
            'capabilityKeys' => S::capabilityKeys(),
            'capabilityLabels' => [
                S::CAP_SUBMIT_MEDICINES => __('Submit medicines'),
                S::CAP_CLAIM_MEDICINES => __('Claim medicines'),
                S::CAP_CLAIM_COMPANY => __('Claim company'),
            ],
            'visibilityLabels' => [
                'generic_library' => __('Generic drug library'),
                'definitions' => __('Definitions / terminology page'),
                'brands' => __('Brands under each generic'),
                'companies' => __('Company pages'),
                'supplier_directory' => __('Supplier contact directory'),
                'supplier_phone_requires_login' => __('Hide supplier phone numbers until login'),
            ],
            'priceTiers' => S::PRICE_TIERS,
        ]);
    }

    /**
     * Rows of every matrix: the four fixed trade roles (§6.1) PLUS any optional
     * admin-added category — but never `others`.
     *
     * The spec mandates the optional rows ("plus admin-addable optional
     * categories", §6.1; "Rows = the 4 fixed business categories (+ any optional
     * ones)", §7.1) and the reader grants them (MedicineCatalogSettings::
     * isGrantableCategory()), so they belong here. `others` does NOT: it is the
     * orphan-reassignment fallback a listing lands in when its category is
     * deleted, and the reader hard-denies it — drawing a toggle for it would
     * promise a grant that is always refused.
     *
     * The four FIXED rows come from CONSTANTS, so this page looks perfectly healthy and
     * saves happily even when the trade-role categories do not exist in the
     * directory at all. That is a trap: a business's capability is resolved from
     * its category, so with no categories every gate denies everything while this
     * screen shows a tidy matrix. `$missingTradeRoles` records the gap so the view
     * can say so out loud (see the warning strip). NCDA runs a fork of the
     * directory, so both tables are consulted and the fork wins.
     *
     * @return array<string, string>
     */
    private function resolveCategories(): array
    {
        $labels = [
            S::CATEGORY_MANUFACTURER => __('Manufacturer'),
            S::CATEGORY_IMPORTER => __('Importer'),
            S::CATEGORY_WHOLESALER => __('Wholesaler / Supplier'),
            S::CATEGORY_RETAILER => __('Retailer'),
        ];

        $seeded = [];

        foreach ([NcdaBusinessCategory::class, BusinessCategory::class] as $model) {
            /** @var class-string<\Illuminate\Database\Eloquent\Model> $model */
            $table = (new $model)->getTable();

            if (! Schema::hasTable($table)) {
                continue;
            }

            $rows = $model::query()
                ->where('is_active', true)
                ->orderBy('name_en')
                ->get(['slug', 'name_en']);

            foreach ($rows as $row) {
                // Same gate the reader uses: everything is a row except `others`
                // (and a null/empty slug). An optional category the admin added
                // becomes a row and is grantable — that is the feature.
                if (! S::isGrantableCategory($row->slug)) {
                    continue;
                }

                $seeded[] = $row->slug;
                $labels[$row->slug] = (string) ($row->name_en ?: $row->slug);
            }
        }

        $this->missingTradeRoles = array_values(array_diff(S::fixedCategories(), $seeded));

        return $labels;
    }

    private function authorizeSettings(): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'medicines.settings'),
            403
        );
    }
}
