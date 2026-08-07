<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header
        :title="$tab === 'reports' ? __('Recall Reports') : __('Recall Notices')"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')">
        <x-admin.mobile.segmented>
            <button type="button" wire:click="switchTab('notices')"
                @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'notices'])>
                {{ __('recall.tab_notices') }}
            </button>
            <button type="button" wire:click="switchTab('reports')"
                @class(['am-seg__btn', 'am-seg__btn--active' => $tab === 'reports'])>
                {{ __('recall.tab_reports') }}
            </button>
        </x-admin.mobile.segmented>
    </x-admin.mobile.header>

    @if ($tab === 'notices' && \App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'recall.notices.manage'))
        <x-admin.mobile.fab :href="route('admin.recalls.create')" icon="plus" :label="__('recall.new_recall')" class="md:hidden" />
    @endif

    <div class="md:border md:border-border md:bg-white md:shadow-sm">
        {{-- Tab bar (desktop only) --}}
        <div class="hidden md:flex flex-wrap items-center gap-4 px-3 py-2">
            <button type="button" wire:click="switchTab('notices')"
                class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'notices' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                {{ __('Recall Notices') }}
            </button>
            <button type="button" wire:click="switchTab('reports')"
                class="inline-flex items-center px-1 py-1.5 text-sm font-semibold transition border-b-2 {{ $tab === 'reports' ? 'border-brand-primary text-brand-primary' : 'border-transparent text-text hover:text-brand-primary hover:border-brand-primary/40' }}">
                {{ __('Recall Reports') }}
            </button>
        </div>

        <div class="hidden md:block border-t border-border"></div>

        {{-- Tab Content --}}
        @if ($tab === 'notices')
            @livewire('admin.recall.index', key('recall-notices'))
        @elseif ($tab === 'reports')
            @livewire('admin.recall.reports-inbox', key('recall-reports'))
        @endif
    </div>
</div>
