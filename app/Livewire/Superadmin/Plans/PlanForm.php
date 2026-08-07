<?php

namespace App\Livewire\Superadmin\Plans;

use App\Models\Plan;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;

class PlanForm extends Component
{
    public ?int $planId = null;

    public string $name = '';

    public string $slug = '';

    public string $description = '';

    public string $price_monthly = '0.00';

    public ?string $price_yearly = null;

    public string $currency = 'NPR';

    public ?string $max_members = null;

    public ?string $max_admins = null;

    public ?string $max_storage_gb = null;

    public string $sms_quota_monthly = '0';

    public string $ai_calls_monthly = '0';

    public string $sms_overage_rate = '0.00';

    public string $ai_overage_rate = '0.00';

    public string $storage_overage_rate = '0.00';

    public array $included_modules = [];

    public bool $is_active = true;

    public bool $is_featured = false;

    public bool $is_trial_default = false;

    public bool $is_public = false;

    public string $public_sort_order = '0';

    public string $marketing_features_en_raw = '';

    public string $marketing_features_ne_raw = '';

    public string $sort_order = '0';

    public bool $editing = false;

    public array $availableModules = [
        'membership' => 'Membership Management',
        'documents' => 'Document Management',
        'certificates' => 'Certificates',
        'finance' => 'Finance & Invoicing',
        'messaging' => 'Messaging & SMS',
        'content' => 'Content Management',
        'pricing' => 'Price Catalog',
        'media' => 'Media Gallery',
        'ai' => 'AI Features',
    ];

    public function mount(?int $plan = null): void
    {
        if ($plan === null) {
            return;
        }

        $model = Plan::findOrFail($plan);
        $this->planId = $model->id;
        $this->name = $model->name;
        $this->slug = $model->slug;
        $this->description = $model->description ?? '';
        $this->price_monthly = (string) $model->price_monthly;
        $this->price_yearly = $model->price_yearly !== null ? (string) $model->price_yearly : null;
        $this->currency = $model->currency;
        $this->max_members = $model->max_members !== null ? (string) $model->max_members : null;
        $this->max_admins = $model->max_admins !== null ? (string) $model->max_admins : null;
        $this->max_storage_gb = $model->max_storage_gb !== null ? (string) $model->max_storage_gb : null;
        $this->sms_quota_monthly = (string) $model->sms_quota_monthly;
        $this->ai_calls_monthly = (string) $model->ai_calls_monthly;
        $this->sms_overage_rate = (string) $model->sms_overage_rate;
        $this->ai_overage_rate = (string) $model->ai_overage_rate;
        $this->storage_overage_rate = (string) $model->storage_overage_rate;
        $this->included_modules = $model->included_modules ?? [];
        $this->is_active = (bool) $model->is_active;
        $this->is_featured = (bool) $model->is_featured;
        $this->is_trial_default = (bool) $model->is_trial_default;
        $this->is_public = (bool) $model->is_public;
        $this->public_sort_order = (string) $model->public_sort_order;
        $this->marketing_features_en_raw = is_array($model->marketing_features_en)
            ? implode("\n", $model->marketing_features_en)
            : '';
        $this->marketing_features_ne_raw = is_array($model->marketing_features_ne)
            ? implode("\n", $model->marketing_features_ne)
            : '';
        $this->sort_order = (string) $model->sort_order;
        $this->editing = true;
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
            ? Rule::unique('central.plans', 'slug')->ignore($this->planId)
            : Rule::unique('central.plans', 'slug');

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:100', 'alpha_dash:ascii', $slugRule],
            'description' => ['nullable', 'string', 'max:2000'],
            'price_monthly' => ['required', 'numeric', 'min:0'],
            'price_yearly' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'max_members' => ['nullable', 'integer', 'min:0'],
            'max_admins' => ['nullable', 'integer', 'min:0'],
            'max_storage_gb' => ['nullable', 'integer', 'min:0'],
            'sms_quota_monthly' => ['required', 'integer', 'min:0'],
            'ai_calls_monthly' => ['required', 'integer', 'min:0'],
            'sms_overage_rate' => ['required', 'numeric', 'min:0'],
            'ai_overage_rate' => ['required', 'numeric', 'min:0'],
            'storage_overage_rate' => ['required', 'numeric', 'min:0'],
            'included_modules' => ['array'],
            'included_modules.*' => ['string', Rule::in(array_keys($this->availableModules))],
            'is_active' => ['boolean'],
            'is_featured' => ['boolean'],
            'is_trial_default' => ['boolean'],
            'is_public' => ['boolean'],
            'public_sort_order' => ['required', 'integer', 'min:0'],
            'marketing_features_en_raw' => ['nullable', 'string', 'max:4000'],
            'marketing_features_ne_raw' => ['nullable', 'string', 'max:4000'],
            'sort_order' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function parseFeatureLines(string $raw): array
    {
        return array_values(array_filter(array_map(
            fn ($line) => trim($line),
            preg_split('/\r\n|\r|\n/', $raw) ?: [],
        )));
    }

    public function save(): mixed
    {
        $data = $this->validate();

        $data['max_members'] = $data['max_members'] === null || $data['max_members'] === '' ? null : (int) $data['max_members'];
        $data['max_admins'] = $data['max_admins'] === null || $data['max_admins'] === '' ? null : (int) $data['max_admins'];
        $data['max_storage_gb'] = $data['max_storage_gb'] === null || $data['max_storage_gb'] === '' ? null : (int) $data['max_storage_gb'];
        $data['price_yearly'] = $data['price_yearly'] === null || $data['price_yearly'] === '' ? null : $data['price_yearly'];

        $data['marketing_features_en'] = $this->parseFeatureLines($this->marketing_features_en_raw);
        $data['marketing_features_ne'] = $this->parseFeatureLines($this->marketing_features_ne_raw);
        unset($data['marketing_features_en_raw'], $data['marketing_features_ne_raw']);

        // Mutual exclusivity: only one plan can be the trial default at a time.
        if (! empty($data['is_trial_default'])) {
            Plan::query()
                ->when($this->editing, fn ($q) => $q->where('id', '!=', $this->planId))
                ->where('is_trial_default', true)
                ->update(['is_trial_default' => false]);
        }

        if ($this->editing) {
            $plan = Plan::findOrFail($this->planId);
            $plan->update($data);
            session()->flash('message', "Plan '{$plan->name}' updated.");
        } else {
            $plan = Plan::create($data);
            session()->flash('message', "Plan '{$plan->name}' created.");
        }

        return $this->redirect(route('superadmin.plans.index'), navigate: false);
    }

    public function render(): View
    {
        return view('livewire.superadmin.plans.plan-form')
            ->layout('layouts.superadmin-dashboard', [
                'title' => $this->editing ? 'Edit Plan' : 'Create Plan',
            ]);
    }
}
