<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style header + segmented tabs --}}
    <x-admin.mobile.header :title="$tab === 'generate' ? __('Certificate Generator') : __('Certificate Design')"
        :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')">
        <div class="am-seg">
            <button type="button" wire:click="switchTab('design')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'design'])>{{ __('Design') }}</button>
            <button type="button" wire:click="switchTab('generate')" @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'generate'])>{{ __('Generate') }}</button>
        </div>
    </x-admin.mobile.header>

    @if ($tab === 'design')
        <x-admin.mobile.fab :href="route('admin.certificates.templates.create')" icon="plus" :label="__('certificates.designer.actions.new_template')" class="md:hidden" />
    @endif

    <div class="md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Row 1: Tabs --}}
        <div class="hidden md:flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="admin-tabs flex items-center gap-4">
                <button type="button" wire:click="switchTab('design')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'design' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('Certificate Design') }}
                </button>
                <button type="button" wire:click="switchTab('generate')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'generate' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('Certificate Generator') }}
                </button>
            </div>
            <div class="flex items-center gap-2">
                @if ($tab === 'design')
                    <a href="{{ route('admin.certificates.templates.create') }}"
                        class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <x-icon name="plus" class="h-4 w-4 text-white" />
                        {{ __('certificates.designer.actions.new_template') }}
                    </a>
                @else
                    <span class="invisible inline-flex items-center px-3 py-1.5 text-sm">&nbsp;</span>
                @endif
            </div>
        </div>

        <div class="hidden md:block border-t border-border"></div>

        {{-- Tab Content --}}
        @if ($tab === 'design')
            @livewire('admin.certificates.certificate-designer', key('certificate-designer'))
        @elseif ($tab === 'generate')
            @livewire('admin.certificates.certificate-generator', key('certificate-generator'))
        @endif
    </div>
</div>
