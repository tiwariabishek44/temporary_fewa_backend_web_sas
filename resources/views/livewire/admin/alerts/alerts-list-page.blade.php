<div class="p-6 space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.header
            :title="__('Theft & Fraud Alerts')"
            :eyebrow="__('nav.bottom.home')"
            :eyebrow-href="route('admin.dashboard')">
            <x-admin.mobile.segmented>
                @foreach ($tabs as $mTabKey)
                    <button type="button"
                        wire:click="$set('tab', '{{ $mTabKey }}')"
                        @class(['am-seg__btn', 'am-seg__btn--active' => $tab === $mTabKey])>
                        {{ ucwords(str_replace('_', ' ', $mTabKey)) }}
                        @if (($tabCounts[$mTabKey] ?? 0) > 0)
                            ({{ $tabCounts[$mTabKey] }})
                        @endif
                    </button>
                @endforeach
            </x-admin.mobile.segmented>
        </x-admin.mobile.header>

        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('Search title or body...')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count alert|:count alerts', $alerts->total(), ['count' => $alerts->total()]) }}</div>

        @if ($alerts->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($alerts as $mAlert)
                    @php
                        $mVariant = match ($mAlert->severity ?? '') {
                            'low'      => 'info',
                            'info'     => 'info',
                            'medium'   => 'warning',
                            'warning'  => 'warning',
                            'high'     => 'danger',
                            'critical' => 'danger',
                            'danger'   => 'danger',
                            default    => match ($mAlert->status) {
                                'active'      => 'success',
                                'pending'     => 'warning',
                                'resolved'    => 'success',
                                'false_alarm' => 'muted',
                                'archived'    => 'muted',
                                'hidden'      => 'muted',
                                default       => 'info',
                            },
                        };
                        $mStatusLabel = ucwords(str_replace('_', ' ', $mAlert->status));
                        $mSubtitleParts = array_filter([
                            $mAlert->severity,
                            optional($mAlert->postedByUser)->name ?? optional($mAlert->postedByAdmin)->name,
                            $mAlert->created_at->diffForHumans(),
                        ]);
                        $mSubtitle = implode(' · ', $mSubtitleParts) ?: null;
                    @endphp
                    <x-admin.mobile.list-row
                        :title="$mAlert->title_en"
                        :subtitle="$mSubtitle"
                        :status="$mVariant"
                        :status-label="$mStatusLabel"
                        :chevron="false">
                        <div class="flex flex-col gap-1 shrink-0">
                            @if ($mAlert->status === 'pending')
                                <button wire:click="approve({{ $mAlert->id }})"
                                    class="px-2 py-1 bg-status-success text-white text-xs font-medium">
                                    {{ __('Approve') }}
                                </button>
                                <button wire:click="hide({{ $mAlert->id }})"
                                    class="px-2 py-1 bg-surface-alt text-text text-xs font-medium">
                                    {{ __('Hide') }}
                                </button>
                            @elseif ($mAlert->status === 'active')
                                <button wire:click="markResolved({{ $mAlert->id }})"
                                    class="px-2 py-1 bg-brand-primary text-white text-xs font-medium">
                                    {{ __('Resolve') }}
                                </button>
                                <button wire:click="hide({{ $mAlert->id }})"
                                    class="px-2 py-1 bg-surface-alt text-text text-xs font-medium">
                                    {{ __('Hide') }}
                                </button>
                            @elseif ($mAlert->status === 'hidden')
                                <button wire:click="restore({{ $mAlert->id }})"
                                    class="px-2 py-1 bg-brand-primary text-white text-xs font-medium">
                                    {{ __('Restore') }}
                                </button>
                            @endif
                        </div>
                    </x-admin.mobile.list-row>
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-warning-octagon text-3xl"></i>
                    <p class="text-sm">{{ __('No alerts in this tab.') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    <x-admin.mobile.fab :href="route('admin.alerts.compose')" icon="warning-octagon" :label="__('New alert')" class="md:hidden" />

    {{-- DESKTOP (md+): original header + tabs + cards --}}

    <div class="hidden md:flex items-center justify-between">
        <div>
            <h2 class="text-2xl font-semibold text-text">Theft &amp; Fraud Alerts</h2>
            <p class="text-sm text-text-muted">Moderate community alerts and review the audit trail.</p>
        </div>
        <a href="{{ route('admin.alerts.compose') }}"
           class="inline-flex items-center gap-2 px-4 py-2 bg-status-danger text-white rounded-md text-sm font-medium hover:bg-status-danger/90">
            <i class="ph ph-warning-octagon"></i> New alert
        </a>
    </div>

    <div class="hidden md:flex flex-wrap gap-2 border-b border-border">
        @foreach ($tabs as $statusKey)
            <button type="button"
                    wire:click="$set('tab', '{{ $statusKey }}')"
                    class="px-4 py-2 text-sm border-b-2 -mb-px {{ $tab === $statusKey ? 'border-status-danger text-status-danger font-medium' : 'border-transparent text-text-muted hover:text-text' }}">
                {{ ucwords(str_replace('_', ' ', $statusKey)) }}
                @if (($tabCounts[$statusKey] ?? 0) > 0)
                    <span class="ml-1 inline-flex items-center justify-center min-w-[20px] h-5 px-1.5 text-xs rounded-full bg-surface-alt text-text">
                        {{ $tabCounts[$statusKey] }}
                    </span>
                @endif
            </button>
        @endforeach
    </div>

    <div class="hidden md:flex flex-wrap items-center gap-3">
        <input type="text"
               wire:model.live.debounce.300ms="search"
               placeholder="Search title or body..."
               class="px-3 py-2 border border-border rounded-md text-sm w-72">
        <x-admin.select wire:model.live="categoryFilter"
                class="px-3 py-2 border border-border rounded-md text-sm">
            <option value="">All categories</option>
            @foreach ($categories as $cat)
                <option value="{{ $cat['key'] }}">{{ $cat['label_en'] }}</option>
            @endforeach
        </x-admin.select>
    </div>

    <div class="hidden md:block space-y-3">
        @forelse ($alerts as $alert)
            <div class="border border-border rounded-lg p-4 bg-white shadow-sm">
                <div class="flex items-start justify-between gap-4">
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center gap-2 mb-1">
                            <span class="text-xs font-semibold uppercase px-2 py-0.5 rounded bg-status-danger/10 text-status-danger">
                                {{ str_replace('_', ' ', $alert->category) }}
                            </span>
                            <span class="text-xs px-2 py-0.5 rounded bg-surface-alt text-text">
                                {{ $alert->severity }}
                            </span>
                        </div>
                        <h3 class="font-medium text-text truncate">{{ $alert->title_en }}</h3>
                        <p class="text-sm text-text-muted line-clamp-2">{{ $alert->body_en }}</p>
                        <div class="mt-2 text-xs text-text-muted flex flex-wrap gap-3">
                            @if ($alert->postedByUser)
                                <span><i class="ph ph-user"></i> {{ $alert->postedByUser->name }}</span>
                            @elseif ($alert->postedByAdmin)
                                <span><i class="ph ph-user-circle-gear"></i> {{ $alert->postedByAdmin->name }} (admin)</span>
                            @endif
                            @if ($alert->address_text)
                                <span><i class="ph ph-map-pin"></i> {{ $alert->address_text }}</span>
                            @endif
                            <span><i class="ph ph-clock"></i> {{ $alert->created_at->diffForHumans() }}</span>
                            @if ($alert->photos->count() > 0)
                                <span><i class="ph ph-image"></i> {{ $alert->photos->count() }} photo(s)</span>
                            @endif
                        </div>
                    </div>
                    <div class="flex flex-col gap-2 shrink-0">
                        @if ($alert->status === 'pending')
                            <button wire:click="approve({{ $alert->id }})"
                                    class="px-3 py-1.5 bg-status-success text-white text-xs rounded font-medium hover:bg-status-success/90">
                                Approve
                            </button>
                            <button wire:click="hide({{ $alert->id }})"
                                    class="px-3 py-1.5 bg-surface-alt text-text text-xs rounded font-medium hover:bg-surface">
                                Hide
                            </button>
                        @elseif ($alert->status === 'active')
                            <button wire:click="markResolved({{ $alert->id }})"
                                    class="px-3 py-1.5 bg-brand-primary text-white text-xs rounded font-medium hover:bg-brand-primary-600">
                                Mark resolved
                            </button>
                            <button wire:click="markFalseAlarm({{ $alert->id }})"
                                    class="px-3 py-1.5 bg-status-warning/10 text-status-warning text-xs font-medium hover:bg-status-warning/20">
                                False alarm
                            </button>
                            <button wire:click="hide({{ $alert->id }})"
                                    class="px-3 py-1.5 bg-surface-alt text-text text-xs rounded font-medium hover:bg-surface">
                                Hide
                            </button>
                        @elseif ($alert->status === 'hidden')
                            <button wire:click="restore({{ $alert->id }})"
                                    class="px-3 py-1.5 bg-brand-primary text-white text-xs rounded font-medium hover:bg-brand-primary-600">
                                Restore
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="text-center py-12 text-text-muted">
                <i class="ph ph-warning-octagon text-3xl mb-2 block"></i>
                No alerts in this tab.
            </div>
        @endforelse
    </div>

    <div>
        {{ $alerts->links() }}
    </div>
</div>
