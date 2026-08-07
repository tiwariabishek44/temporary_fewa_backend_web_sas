<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style header + segmented tabs.
         Two tabs only — "Design" is retired (assigned centrally by the platform
         superadmin; id_cards.design is revoked from every tenant role). --}}
    <x-admin.mobile.header :title="match ($tab) { 'issued' => __('Generated Cards'), default => __('ID Card Generator') }"
        :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')">
        <div class="am-seg">
            <button type="button" wire:click="switchTab('generate')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'generate'])>{{ __('Generate') }}</button>
            <button type="button" wire:click="switchTab('issued')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'issued'])>{{ __('Generated') }}</button>
        </div>
    </x-admin.mobile.header>

    <div class="md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Tabs --}}
        <div class="hidden md:flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="admin-tabs flex items-center gap-4">
                <button type="button" wire:click="switchTab('generate')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'generate' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('ID Card Generator') }}
                </button>
                <button type="button" wire:click="switchTab('issued')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'issued' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('Generated Cards') }}
                </button>
            </div>
        </div>

        <div class="hidden md:block border-t border-border"></div>

        {{-- Tab Content. `generate` is the fallback, so an unknown/retired tab
             (e.g. a bookmarked ?tab=design) still renders a real surface — the
             component clamps $tab in mount(), this @else is the belt-and-braces. --}}
        @if ($tab === 'issued')
            @livewire('admin.id-cards.id-card-issues', key('id-card-issues'))
        @else
            @livewire('admin.id-cards.id-card-generator', key('id-card-generator'))
        @endif
    </div>
</div>
