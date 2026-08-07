@php
    use App\Livewire\Admin\Medicines\MedicinesPage;

    $tabConfig = MedicinesPage::TABS;

    // Row-1 action button, per active sub-tab. Entity editors stay full-page
    // (spec §8.1), so these are plain links to their own routes.
    $action = match (true) {
        $tab === MedicinesPage::TAB_GENERICS && $subTab === 'generics' => [
            'href' => route('admin.medicines.generics.create'),
            'label' => __('medicines.new_generic'),
        ],
        $tab === MedicinesPage::TAB_BRANDS && $subTab === 'companies' => [
            'href' => route('admin.medicines.companies.create'),
            'label' => __('medicines.new_company'),
        ],
        $tab === MedicinesPage::TAB_GENERICS && $subTab === 'indications' => [
            'href' => route('admin.medicines.indications.create'),
            'label' => __('medicines.new_indication'),
        ],
        default => null,
    };
@endphp

<div class="space-y-4 md:space-y-6">
    {{-- MOBILE (md:hidden): house style header + two rows of segmented tabs --}}
    <x-admin.mobile.header :title="__('medicines.medicines_module')" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')">
        <x-admin.mobile.segmented class="overflow-x-auto">
            @foreach ($tabs as $t)
                <button type="button" wire:click="switchTab('{{ $t }}')"
                    @class(['am-seg__btn', 'am-seg__btn--active' => $tab === $t])>{{ __($tabConfig[$t]['label']) }}</button>
            @endforeach
        </x-admin.mobile.segmented>

        @if ($subTabs !== [])
            <x-admin.mobile.segmented class="mt-2 overflow-x-auto">
                @foreach ($subTabs as $s)
                    <button type="button" wire:click="setSubTab('{{ $s }}')"
                        @class(['am-seg__btn', 'am-seg__btn--active' => $subTab === $s])>{{ __($tabConfig[$tab]['sub_tabs'][$s]['label']) }}</button>
                @endforeach
            </x-admin.mobile.segmented>
        @endif
    </x-admin.mobile.header>

    @if ($action)
        <x-admin.mobile.fab :href="$action['href']" icon="plus" :label="__('medicines.create')" class="md:hidden" />
    @endif

    {{-- Single page header (desktop only) --}}
    <div class="hidden md:flex items-center justify-between">
        <h1 class="font-display text-2xl font-semibold text-text">{{ __('medicines.medicines_module') }}</h1>
    </div>

    <div class="md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Row 1: main tabs (desktop only) --}}
        <div class="hidden md:flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="admin-tabs flex flex-wrap items-center gap-4">
                @foreach ($tabs as $t)
                    <button type="button" wire:click="switchTab('{{ $t }}')"
                        data-med-tab="{{ $t }}"
                        class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === $t ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                        {{ __($tabConfig[$t]['label']) }}
                    </button>
                @endforeach
            </div>

            <div class="flex items-center gap-2">
                @if ($tab === MedicinesPage::TAB_BRANDS && $subTab === 'brands')
                    @livewire('admin.medicines.quick-add-medicine', key('med-quick-add'))
                @elseif ($action)
                    <a href="{{ $action['href'] }}"
                        class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <x-icon name="plus" class="h-4 w-4 text-white" />
                        {{ $action['label'] }}
                    </a>
                @else
                    <span class="invisible inline-flex items-center px-3 py-1.5 text-sm">&nbsp;</span>
                @endif
            </div>
        </div>

        {{-- Row 2: sub-tabs (desktop only). Mechanics copied from
             livewire/admin/business-directory/fields-config.blade.php. --}}
        @if ($subTabs !== [])
            <div class="hidden md:block border-t border-border"></div>
            <div class="hidden md:flex flex-wrap items-center gap-4 bg-surface-alt px-3 py-2">
                @foreach ($subTabs as $s)
                    <button type="button" wire:click="setSubTab('{{ $s }}')"
                        data-med-subtab="{{ $s }}"
                        class="inline-flex items-center px-1 py-1.5 text-sm font-semibold border-b-2 transition {{ $subTab === $s ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text-muted hover:text-text' }}">
                        {{ __($tabConfig[$tab]['sub_tabs'][$s]['label']) }}
                    </button>
                @endforeach
            </div>
        @endif

        <div class="hidden md:block border-t border-border"></div>

        {{-- Panel. `data-med-panel` names whatever ended up filling the slot —
             the component, the legacy fallback, or the placeholder — and is the
             hook the shell's tests assert on (Livewire does not echo child keys
             on subsequent renders). --}}
        @if ($tab === MedicinesPage::TAB_DEFINITIONS)
            @if ($definitionsExists)
                <div data-med-panel="admin.medicines.definition-table">
                    @livewire('admin.medicines.definition-table', key('med-definitions'))
                </div>
            @else
                <x-admin.medicines.coming-soon :title="__('medicines.tabs.definitions')" track="Wave 1" />
            @endif

        @elseif ($tab === MedicinesPage::TAB_SETTINGS)
            @if ($settingsExists)
                <div data-med-panel="admin.medicines.settings-panel">
                    @livewire('admin.medicines.settings-panel', key('med-settings'))
                </div>
            @else
                <x-admin.medicines.coming-soon :title="__('medicines.tabs.settings')" track="Wave 0" />
            @endif

        @elseif ($panel === null)
            <x-admin.medicines.coming-soon :title="__('medicines.title')" track="Wave 1" />

        @elseif ($panel['exists'])
            <div data-med-panel="{{ $panel['component'] }}">
                @livewire($panel['component'], key($panel['key']))
            </div>

        @elseif (($panel['fallback'] ?? null) === 'overview')
            {{-- Track B replaces this with the `definitions`-driven About page.
                 Until then the module overview keeps this slot useful. --}}
            <div data-med-panel="fallback:overview">
                @livewire('admin.medicines.landing', key('med-generics-about-fallback'))
            </div>

        @elseif (($panel['fallback'] ?? null) === 'units')
            {{-- Track C replaces this with `units-tiers-panel` (units AND price
                 tiers on one screen). Until then the shipped UnitTable fills the
                 slot, so the unit vocabulary — and its "+ New Unit" action — is
                 reachable at all. Price tiers still have no admin surface; they
                 arrive with the real panel. --}}
            <div data-med-panel="fallback:units" class="p-4">
                @livewire('admin.medicines.unit-table', key('med-brands-units-fallback'))
            </div>

        @elseif (($panel['fallback'] ?? null) === 'classification')
            {{-- Track A replaces these two tables with `classification-panel`. --}}
            <div data-med-panel="fallback:classification" class="space-y-8 p-4">
                <div>
                    <h3 class="mb-3 text-sm font-semibold text-text">{{ __('medicines.systemics') }}</h3>
                    @livewire('admin.medicines.systemic-table', key('med-classification-systemics'))
                </div>
                <div>
                    <h3 class="mb-3 text-sm font-semibold text-text">{{ __('medicines.therapeutics') }}</h3>
                    @livewire('admin.medicines.therapeutic-table', key('med-classification-therapeutics'))
                </div>
            </div>

        @else
            <x-admin.medicines.coming-soon
                :title="__($panel['label'])"
                :track="$panel['track'] ?? null"
                :component="$panel['component']" />
        @endif
    </div>
</div>
