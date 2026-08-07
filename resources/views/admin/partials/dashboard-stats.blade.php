{{--
    Dashboard stats & charts — extracted from admin/dashboard.blade.php so it can be
    rendered in two places without duplication:
      - Desktop (md+): always shown.
      - Mobile (<md): shown only behind the home-grid Dashboard tile (?view=stats).
    All data vars come from DashboardController via the parent dashboard.blade.php scope.
--}}
<div class="space-y-6">
    @if ($dashboardError ?? false)
        <div class="flex flex-col items-center justify-center gap-3 border border-status-danger/40 bg-status-danger/5 px-6 py-8 text-center">
            <x-icon name="nav-admin-support" class="text-3xl text-status-danger" />
            <p class="text-sm font-semibold text-text">{{ __('dashboard.error.title') }}</p>
            <p class="text-xs text-text-muted">{{ __('dashboard.error.body') }}</p>
            <a href="{{ url()->current() }}"
               class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary-600">
                {{ __('dashboard.error.retry') }}
            </a>
        </div>
    @endif

    {{-- Top Summary Card --}}
    <section class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="flex items-center justify-between rounded-lg border border-border bg-white px-4 py-4">
                <div class="flex h-14 w-14 items-center justify-center rounded-md bg-brand-primary/10">
                    <x-icon name="nav-admin-members" class="text-4xl text-brand-primary" />
                </div>
                <div class="text-right">
                    <p class="text-3xl font-bold text-text">{{ number_format($totalMembers) }}</p>
                    <p class="text-xs text-text-muted">{{ __('dashboard.metrics.total_members') }}</p>
                </div>
            </div>

            <div class="flex items-center justify-between rounded-lg border border-border bg-white px-4 py-4">
                <div class="flex h-14 w-14 items-center justify-center rounded-md bg-status-warning/10">
                    <x-icon name="nav-admin-membership-requests" class="text-4xl text-status-warning" />
                </div>
                <div class="text-right">
                    <p class="text-3xl font-bold text-text">{{ number_format($membershipRequests) }}</p>
                    <p class="text-xs text-text-muted">{{ __('dashboard.metrics.membership_requests') }}</p>
                </div>
            </div>

            <div class="flex items-center justify-between rounded-lg border border-border bg-white px-4 py-4">
                <div class="flex h-14 w-14 items-center justify-center rounded-md bg-status-success/10">
                    <x-icon name="nav-admin-board" class="text-4xl text-status-success" />
                </div>
                <div class="text-right">
                    <p class="text-3xl font-bold text-text">{{ number_format($boardMembers) }}</p>
                    <p class="text-xs text-text-muted">{{ __('dashboard.metrics.board_members') }}</p>
                </div>
            </div>
    </section>

    {{-- Dashboard Cards — single auto-flowing 3-col grid, module-gated --}}
    @php $modules = \App\Support\Settings\Settings::enabledModules(); @endphp
    <section class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
        {{-- Membership Overview --}}
        <div class="flex h-[400px] flex-col rounded-lg border border-border bg-white">
            <div class="flex h-[45px] shrink-0 items-center gap-2 px-4">
                <x-icon name="nav-admin-membership-requests" class="text-base text-text-muted" />
                <span class="text-sm font-semibold text-text-muted">{{ __('dashboard.cards.membership_overview') }}</span>
            </div>
            <hr class="border-border/60">
            <div class="flex flex-1 flex-col justify-between p-5">
                <div class="grid grid-cols-3 divide-x divide-border/60">
                    <div class="text-center">
                        <p class="text-2xl font-bold text-status-success">{{ number_format($totalMembers) }}</p>
                        <p class="mt-1 text-xs text-text-muted">{{ __('dashboard.cards.members') }}</p>
                    </div>
                    <div class="text-center">
                        <p class="text-2xl font-bold text-brand-primary">{{ number_format($membershipRequests) }}</p>
                        <p class="mt-1 text-xs text-text-muted">{{ __('dashboard.cards.requests') }}</p>
                    </div>
                    <div class="text-center">
                        <p class="text-2xl font-bold text-status-danger">{{ number_format($totalUsers ?? 0) }}</p>
                        <p class="mt-1 text-xs text-text-muted">{{ __('dashboard.cards.users') }}</p>
                    </div>
                </div>

                <div>
                    <p class="mb-2 text-xs text-text-muted">{{ __('dashboard.cards.last_12_months') }}</p>
                    @php
                        $chartData = !empty($membershipGrowth) ? $membershipGrowth : array_fill(0, 12, 0);
                        $max = max(1, ...array_values($chartData));
                        $w = 200; $h = 60;
                        $step = $w / (count($chartData) - 1);
                        $pts = collect($chartData)->values()->map(fn($v, $i) => [$i * $step, $h - $v / $max * $h]);
                        $d = 'M ' . $pts[0][0] . ',' . $pts[0][1];
                        for ($i = 1; $i < count($pts); $i++) {
                            $cp = $step * 0.4;
                            $d .= ' C ' . ($pts[$i-1][0] + $cp) . ',' . $pts[$i-1][1]
                                . ' ' . ($pts[$i][0] - $cp) . ',' . $pts[$i][1]
                                . ' ' . $pts[$i][0] . ',' . $pts[$i][1];
                        }
                    @endphp
                    <svg viewBox="0 0 200 60" class="h-[60px] w-full" preserveAspectRatio="none">
                        <path d="{{ $d }}" fill="none" stroke="#0da3e1" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </div>

                <div class="flex items-center justify-between">
                    <p class="text-xs font-semibold text-text-muted">{{ __('dashboard.cards.this_month') }}</p>
                    <p class="text-sm text-text">{{ __('dashboard.cards.members_added') }}: <span class="font-semibold">{{ number_format($membersAddedThisMonth ?? 0) }}</span></p>
                    <p class="text-sm text-text">{{ __('dashboard.cards.users_registered') }}: <span class="font-semibold">{{ number_format($usersRegisteredThisMonth ?? 0) }}</span></p>
                </div>
            </div>
        </div>

        {{-- Invoices vs Payments — gated by the payments module --}}
        @if ($paymentsEnabled ?? false)
        <div class="flex h-[400px] flex-col rounded-lg border border-border bg-white">
            <div class="flex h-[45px] shrink-0 items-center gap-2 px-4">
                <x-icon name="nav-admin-invoices" class="text-base text-text-muted" />
                <span class="text-sm font-semibold text-text-muted">{{ __('dashboard.cards.invoices_vs_payments') }}</span>
            </div>
            <hr class="border-border/60">
            <div class="flex flex-1 items-start p-5" x-data="{ tooltip: '', tooltipX: 0, tooltipY: 0 }">
                @php
                    $total = max(1, $thisYearInvoices + $thisYearPayments);
                    $invoicePercent = round($thisYearInvoices / $total * 100, 1);
                    $paymentPercent = round($thisYearPayments / $total * 100, 1);
                    $r = 77; $cx = 88; $cy = 88; $sw = 14;
                    $circumference = 2 * M_PI * $r;
                    $invoiceArc = $circumference * $invoicePercent / 100;
                    $paymentArc = $circumference * $paymentPercent / 100;
                    $paymentOffset = -$invoiceArc;
                @endphp

                {{-- Ring Chart - Left 50% --}}
                <div class="relative w-1/2">
                    <svg width="176" height="176" viewBox="0 0 176 176" class="drop-shadow-sm">
                        <circle cx="{{ $cx }}" cy="{{ $cy }}" r="{{ $r }}" fill="none" stroke="#F1F5F9" stroke-width="{{ $sw }}" />
                        <circle cx="{{ $cx }}" cy="{{ $cy }}" r="{{ $r }}" fill="none" stroke="#f038a4" stroke-width="{{ $sw }}"
                            stroke-dasharray="{{ $invoiceArc }} {{ $circumference - $invoiceArc }}"
                            stroke-dashoffset="0"
                            stroke-linecap="round"
                            transform="rotate(-90 {{ $cx }} {{ $cy }})"
                            class="cursor-pointer transition-all duration-300"
                            @mouseenter="tooltip = 'Invoices: {{ number_format($thisYearInvoices) }} ({{ $invoicePercent }}%)'; $el.setAttribute('stroke-width', '{{ $sw + 4 }}')"
                            @mouseleave="tooltip = ''; $el.setAttribute('stroke-width', '{{ $sw }}')"
                            @mousemove="tooltipX = $event.offsetX; tooltipY = $event.offsetY" />
                        <circle cx="{{ $cx }}" cy="{{ $cy }}" r="{{ $r }}" fill="none" stroke="#00bf63" stroke-width="{{ $sw }}"
                            stroke-dasharray="{{ $paymentArc }} {{ $circumference - $paymentArc }}"
                            stroke-dashoffset="{{ $paymentOffset }}"
                            stroke-linecap="round"
                            transform="rotate(-90 {{ $cx }} {{ $cy }})"
                            class="cursor-pointer transition-all duration-300"
                            @mouseenter="tooltip = 'Payments: {{ number_format($thisYearPayments) }} ({{ $paymentPercent }}%)'; $el.setAttribute('stroke-width', '{{ $sw + 4 }}')"
                            @mouseleave="tooltip = ''; $el.setAttribute('stroke-width', '{{ $sw }}')"
                            @mousemove="tooltipX = $event.offsetX; tooltipY = $event.offsetY" />
                    </svg>
                    <div x-show="tooltip" x-cloak
                        class="pointer-events-none absolute z-10 rounded-md bg-text px-2.5 py-1.5 text-xs font-medium text-white shadow-lg"
                        :style="`left: ${tooltipX + 12}px; top: ${tooltipY - 10}px;`"
                        x-text="tooltip"
                        x-transition.opacity.duration.150ms>
                    </div>
                </div>

                {{-- Legend - Right 50% --}}
                <div class="mr-6 flex w-1/2 flex-col items-end space-y-6">
                    <div>
                        <p class="mb-2 text-xs font-semibold text-text-muted">{{ __('dashboard.cards.this_year') }}</p>
                        <div class="flex items-center gap-2">
                            <span class="h-2.5 w-2.5 rounded-full bg-[#f038a4]"></span>
                            <span class="text-sm text-text">{{ __('dashboard.cards.invoices') }}: <span class="font-semibold">{{ number_format($thisYearInvoices) }}</span></span>
                        </div>
                        <div class="mt-1 flex items-center gap-2">
                            <span class="h-2.5 w-2.5 rounded-full bg-[#00bf63]"></span>
                            <span class="text-sm text-text">{{ __('dashboard.cards.payments') }}: <span class="font-semibold">{{ number_format($thisYearPayments) }}</span></span>
                        </div>
                    </div>
                    <div>
                        <p class="mb-2 text-xs font-semibold text-text-muted">{{ __('dashboard.cards.last_year') }}</p>
                        <div class="flex items-center gap-2">
                            <span class="h-2.5 w-2.5 rounded-full bg-[#f038a4]"></span>
                            <span class="text-sm text-text">{{ __('dashboard.cards.invoices') }}: <span class="font-semibold">{{ number_format($lastYearInvoices) }}</span></span>
                        </div>
                        <div class="mt-1 flex items-center gap-2">
                            <span class="h-2.5 w-2.5 rounded-full bg-[#00bf63]"></span>
                            <span class="text-sm text-text">{{ __('dashboard.cards.payments') }}: <span class="font-semibold">{{ number_format($lastYearPayments) }}</span></span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Area Chart: Invoices vs Payments monthly --}}
            <div class="shrink-0 px-5 pb-5">
                <p class="mb-2 text-xs text-text-muted">{{ __('dashboard.cards.this_year') }}</p>
                @php
                    $invoiceMonthly = !empty($invoiceMonthly) ? $invoiceMonthly : array_fill(0, 12, 0);
                    $paymentMonthly = !empty($paymentMonthly) ? $paymentMonthly : array_fill(0, 12, 0);
                    $aMax = max(1, max(array_merge($invoiceMonthly, $paymentMonthly)));
                    $aW = 300; $aH = 80; $pad = 4;
                    $aStep = $aW / (count($invoiceMonthly) - 1);
                    $usableH = $aH - $pad;

                    // Invoice line + area
                    $iPts = collect($invoiceMonthly)->values()->map(fn($v, $i) => [$i * $aStep, $pad + $usableH - $v / $aMax * $usableH]);
                    $iLine = 'M ' . $iPts[0][0] . ',' . $iPts[0][1];
                    for ($i = 1; $i < count($iPts); $i++) {
                        $cp = $aStep * 0.35;
                        $iLine .= ' C ' . ($iPts[$i-1][0] + $cp) . ',' . $iPts[$i-1][1]
                            . ' ' . ($iPts[$i][0] - $cp) . ',' . $iPts[$i][1]
                            . ' ' . $iPts[$i][0] . ',' . $iPts[$i][1];
                    }
                    $iArea = $iLine . ' L ' . $aW . ',' . $aH . ' L 0,' . $aH . ' Z';

                    // Payment line + area
                    $pPts = collect($paymentMonthly)->values()->map(fn($v, $i) => [$i * $aStep, $pad + $usableH - $v / $aMax * $usableH]);
                    $pLine = 'M ' . $pPts[0][0] . ',' . $pPts[0][1];
                    for ($i = 1; $i < count($pPts); $i++) {
                        $cp = $aStep * 0.35;
                        $pLine .= ' C ' . ($pPts[$i-1][0] + $cp) . ',' . $pPts[$i-1][1]
                            . ' ' . ($pPts[$i][0] - $cp) . ',' . $pPts[$i][1]
                            . ' ' . $pPts[$i][0] . ',' . $pPts[$i][1];
                    }
                    $pArea = $pLine . ' L ' . $aW . ',' . $aH . ' L 0,' . $aH . ' Z';
                @endphp
                <svg viewBox="0 0 {{ $aW }} {{ $aH }}" class="h-[80px] w-full" preserveAspectRatio="none">
                    <defs>
                        <linearGradient id="invoiceGrad" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#f038a4" stop-opacity="0.3" />
                            <stop offset="60%" stop-color="#f038a4" stop-opacity="0.1" />
                            <stop offset="100%" stop-color="#f038a4" stop-opacity="0" />
                        </linearGradient>
                        <linearGradient id="paymentGrad" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#00bf63" stop-opacity="0.3" />
                            <stop offset="60%" stop-color="#00bf63" stop-opacity="0.1" />
                            <stop offset="100%" stop-color="#00bf63" stop-opacity="0" />
                        </linearGradient>
                    </defs>
                    <path d="{{ $pArea }}" fill="url(#paymentGrad)" />
                    <path d="{{ $iArea }}" fill="url(#invoiceGrad)" />
                    <path d="{{ $pLine }}" fill="none" stroke="#00bf63" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                    <path d="{{ $iLine }}" fill="none" stroke="#f038a4" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
            </div>
        </div>
        @endif

        {{-- Communication Overview — only the channels whose module is installed --}}
        @if (!empty($commChannels))
        <div class="flex h-[400px] flex-col rounded-lg border border-border bg-white">
            <div class="flex h-[45px] shrink-0 items-center gap-2 px-4">
                <x-icon name="nav-admin-bulk-sms" class="text-base text-text-muted" />
                <span class="text-sm font-semibold text-text-muted">{{ __('dashboard.cards.communication_overview') }}</span>
            </div>
            <hr class="border-border/60">
            <div class="flex flex-1 flex-col p-5">
                @php
                    $commTotal = max(1, collect($commChannels)->sum('count'));
                @endphp
                <div class="flex h-3/5 flex-col justify-between">
                    @foreach ($commChannels as $channel)
                        <div class="grid grid-cols-3 items-center gap-3">
                            <p class="text-xs text-text-muted">{{ $channel['label'] }}</p>
                            <div class="h-2 w-full overflow-hidden rounded-full bg-surface-alt">
                                <div class="h-full rounded-full transition-all duration-500" style="width: {{ round($channel['count'] / $commTotal * 100, 1) }}%; background-color: {{ $channel['color'] }};"></div>
                            </div>
                            <p class="text-right text-sm font-semibold text-text">{{ number_format($channel['count']) }}</p>
                        </div>
                    @endforeach
                </div>

                {{-- Stacked bar --}}
                <div class="flex h-2/5 items-end">
                    <div class="w-full rounded-full border border-[#0da3e1]/40 p-2">
                        <div class="flex h-9 w-full rounded-full">
                            @foreach ($commChannels as $channel)
                                @php $pct = round($channel['count'] / $commTotal * 100, 1); @endphp
                                <div class="group relative h-full cursor-pointer opacity-50 transition-all duration-300 hover:opacity-100 @if ($loop->first) rounded-l-full @endif @if ($loop->last) rounded-r-full @endif"
                                    style="width: {{ $pct }}%; background-color: {{ $channel['color'] }};">
                                    <span class="pointer-events-none absolute -top-9 left-1/2 z-50 hidden -translate-x-1/2 whitespace-nowrap rounded-md bg-text px-2.5 py-1.5 text-xs font-medium text-white shadow-lg group-hover:block">
                                        {{ $channel['label'] }}: {{ number_format($channel['count']) }} ({{ $pct }}%)
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>
        @endif

        {{-- Todos --}}
        @if ($modules['admin_todos'] ?? false)
            @livewire('admin.dashboard.dashboard-todos')
        @endif

        {{-- Projects — gated by the projects module --}}
        @if ($projectsEnabled ?? false)
        <div class="flex h-[400px] flex-col rounded-lg border border-border bg-white">
            <div class="flex h-[45px] shrink-0 items-center gap-2 px-4">
                <x-icon name="nav-admin-projects" class="text-base text-text-muted" />
                <span class="text-sm font-semibold text-text-muted">{{ __('dashboard.cards.projects') }}</span>
            </div>
            <hr class="border-border/60">
            <div class="flex flex-1 items-center justify-center p-5">
                <p class="text-xs text-text-muted">{{ __('dashboard.cards.no_projects') }}</p>
            </div>
        </div>
        @endif

        {{-- Notes --}}
        @if ($modules['admin_notes'] ?? false)
            @livewire('admin.dashboard.dashboard-notes')
        @endif

        {{-- Recent Members --}}
        <div class="flex h-[400px] flex-col rounded-lg border border-border bg-white">
            <div class="flex h-[45px] shrink-0 items-center gap-2 px-4">
                <x-icon name="nav-admin-members" class="text-base text-text-muted" />
                <span class="text-sm font-semibold text-text-muted">{{ __('dashboard.cards.recent_members') }}</span>
            </div>
            <hr class="border-border/60">
            <div class="flex-1 overflow-hidden divide-y divide-border/40">
                @forelse ($recentMembers ?? [] as $member)
                    <a href="{{ route('admin.members.show', $member) }}" class="flex items-center gap-3 px-4 py-2.5 transition hover:bg-surface/50">
                        <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand-primary/10 text-xs font-bold text-brand-primary">
                            {{ strtoupper(substr($member->user->name ?? '?', 0, 1)) }}
                        </div>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-medium text-text truncate">{{ $member->user->name ?? '—' }}</p>
                            <p class="text-[10px] text-text-muted">{{ $member->membershipType->name_en ?? '' }} &middot; {{ $member->created_at->diffForHumans() }}</p>
                        </div>
                    </a>
                @empty
                    <div class="flex-1 flex items-center justify-center">
                        <p class="text-xs text-text-muted">{{ __('dashboard.cards.no_recent_members') }}</p>
                    </div>
                @endforelse
            </div>
        </div>

        {{-- Recent Notices --}}
        <div class="flex h-[400px] flex-col rounded-lg border border-border bg-white">
            <div class="flex h-[45px] shrink-0 items-center gap-2 px-4">
                <x-icon name="nav-admin-notices" class="text-base text-text-muted" />
                <span class="text-sm font-semibold text-text-muted">{{ __('dashboard.cards.recent_notices') }}</span>
            </div>
            <hr class="border-border/60">
            <div class="flex-1 overflow-hidden divide-y divide-border/40">
                @forelse ($recentNotices ?? [] as $notice)
                    <div class="px-4 py-2.5">
                        <p class="text-sm font-medium text-text truncate">{{ $notice->title_en }}</p>
                        <p class="text-[10px] text-text-muted mt-0.5">{{ $notice->published_at?->diffForHumans() ?? $notice->created_at->diffForHumans() }}</p>
                    </div>
                @empty
                    <div class="flex-1 flex items-center justify-center">
                        <p class="text-xs text-text-muted">{{ __('dashboard.cards.no_recent_notices') }}</p>
                    </div>
                @endforelse
            </div>
        </div>

        {{-- Recent Tickets --}}
        <div class="flex h-[400px] flex-col rounded-lg border border-border bg-white">
            <div class="flex h-[45px] shrink-0 items-center gap-2 px-4">
                <x-icon name="nav-admin-support" class="text-base text-text-muted" />
                <span class="text-sm font-semibold text-text-muted">{{ __('dashboard.cards.recent_tickets') }}</span>
            </div>
            <hr class="border-border/60">
            <div class="flex-1 overflow-hidden divide-y divide-border/40">
                @forelse ($recentTickets ?? [] as $ticket)
                    <div class="flex items-center justify-between px-4 py-2.5">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-text truncate">{{ $ticket->subject }}</p>
                            <p class="text-[10px] text-text-muted mt-0.5">{{ $ticket->user->name ?? '—' }} &middot; {{ $ticket->created_at->diffForHumans() }}</p>
                        </div>
                        <span class="shrink-0 ml-2 rounded-full px-2 py-0.5 text-[10px] font-medium
                            {{ $ticket->status === 'open' ? 'bg-status-warning/10 text-status-warning' : ($ticket->status === 'resolved' ? 'bg-status-success/10 text-status-success' : 'bg-surface text-text-muted') }}">
                            {{ ucfirst($ticket->status) }}
                        </span>
                    </div>
                @empty
                    <div class="flex-1 flex items-center justify-center">
                        <p class="text-xs text-text-muted">{{ __('dashboard.cards.no_recent_tickets') }}</p>
                    </div>
                @endforelse
            </div>
        </div>
    </section>

    {{-- Nepal District Map --}}
    @livewire('admin.dashboard.nepal-district-map')
</div>
