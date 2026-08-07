@php
    $mobilePaymentsTitle = match ($tab) {
        'review' => __('Payment Review'),
        'methods' => __('Payment Methods'),
        default => __('Invoices'),
    };
@endphp
<div class="space-y-4 md:space-y-6">
    {{-- Post-save confirmation. PaymentMethodForm redirects here with
         `navigate: true`, which swaps the whole body and destroys any toast
         dispatched with it — this flash is the feedback the admin actually sees. --}}
    @if (session('status'))
        <div data-admin-flash class=" border border-status-success/30 bg-status-success/10 px-4 py-3 text-sm text-status-success">
            {{ session('status') }}
        </div>
    @endif

    {{-- MOBILE (md:hidden): house style header + segmented tabs --}}
    <x-admin.mobile.header :title="$mobilePaymentsTitle" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')">
        <x-admin.mobile.segmented>
            <button type="button" wire:click="switchTab('invoices')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'invoices'])>{{ __('Invoices') }}</button>
            <button type="button" wire:click="switchTab('review')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'review'])>{{ __('Review') }}</button>
            <button type="button" wire:click="switchTab('methods')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'methods'])>{{ __('Methods') }}</button>
        </x-admin.mobile.segmented>
    </x-admin.mobile.header>

    @if ($tab === 'methods')
        <x-admin.mobile.fab :href="route('admin.payments.methods.create')" icon="plus" :label="__('Add Payment Method')" class="md:hidden" />
    @endif

    <div class="md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Row 1: Tabs + Action Buttons (desktop only) --}}
        <div class="hidden md:flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="admin-tabs flex items-center gap-4">
                <button type="button" wire:click="switchTab('invoices')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'invoices' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('Invoices') }}
                </button>
                <button type="button" wire:click="switchTab('review')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'review' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('Payment Review') }}
                </button>
                <button type="button" wire:click="switchTab('methods')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'methods' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('Payment Methods') }}
                </button>
            </div>
            <div class="flex items-center gap-2">
                @if ($tab === 'methods')
                    <a href="{{ route('admin.payments.methods.create') }}"
                        class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        {{ __('Add Payment Method') }}
                    </a>
                @else
                    <span class="invisible inline-flex items-center px-3 py-1.5 text-sm">&nbsp;</span>
                @endif
            </div>
        </div>

        <div class="hidden md:block border-t border-border"></div>

        {{-- Tab Content --}}
        @if ($tab === 'invoices')
            @livewire('admin.invoices.invoice-table', key('invoice-table'))
        @elseif ($tab === 'review')
            @livewire('admin.payments.payment-review-table', key('payment-review-table'))
        @elseif ($tab === 'methods')
            @livewire('admin.payments.payment-method-table', key('payment-method-table'))
        @endif
    </div>
</div>
