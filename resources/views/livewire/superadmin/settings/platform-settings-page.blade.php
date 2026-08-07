<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-white">Platform Settings</h1>
        <p class="mt-1 text-sm text-gray-400">Tune billing, trial, and dunning behavior across all tenants.</p>
    </div>

    @if (session()->has('message'))
        <div class="rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-3 text-sm text-status-success">
            {{ session('message') }}
        </div>
    @endif

    <form wire:submit="save" class="space-y-6">
        {{-- Trial --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h2 class="text-lg font-semibold text-white">Trial</h2>
            <p class="mb-4 text-sm text-gray-400">How long new tenants are auto-subscribed in trial mode (using the plan flagged as default trial).</p>
            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-1">
                    <label class="text-sm font-medium text-gray-300">Trial Length (days)</label>
                    <input type="number" min="0" max="365" wire:model="billing_trial_days"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary md:w-48">
                    @error('billing_trial_days') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        {{-- Invoicing --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h2 class="text-lg font-semibold text-white">Invoicing</h2>
            <p class="mb-4 text-sm text-gray-400">Days after issue before an invoice is due. Post-paid invoices are issued the day after the billing period ends.</p>
            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-1">
                    <label class="text-sm font-medium text-gray-300">Invoice Due (days from issue)</label>
                    <input type="number" min="0" max="90" wire:model="billing_invoice_due_days"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary md:w-48">
                    @error('billing_invoice_due_days') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        {{-- Dunning --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h2 class="text-lg font-semibold text-white">Dunning</h2>
            <p class="mb-4 text-sm text-gray-400">Thresholds (in days <em>past</em> the invoice due date) that govern when a tenant is escalated.</p>
            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-1">
                    <label class="text-sm font-medium text-gray-300">Subscription → Past Due</label>
                    <input type="number" min="0" max="90" wire:model="billing_dunning_past_due_after_days"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    <p class="text-xs text-gray-500">Days past due_date before active subscriptions move to <code>past_due</code>.</p>
                    @error('billing_dunning_past_due_after_days') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-sm font-medium text-gray-300">Tenant → Suspended</label>
                    <input type="number" min="1" max="180" wire:model="billing_dunning_suspend_after_days"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    <p class="text-xs text-gray-500">Days past due_date before the tenant is auto-suspended. Must be ≥ past-due threshold.</p>
                    @error('billing_dunning_suspend_after_days') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3">
            <button type="submit"
                class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-6 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary"
                wire:loading.attr="disabled" wire:loading.class="opacity-50 cursor-not-allowed">
                <span wire:loading.remove wire:target="save"><i class="ph ph-floppy-disk text-base"></i></span>
                <span wire:loading wire:target="save"><i class="ph ph-spinner-gap animate-spin text-base"></i></span>
                Save Settings
            </button>
        </div>
    </form>
</div>
