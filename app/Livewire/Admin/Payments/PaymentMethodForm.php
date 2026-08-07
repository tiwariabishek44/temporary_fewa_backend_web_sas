<?php

namespace App\Livewire\Admin\Payments;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\PaymentMethod;
use App\Models\PaymentMethodAccount;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

class PaymentMethodForm extends Component
{
    use InteractsWithToasts;

    public ?PaymentMethod $paymentMethod = null;

    public string $code = '';

    public string $driver = PaymentMethod::DRIVER_MANUAL_SLIP;

    public string $nameEn = '';

    public ?string $nameNe = null;

    public ?string $instructionsEn = null;

    public ?string $instructionsNe = null;

    // Layer B (dynamic i18n): KO slots. Rendered/validated only when 'ko' is an
    // ACTIVE registry language; values persist into the canonical name/instructions
    // JSON columns and surface via the `*_ko` generated columns.
    public ?string $nameKo = null;

    public ?string $instructionsKo = null;

    public bool $koActive = false;

    public bool $isActive = true;

    public bool $isDefault = false;

    public int $sortOrder = 100;

    public ?string $config = null;

    /** @var array<int, array<string, mixed>> */
    public array $accounts = [];

    public function mount(?PaymentMethod $paymentMethod = null): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'payments.methods.manage'), 403);

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);

        // Livewire resolves `?PaymentMethod` via the IoC container, yielding a
        // fresh empty model (not null) on the create route. Use `exists` to
        // distinguish edit mode.
        if (! $paymentMethod?->exists) {
            $this->paymentMethod = null;
            $this->driver = PaymentMethod::DRIVER_MANUAL_SLIP;
            $this->sortOrder = 10;
            $this->accounts = [];

            return;
        }

        $this->paymentMethod = $paymentMethod;

        $resolvedMethod = $this->paymentMethod->loadMissing('paymentAccounts');

        $this->code = $resolvedMethod->code ?? '';
        $this->driver = $resolvedMethod->driver ?? PaymentMethod::DRIVER_MANUAL_SLIP;
        $this->nameEn = $resolvedMethod->name_en ?? '';
        $this->nameNe = $resolvedMethod->name_ne;
        $this->instructionsEn = $resolvedMethod->instructions_en;
        $this->instructionsNe = $resolvedMethod->instructions_ne;
        $this->nameKo = $resolvedMethod->name_ko;
        $this->instructionsKo = $resolvedMethod->instructions_ko;
        $this->isActive = (bool) $resolvedMethod->is_active;
        $this->isDefault = (bool) $resolvedMethod->is_default;
        $this->sortOrder = $resolvedMethod->sort_order ?? 10;
        $this->config = $resolvedMethod->config
            ? json_encode($resolvedMethod->config, JSON_PRETTY_PRINT)
            : null;
        $this->accounts = $resolvedMethod->paymentAccounts
            ->map(fn (PaymentMethodAccount $account) => [
                'id' => $account->id,
                'label' => $account->label,
                'account_name_en' => $account->account_name_en,
                'account_number' => $account->account_number,
                'bank_name_en' => $account->bank_name_en,
                'branch_en' => $account->branch_en,
                'instructions_en' => $account->instructions_en,
                'sort_order' => $account->sort_order,
                'is_active' => (bool) $account->is_active,
            ])->toArray();
    }

    public function addAccount(): void
    {
        $this->accounts[] = [
            'id' => null,
            'label' => '',
            'account_name_en' => null,
            'account_number' => null,
            'bank_name_en' => null,
            'branch_en' => null,
            'instructions_en' => null,
            'sort_order' => 10,
            'is_active' => true,
        ];
    }

    public function removeAccount(int $index): void
    {
        unset($this->accounts[$index]);
        $this->accounts = array_values($this->accounts);
    }

    public function save(): mixed
    {
        $rules = [
            'code' => [
                'required',
                'alpha_dash',
                'max:120',
                Rule::unique('payment_methods', 'code')->ignore($this->paymentMethod?->id),
            ],
            'driver' => ['required', Rule::in([PaymentMethod::DRIVER_MANUAL_SLIP, PaymentMethod::DRIVER_GATEWAY])],
            'nameEn' => ['required', 'string', 'max:255'],
            'nameNe' => ['nullable', 'string', 'max:255'],
            'instructionsEn' => ['nullable', 'string'],
            'instructionsNe' => ['nullable', 'string'],
            'isActive' => ['boolean'],
            // KO is always optional; rules exist only when the language is active
            // so an inactive KO input can never fail validation.
            ...($this->koActive ? [
                'nameKo' => ['nullable', 'string', 'max:255'],
                'instructionsKo' => ['nullable', 'string'],
            ] : []),
            'isDefault' => ['boolean'],

            'config' => ['nullable', 'json'],
            'accounts' => ['array'],
            'accounts.*.label' => ['required', 'string', 'max:190'],
            'accounts.*.account_name_en' => ['nullable', 'string', 'max:190'],
            'accounts.*.account_number' => ['nullable', 'string', 'max:190'],
            'accounts.*.bank_name_en' => ['nullable', 'string', 'max:190'],
            'accounts.*.branch_en' => ['nullable', 'string', 'max:190'],
            'accounts.*.instructions_en' => ['nullable', 'string'],

            'accounts.*.is_active' => ['boolean'],
        ];

        if ($this->paymentMethod && $this->paymentMethod->is_default) {
            $this->isActive = true;
        }

        if ($this->paymentMethod && $this->paymentMethod->driver === PaymentMethod::DRIVER_MANUAL_SLIP) {
            $this->driver = PaymentMethod::DRIVER_MANUAL_SLIP;
        }

        $validated = $this->validate($rules);

        // Layer B (dynamic i18n): write the canonical `name`/`instructions` JSON
        // maps. The `{base}_en`/`{base}_ne`/`{base}_ko` columns are STORED
        // generated (read-only). KO is only collected when active; otherwise the
        // existing KO value is preserved so toggling KO off never wipes content.
        $nameKo = $this->koActive ? ($validated['nameKo'] ?? null) : ($this->paymentMethod?->translations('name')['ko'] ?? null);
        $instructionsKo = $this->koActive ? ($validated['instructionsKo'] ?? null) : ($this->paymentMethod?->translations('instructions')['ko'] ?? null);

        $payload = [
            'code' => $validated['code'],
            'driver' => $validated['driver'],
            'name' => ['en' => $validated['nameEn'], 'ne' => $validated['nameNe'] ?? null, 'ko' => $nameKo],
            'instructions' => ['en' => $validated['instructionsEn'] ?? null, 'ne' => $validated['instructionsNe'] ?? null, 'ko' => $instructionsKo],
            'is_active' => (bool) $validated['isActive'],
            'is_default' => (bool) $validated['isDefault'],
            'sort_order' => $this->paymentMethod?->sort_order ?? ((int) PaymentMethod::query()->max('sort_order') + 10),
            'config' => $validated['config'] ? json_decode($validated['config'], true) : null,
        ];

        $method = PaymentMethod::query()->updateOrCreate(
            ['id' => $this->paymentMethod?->id],
            $payload
        );

        if ($payload['is_default']) {
            PaymentMethod::query()
                ->where('id', '!=', $method->id)
                ->update(['is_default' => false]);
        }

        $this->syncAccounts($method);

        // Toast + flash together — see the note in UserCreate::save(): a toast
        // dispatched alongside a `navigate: true` redirect is appended to the
        // outgoing body and destroyed by the body swap, so the flash rendered
        // by the payments page is what the admin actually sees.
        $this->toastSuccess(__('payments.admin.method_saved'));
        session()->flash('status', __('payments.admin.method_saved'));

        return $this->redirect(route('admin.payments.index', ['tab' => 'methods']), navigate: true);
    }

    private function syncAccounts(PaymentMethod $method): void
    {
        $existingIds = $method->paymentAccounts()->pluck('id');

        $keptIds = collect($this->accounts)
            ->map(function (array $account, int $index) use ($method) {
                $record = PaymentMethodAccount::query()->updateOrCreate(
                    [
                        'id' => $account['id'] ?? null,
                        'payment_method_id' => $method->id,
                    ],
                    [
                        'label' => $account['label'],
                        'account_name_en' => $account['account_name_en'] ?? null,
                        'account_number' => $account['account_number'] ?? null,
                        'bank_name_en' => $account['bank_name_en'] ?? null,
                        'branch_en' => $account['branch_en'] ?? null,
                        'instructions_en' => $account['instructions_en'] ?? null,
                        'is_active' => (bool) ($account['is_active'] ?? true),
                        'sort_order' => ($index + 1) * 10,
                    ]
                );

                return $record->id;
            })->filter()->all();

        $method->paymentAccounts()
            ->whereNotIn('id', $keptIds)
            ->delete();
    }

    public function render(): View
    {
        return view('livewire.admin.payments.payment-method-form', [
            'drivers' => [
                PaymentMethod::DRIVER_MANUAL_SLIP => __('payments.admin.driver.manual_slip'),
                PaymentMethod::DRIVER_GATEWAY => __('payments.admin.driver.gateway'),
            ],
        ])->layout('layouts.dashboard', [
            'title' => $this->paymentMethod
                ? __('payments.admin.edit_method_title', ['name' => $this->paymentMethod->name_en])
                : __('payments.admin.create_method_title'),
        ]);
    }
}
