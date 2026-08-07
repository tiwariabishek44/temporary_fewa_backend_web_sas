<?php

namespace App\Livewire\Superadmin\Settings;

use App\Models\PlatformSetting;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class PlatformSettingsPage extends Component
{
    // Billing settings
    public string $billing_trial_days = '';

    public string $billing_invoice_due_days = '';

    public string $billing_dunning_past_due_after_days = '';

    public string $billing_dunning_suspend_after_days = '';

    public function mount(): void
    {
        $this->billing_trial_days = (string) PlatformSetting::get('billing.trial_days');
        $this->billing_invoice_due_days = (string) PlatformSetting::get('billing.invoice_due_days');
        $this->billing_dunning_past_due_after_days = (string) PlatformSetting::get('billing.dunning.past_due_after_days');
        $this->billing_dunning_suspend_after_days = (string) PlatformSetting::get('billing.dunning.suspend_after_days');
    }

    public function rules(): array
    {
        return [
            'billing_trial_days' => ['required', 'integer', 'min:0', 'max:365'],
            'billing_invoice_due_days' => ['required', 'integer', 'min:0', 'max:90'],
            'billing_dunning_past_due_after_days' => ['required', 'integer', 'min:0', 'max:90'],
            'billing_dunning_suspend_after_days' => ['required', 'integer', 'min:1', 'max:180'],
        ];
    }

    public function save(): void
    {
        $data = $this->validate();

        // Sanity: suspend threshold must be ≥ past_due threshold.
        if ((int) $data['billing_dunning_suspend_after_days'] < (int) $data['billing_dunning_past_due_after_days']) {
            $this->addError(
                'billing_dunning_suspend_after_days',
                'Suspend threshold must be greater than or equal to past-due threshold.',
            );
            return;
        }

        $userId = auth('superadmin')->id();

        PlatformSetting::set('billing.trial_days', (int) $data['billing_trial_days'], $userId);
        PlatformSetting::set('billing.invoice_due_days', (int) $data['billing_invoice_due_days'], $userId);
        PlatformSetting::set('billing.dunning.past_due_after_days', (int) $data['billing_dunning_past_due_after_days'], $userId);
        PlatformSetting::set('billing.dunning.suspend_after_days', (int) $data['billing_dunning_suspend_after_days'], $userId);

        session()->flash('message', 'Platform settings saved.');
    }

    public function render(): View
    {
        return view('livewire.superadmin.settings.platform-settings-page')
            ->layout('layouts.superadmin-dashboard', [
                'title' => 'Platform Settings',
            ]);
    }
}
