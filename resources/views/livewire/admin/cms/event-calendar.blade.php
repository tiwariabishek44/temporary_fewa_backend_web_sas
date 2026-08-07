@php
    // Token-driven calendar chip palette (matches status-badge convention).
    $statusColors = [
        'published' => ['bg' => 'bg-status-success/10',  'text' => 'text-status-success', 'border' => 'border-status-success/30', 'dot' => 'bg-status-success', 'hover' => 'hover:bg-status-success/20'],
        'draft'     => ['bg' => 'bg-brand-primary/10',   'text' => 'text-brand-primary', 'border' => 'border-brand-primary/30', 'dot' => 'bg-brand-primary', 'hover' => 'hover:bg-brand-primary/20'],
        'archived'  => ['bg' => 'bg-status-warning/10',  'text' => 'text-status-warning', 'border' => 'border-status-warning/30', 'dot' => 'bg-status-warning', 'hover' => 'hover:bg-status-warning/20'],
    ];
    $locale = app()->getLocale();
    $today = now()->format('Y-m-d');
    $dayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
@endphp

<div class="border-t border-border" wire:key="calendar-{{ $this->year }}-{{ $this->month }}">

    {{-- Toolbar --}}
    <div class="flex items-center justify-between bg-white px-5 py-4">
        {{-- Month nav --}}
        <div class="flex items-center gap-1">
            <button type="button" wire:click="previousMonth"
                aria-label="{{ __('Previous month') }}"
                class="inline-flex h-8 w-8 items-center justify-center rounded-md text-text-muted transition hover:bg-surface hover:text-text focus:outline-none focus:ring-2 focus:ring-brand-primary/30">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            </button>
            <button type="button" wire:click="nextMonth"
                aria-label="{{ __('Next month') }}"
                class="inline-flex h-8 w-8 items-center justify-center rounded-md text-text-muted transition hover:bg-surface hover:text-text focus:outline-none focus:ring-2 focus:ring-brand-primary/30">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </button>
            <h2 class="ml-2 text-base font-bold text-text">{{ $monthLabel }}</h2>
        </div>

        {{-- Right controls --}}
        <div class="flex items-center gap-4">
            {{-- Legend --}}
            <div class="hidden items-center gap-4 lg:flex">
                @foreach ($statusColors as $status => $colors)
                    <span class="flex items-center gap-1.5 text-xs text-text-muted">
                        <span class="h-2 w-2 rounded-full {{ $colors['dot'] }}"></span>
                        {{ __('events.admin.status.' . $status) }}
                    </span>
                @endforeach
            </div>
            <button type="button" wire:click="goToToday"
                class="rounded-md border border-border bg-white px-3 py-1.5 text-xs font-semibold text-text shadow-sm transition hover:bg-surface focus:outline-none focus:ring-2 focus:ring-brand-primary/30">
                {{ __('events.admin.calendar.today') }}
            </button>
        </div>
    </div>

    {{-- Grid --}}
    <div class="overflow-x-auto border-t border-border">
        <div class="min-w-[780px]">

            {{-- Day-of-week header --}}
            <div class="grid grid-cols-7 bg-surface/80">
                @foreach ($dayNames as $i => $name)
                    <div class="border-r border-border px-3 py-2.5 text-center text-[11px] font-semibold uppercase tracking-widest last:border-r-0 {{ $i === 0 || $i === 6 ? 'text-text-muted/60' : 'text-text-muted' }}">
                        {{ $name }}
                    </div>
                @endforeach
            </div>

            {{-- Week rows --}}
            @foreach ($weeks as $week)
                <div class="grid grid-cols-7 border-t border-border">
                    @foreach ($week as $dayIndex => $day)
                        @php
                            $dayKey = $day->format('Y-m-d');
                            $isCurrentMonth = $day->month === $startOfMonth->month;
                            $isToday = $dayKey === $today;
                            $isWeekend = $dayIndex === 0 || $dayIndex === 6;
                            $dayEvents = $eventsByDate[$dayKey] ?? [];
                            $createUrl = route('admin.cms.events.create') . '?date=' . $dayKey;
                        @endphp
                        <div
                            class="group relative flex min-h-[130px] flex-col border-r border-border last:border-r-0 transition-colors {{ $isCurrentMonth ? ($isWeekend ? 'bg-surface/30' : 'bg-white') : 'bg-surface/60' }} {{ $isToday ? 'bg-brand-primary/[0.03]' : '' }}"
                        >
                            {{-- Day header --}}
                            <div class="flex items-center justify-between px-2.5 pb-1 pt-2">
                                <span class="inline-flex h-7 w-7 items-center justify-center rounded-full text-[13px] font-semibold leading-none {{ $isToday ? 'bg-brand-primary text-white shadow-sm' : ($isCurrentMonth ? 'text-text' : 'text-text-muted/40') }}">
                                    {{ $day->day }}
                                </span>
                                {{-- Add button (shows on hover) --}}
                                @if ($isCurrentMonth)
                                    <a href="{{ $createUrl }}"
                                       class="inline-flex h-6 w-6 items-center justify-center rounded-md text-text-muted/0 transition group-hover:bg-brand-primary/10 group-hover:text-brand-primary"
                                       title="{{ __('events.admin.calendar.add_event') }}">
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" d="M12 5v14m-7-7h14"/></svg>
                                    </a>
                                @endif
                            </div>

                            {{-- Events list --}}
                            <div class="flex-1 space-y-[3px] px-1.5 pb-1.5">
                                @foreach (array_slice($dayEvents, 0, 4) as $event)
                                    @php
                                        $c = $statusColors[$event->publish_status] ?? $statusColors['draft'];
                                    @endphp
                                    <a href="{{ route('admin.cms.events.edit', $event) }}"
                                       class="flex items-center gap-1.5 border px-1.5 py-[3px] transition {{ $c['bg'] }} {{ $c['border'] }} {{ $c['hover'] }}"
                                       title="{{ $event->localizedTitle($locale) }}{{ $event->starts_at ? ' — ' . $event->starts_at->format('g:i A') : '' }}">
                                        <span class="h-[6px] w-[6px] shrink-0 rounded-full {{ $c['dot'] }}"></span>
                                        <span class="truncate text-[11px] font-medium leading-snug {{ $c['text'] }}">
                                            {{ $event->localizedTitle($locale) }}
                                        </span>
                                        @if ($event->starts_at)
                                            <span class="ml-auto shrink-0 text-[10px] tabular-nums {{ $c['text'] }}/60">
                                                {{ $event->starts_at->format('g:iA') }}
                                            </span>
                                        @endif
                                    </a>
                                @endforeach

                                @if (count($dayEvents) > 4)
                                    <p class="px-1.5 text-[10px] font-semibold text-text-muted">
                                        +{{ count($dayEvents) - 4 }} {{ __('events.admin.calendar.more') }}
                                    </p>
                                @endif
                            </div>

                            {{-- Click-to-create overlay (entire cell) --}}
                            @if ($isCurrentMonth && count($dayEvents) === 0)
                                <a href="{{ $createUrl }}" class="absolute inset-0 z-0" aria-label="{{ __('events.admin.calendar.add_event') }}"></a>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
</div>
