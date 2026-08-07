@php
    $locale = app()->getLocale();
    $typeLabel = static function ($type) use ($locale) {
        return $locale === 'ne' && filled($type->name_ne) ? $type->name_ne : $type->name_en;
    };

    // Mobile house-style header: contextual big title + the create FAB target.
    $mobileTitle = match (true) {
        (bool) $selectedType => $typeLabel($selectedType),
        $tab === 'requests' => __('Membership Requests'),
        $tab === 'types' => __('Membership Types'),
        $tab === 'registered' => __('membership.admin.registered_users.tab'),
        default => __('nav.admin.members'),
    };

    $mobileFab = null;
    if ($selectedType && $selectedType->mode === \App\Models\MemberType::MODE_CURATED) {
        $mobileFab = route('admin.member-types.entries.create', $selectedType);
    } elseif (! $selectedType && $tab === 'members') {
        $mobileFab = route('admin.members.create');
    } elseif (! $selectedType && $tab === 'types') {
        $mobileFab = route('admin.membership.types.create');
    }
@endphp

<div class="space-y-4 md:space-y-6">
    {{-- Post-save confirmation. TypeForm redirects here with `navigate: true`,
         which swaps the whole body and destroys any toast dispatched with it —
         this flash is the feedback the admin actually sees. --}}
    @if (session('status'))
        <div data-admin-flash class=" border border-status-success/30 bg-status-success/10 px-4 py-3 text-sm text-status-success">
            {{ session('status') }}
        </div>
    @endif

    {{-- ───────────── MOBILE header (md:hidden): breadcrumb + big title + segmented tabs ───────────── --}}
    <div class="md:hidden">
        <a href="{{ route('admin.dashboard') }}" class="am-eyebrow inline-flex items-center gap-0.5">
            {{ __('nav.bottom.home') }}<i aria-hidden="true" class="ph ph-caret-right text-[12px] opacity-50"></i>
        </a>
        <h1 class="am-title mb-3">{{ $mobileTitle }}</h1>
        <div class="am-seg">
            <button type="button" wire:click="switchTab('members')" @class(['am-seg__btn', 'am-seg__btn--active' => ! $selectedType && $tab === 'members'])>{{ __('nav.admin.members') }}</button>
            <button type="button" wire:click="switchTab('requests')" @class(['am-seg__btn', 'am-seg__btn--active' => ! $selectedType && $tab === 'requests'])>{{ __('Requests') }}</button>
            <button type="button" wire:click="switchTab('types')" @class(['am-seg__btn', 'am-seg__btn--active' => ! $selectedType && $tab === 'types'])>{{ __('Types') }}</button>
            <button type="button" wire:click="switchTab('registered')" @class(['am-seg__btn', 'am-seg__btn--active' => ! $selectedType && $tab === 'registered'])>{{ __('Registered') }}</button>
        </div>
    </div>

    @if ($mobileFab)
        <x-admin.mobile.fab :href="$mobileFab" icon="plus" :label="__('Create')" class="md:hidden" />
    @endif

    <div class="md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Row 1: Tabs + Member Types dropdown + Action Buttons (desktop only) --}}
        <div class="hidden md:flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="admin-tabs flex items-center gap-4">
                <button type="button" wire:click="switchTab('members')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ ! $selectedType && $tab === 'members' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('nav.admin.members') }}
                </button>
                <button type="button" wire:click="switchTab('requests')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ ! $selectedType && $tab === 'requests' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('Membership Requests') }}
                </button>
                <button type="button" wire:click="switchTab('types')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ ! $selectedType && $tab === 'types' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('Membership Types') }}
                </button>
                <button type="button" wire:click="switchTab('registered')"
                    class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ ! $selectedType && $tab === 'registered' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                    {{ __('membership.admin.registered_users.tab') }}
                </button>

                {{-- Member Types dropdown --}}
                <div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false">
                    <button type="button" @click="open = ! open"
                        class="inline-flex items-center gap-1 px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $selectedType ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                        <span>{{ $selectedType ? $typeLabel($selectedType) : __('member-types.dropdown.label') }}</span>
                        <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
                        </svg>
                    </button>

                    <div x-show="open" x-cloak @click.outside="open = false"
                        x-transition.origin.top.left
                        class="absolute left-0 right-auto z-30 mt-2 w-[min(14rem,calc(100vw-2rem))] border border-border bg-white py-1 shadow-lg">
                        @forelse ($memberTypes as $type)
                            <button type="button"
                                wire:click="selectMemberType({{ $type->id }})"
                                @click="open = false"
                                class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-sm transition hover:bg-brand-primary/5 {{ $selectedMemberTypeId === $type->id ? 'text-brand-primary font-semibold' : 'text-text' }}">
                                <span>{{ $typeLabel($type) }}</span>
                                <span class="text-[10px] uppercase tracking-wide text-text-muted">
                                    {{ $type->mode === \App\Models\MemberType::MODE_CURATED ? __('Curated') : __('membership.mode_registration') }}
                                </span>
                            </button>
                        @empty
                            <span class="block px-3 py-2 text-sm text-text-muted">{{ __('member-types.dropdown.empty') }}</span>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="flex w-full items-center gap-2 md:w-auto">
                @if ($selectedType)
                    <button type="button" wire:click="clearMemberType"
                        class="inline-flex items-center gap-2 border border-border px-3 py-1.5 text-sm font-semibold text-text transition hover:border-brand-primary hover:text-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        {{ __('member-types.dropdown.back') }}
                    </button>
                    @if ($selectedType->mode === \App\Models\MemberType::MODE_CURATED)
                        <a href="{{ route('admin.member-types.entries.create', $selectedType) }}"
                            class="inline-flex w-full items-center justify-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-auto">
                            {{ __('member-types.entries.add') }}
                        </a>
                    @endif
                @elseif ($tab === 'members')
                    <a href="{{ route('admin.members.create') }}"
                        class="inline-flex w-full items-center justify-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-auto">
                        <x-icon name="nav-admin-users" class="h-4 w-4 text-white" />
                        {{ __('membership.admin.members.create_title') }}
                    </a>
                @elseif ($tab === 'types')
                    <a href="{{ route('admin.membership.types.create') }}"
                        class="inline-flex w-full items-center justify-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-auto">
                        {{ __('membership.admin.types.add') }}
                    </a>
                @else
                    {{-- Invisible placeholder to keep row height consistent --}}
                    <span class="invisible inline-flex items-center px-3 py-1.5 text-sm">&nbsp;</span>
                @endif
            </div>
        </div>

        <div class="hidden md:block border-t border-border"></div>

        {{-- Content: a selected member type replaces the core tab content. --}}
        @if ($selectedType)
            @if ($selectedType->mode === \App\Models\MemberType::MODE_CURATED)
                @livewire('admin.member-types.entry-table', ['memberType' => $selectedType], key('member-type-entry-table-'.$selectedType->id))
            @else
                @livewire('admin.membership.member-table', ['membershipType' => $selectedType->membership_type_id], key('member-type-roster-'.$selectedType->id))
            @endif
        @elseif ($tab === 'members')
            @livewire('admin.membership.member-table', key('member-table'))
        @elseif ($tab === 'requests')
            @livewire('admin.membership.request-table', key('request-table'))
        @elseif ($tab === 'types')
            @livewire('admin.membership-types.type-table', key('type-table'))
        @elseif ($tab === 'registered')
            @livewire('admin.membership.registered-user-table', key('registered-user-table'))
        @endif
    </div>
</div>
