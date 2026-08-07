<?php

namespace App\Livewire\Admin\MembershipTypes;

use App\Livewire\Concerns\AutoAssignsOrderIndex;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

class TypeForm extends Component
{
    use AutoAssignsOrderIndex;
    use InteractsWithToasts;

    public ?MembershipType $membershipType = null;

    public string $codeNumeric = '';

    public string $nameEn = '';

    public ?string $nameNe = null;

    public float $defaultRenewalCharge = 0.0;

    public ?float $registrationFee = null;

    public ?string $descriptionEn = null;

    public ?string $descriptionNe = null;

    // Layer B (dynamic i18n): KO slot for name/description, rendered/validated
    // only when 'ko' is an ACTIVE registry language (Settings::supportedLocales()).
    // Persists into the canonical `name`/`description` JSON columns and surfaces
    // via the `*_ko` generated columns.
    public ?string $nameKo = null;

    public ?string $descriptionKo = null;

    public bool $koActive = false;

    public int $orderIndex = 100;

    public bool $isActive = true;

    public bool $isLifetime = false;

    public string $paymentMode = 'paid';

    public bool $autoApprove = false;

    public bool $autoRenewFree = true;

    public function mount(?MembershipType $membershipType = null): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'membership.types.manage'), 403);

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);

        // Livewire resolves `?MembershipType` via the IoC container, yielding a
        // fresh empty model (not null) on the create route. Use `exists` to
        // distinguish edit mode.
        if (! $membershipType?->exists) {
            return;
        }

        $this->membershipType = $membershipType;

        $this->codeNumeric = $membershipType->code_numeric ?? '';
        $this->nameEn = $membershipType->name_en ?? '';
        $this->nameNe = $membershipType->name_ne;
        $this->nameKo = $membershipType->name_ko;
        $this->defaultRenewalCharge = (float) ($membershipType->default_renewal_charge ?? 0);
        $this->registrationFee = $membershipType->registration_fee !== null
            ? (float) $membershipType->registration_fee
            : null;
        $this->descriptionEn = $membershipType->description_en;
        $this->descriptionNe = $membershipType->description_ne;
        $this->descriptionKo = $membershipType->description_ko;
        $this->orderIndex = (int) ($membershipType->order_index ?? 100);
        $this->isActive = (bool) ($membershipType->is_active ?? true);
        $this->isLifetime = (bool) ($membershipType->is_lifetime ?? false);
        $this->paymentMode = $membershipType->payment_mode ?? 'paid';
        $this->autoApprove = (bool) ($membershipType->auto_approve ?? false);
        $this->autoRenewFree = (bool) ($membershipType->auto_renew_free ?? true);
    }

    public function save(): mixed
    {
        // Several fields render conditionally in the view, so their wire-modeled
        // properties only bind when their control is actually shown. Validating or
        // persisting them unconditionally lets a hidden field carry a stale,
        // default, or attacker-set value into the DB: the always-visible
        // updatedIsLifetime() hook zeroes the fee props, and a directly-set public
        // Livewire property can flip any of them, so save() then silently
        // overwrites stored data. Gate each field's validation AND write behind the
        // exact condition the blade uses to render it, so a hidden control never
        // writes over the stored value.
        //
        //   payment mode / registration fee / default renewal charge
        //       → @if ($paymentsModuleEnabled)
        //   auto-renew free
        //       → @if ($paymentsModuleEnabled && paymentMode in [free, mixed])
        $paymentsEnabled = Settings::isModuleEnabled('payments');
        $autoRenewFreeVisible = $paymentsEnabled && in_array($this->paymentMode, ['free', 'mixed'], true);

        $rules = [
            'codeNumeric' => [
                'required',
                'string',
                'size:2',
                'regex:/^[0-9]{2}$/',
                Rule::unique('membership_types', 'code_numeric')->ignore($this->membershipType?->id),
            ],
            'nameEn' => ['required', 'string', 'max:120'],
            'nameNe' => ['nullable', 'string', 'max:120'],
            'descriptionEn' => ['nullable', 'string', 'max:1000'],
            'descriptionNe' => ['nullable', 'string', 'max:1000'],

            'isActive' => ['boolean'],
            'isLifetime' => ['boolean'],
            'autoApprove' => ['boolean'],
        ];

        if ($paymentsEnabled) {
            $rules['defaultRenewalCharge'] = ['required', 'numeric', 'min:0'];
            $rules['registrationFee'] = ['nullable', 'numeric', 'min:0'];
            $rules['paymentMode'] = ['required', Rule::in(['free', 'paid', 'mixed'])];
        }

        if ($autoRenewFreeVisible) {
            $rules['autoRenewFree'] = ['boolean'];
        }

        // KO is always optional (only en is required); rules exist only when the
        // language is active so an inactive KO input can never fail validation.
        if ($this->koActive) {
            $rules['nameKo'] = ['nullable', 'string', 'max:120'];
            $rules['descriptionKo'] = ['nullable', 'string', 'max:1000'];
        }

        $validated = $this->validate($rules);

        // When KO is inactive, preserve any existing KO value so toggling KO off
        // never wipes translated content.
        $nameKo = $this->koActive ? ($validated['nameKo'] ?? null) : ($this->membershipType?->translations('name')['ko'] ?? null);
        $descriptionKo = $this->koActive ? ($validated['descriptionKo'] ?? null) : ($this->membershipType?->translations('description')['ko'] ?? null);

        $attributes = [
            'code_numeric' => $validated['codeNumeric'],
            // Layer B (dynamic i18n): write the canonical `name`/`description`
            // JSON base columns; `*_en`/`*_ne`/`*_ko` are STORED generated.
            'name' => ['en' => $validated['nameEn'], 'ne' => $validated['nameNe'], 'ko' => $nameKo],
            'description' => ['en' => $validated['descriptionEn'], 'ne' => $validated['descriptionNe'], 'ko' => $descriptionKo],
            'order_index' => $this->membershipType?->order_index ?? $this->nextOrderIndex(MembershipType::class),
            'is_active' => (bool) $validated['isActive'],
            'is_lifetime' => (bool) $validated['isLifetime'],
            'auto_approve' => (bool) $validated['autoApprove'],
        ];

        // Persist each conditionally-rendered field only when its control is
        // shown; otherwise leave the stored value untouched. On create the omitted
        // columns fall back to their DB defaults (payment_mode 'paid',
        // registration_fee null, default_renewal_charge 0, auto_renew_free true).
        if ($paymentsEnabled) {
            $attributes['default_renewal_charge'] = $validated['defaultRenewalCharge'];
            $attributes['registration_fee'] = $validated['registrationFee'];
            $attributes['payment_mode'] = $validated['paymentMode'];
        }

        if ($autoRenewFreeVisible) {
            $attributes['auto_renew_free'] = (bool) $validated['autoRenewFree'];
        }

        /** @var MembershipType $type */
        $type = MembershipType::query()->updateOrCreate(
            ['id' => $this->membershipType?->id],
            $attributes,
        );

        $this->syncLifetimeFlags($type);

        // Toast + flash together — see the note in UserCreate::save(): a toast
        // dispatched alongside a `navigate: true` redirect is appended to the
        // outgoing body and destroyed by the body swap, so the flash rendered
        // by the membership page is what the admin actually sees.
        $this->toastSuccess(__('membership.admin.types.saved'));
        session()->flash('status', __('membership.admin.types.saved'));

        return $this->redirect(route('admin.membership.index', ['tab' => 'types']), navigate: true);
    }

    private function syncLifetimeFlags(MembershipType $type): void
    {
        Membership::query()
            ->where('membership_type_id', $type->id)
            ->chunkById(50, function ($memberships) use ($type): void {
                foreach ($memberships as $membership) {
                    $isLifetime = $type->is_lifetime
                        || (int) $type->period_months === 0
                        || $membership->term_end === null;

                    $updates = [
                        'is_lifetime' => $isLifetime,
                    ];

                    if ($isLifetime) {
                        $updates['term_end'] = null;
                        $updates['grace_expires_at'] = null;
                    }

                    $membership->forceFill($updates)->save();
                }
            });

        Member::query()
            ->where('membership_type_id', $type->id)
            ->with(['membershipType', 'memberships' => fn ($query) => $query->whereIn('status', ['active', 'pending'])])
            ->chunkById(50, function ($members) use ($type): void {
                foreach ($members as $member) {
                    $hasLifetimeTerm = $member->memberships->contains(fn (Membership $membership) => $membership->is_lifetime);

                    $member->forceFill([
                        'is_lifetime' => $hasLifetimeTerm || (bool) $type->is_lifetime,
                    ])->save();
                }
            });
    }

    public function updatedIsLifetime(bool $value): void
    {
        if ($value) {
            $this->defaultRenewalCharge = 0.0;
            $this->registrationFee = 0.0;
        }
    }

    public function updatedPaymentMode(string $value): void
    {
        if ($value === 'free') {
            $this->defaultRenewalCharge = 0.0;
            $this->registrationFee = 0.0;
        }
    }

    public function render(): View
    {
        return view('livewire.admin.membership-types.type-form', [
            'isEdit' => filled($this->membershipType),
            'paymentsModuleEnabled' => Settings::isModuleEnabled('payments'),
        ])->layout('layouts.dashboard', [
            'title' => filled($this->membershipType)
                ? __('Edit membership type :name', ['name' => $this->membershipType->name_en])
                : __('membership.admin.types.add'),
        ]);
    }
}
