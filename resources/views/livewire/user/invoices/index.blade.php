{{--
    The member's invoice list — mobile-first, inside the /you app shell.

    Two things this view must get right, both of them fixed here:

    1. FILTERING IS A TAB BAR, NOT A <select>. Default tab = "Issued", because
       that is the actionable set a member opens this page to deal with. The tab
       set comes from the component (derived from Invoice::STATUS_*), so this view
       never hardcodes a status list. The strip scrolls horizontally on a narrow
       phone instead of overflowing the page.

    2. THE CTA IS STATE-AWARE. A row NEVER offers "Submit payment" just because
       the invoice is `issued` — App\Support\Payments\MemberInvoiceState decides,
       from the invoice status AND the latest payment row, and the detail page
       resolves through the exact same class, so the two can never disagree.

    Rows are cards, not a table: this page lives in the app-like "You" shell and
    is read on a phone. The card simply gets roomier at md+ rather than morphing
    into a different component.

    Tenant tokens only (text-text / text-text-muted / border-border / bg-surface /
    bg-surface-alt / bg-brand-primary / status-*), sharp edges, no dark: variants.
--}}
@php
    use App\Support\Payments\MemberInvoiceState;

    $tabPanelId = 'invoice-tabpanel';
@endphp

<section class="space-y-5">
    {{-- ─────────────────────────── Status tabs ─────────────────────────── --}}
    <div
        data-invoice-tabs
        class="-mx-4 overflow-x-auto px-4 md:mx-0 md:px-0 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
    >
        <div
            role="tablist"
            aria-label="{{ __('member_dashboard.invoices.status_filter') }}"
            class="inline-flex min-w-full border border-border bg-surface-alt"
        >
            @foreach ($tabs as $tab)
                @php $isActive = $tab['key'] === $status; @endphp
                <button
                    type="button"
                    role="tab"
                    id="invoice-tab-{{ $tab['key'] }}"
                    aria-selected="{{ $isActive ? 'true' : 'false' }}"
                    aria-controls="{{ $tabPanelId }}"
                    tabindex="{{ $isActive ? '0' : '-1' }}"
                    wire:click="selectStatus('{{ $tab['key'] }}')"
                    @class([
                        'flex flex-1 items-center justify-center gap-1.5 whitespace-nowrap px-4 py-2.5 text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-brand-primary',
                        'border-r border-border' => ! $loop->last,
                        'bg-brand-primary text-white' => $isActive,
                        'bg-transparent text-text-muted hover:bg-surface hover:text-text' => ! $isActive,
                    ])
                >
                    <span>{{ $tab['label'] }}</span>
                    <span @class([
                        'inline-flex min-w-[1.25rem] items-center justify-center px-1 py-0.5 text-[11px] font-bold leading-none',
                        'bg-white/25 text-white' => $isActive,
                        'bg-brand-primary/10 text-brand-primary' => ! $isActive,
                    ])>{{ $tab['count'] }}</span>
                </button>
            @endforeach
        </div>
    </div>

    {{-- ────────────────────────────── Rows ─────────────────────────────── --}}
    <div
        id="{{ $tabPanelId }}"
        role="tabpanel"
        aria-labelledby="invoice-tab-{{ $status }}"
        wire:loading.class="opacity-60"
        class="transition-opacity"
    >
        @if ($invoices->isEmpty())
            {{-- A real empty state per tab, never a blank area. --}}
            <div class="border border-dashed border-border bg-surface-alt px-6 py-14 text-center">
                <span class="mx-auto flex h-12 w-12 items-center justify-center border border-border bg-surface text-text-muted" aria-hidden="true">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-6 w-6">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m3.75 9v6m3-3H9m1.5-12H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                    </svg>
                </span>
                <p class="mt-4 text-sm font-semibold text-text">
                    {{ __('member_dashboard.invoices.empty.'.$status.'.title') }}
                </p>
                <p class="mt-1 text-sm text-text-muted">
                    {{ __('member_dashboard.invoices.empty.'.$status.'.body') }}
                </p>
            </div>
        @else
            <ul class="space-y-3">
                @foreach ($invoices as $invoice)
                    @php
                        $tone = MemberInvoiceState::tone($invoice['state']);
                        $accent = match ($tone) {
                            'warning' => 'border-l-status-warning',
                            'brand' => 'border-l-brand-primary',
                            'danger' => 'border-l-status-danger',
                            'success' => 'border-l-status-success',
                            default => 'border-l-border',
                        };
                    @endphp
                    <li class="border border-border border-l-[3px] {{ $accent }} bg-surface-alt">
                        <div class="flex flex-col gap-4 p-4 md:flex-row md:items-center md:justify-between md:gap-6">
                            <div class="min-w-0 space-y-1.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-xs font-semibold uppercase tracking-wide text-text-muted">{{ $invoice['reference'] }}</span>
                                    <x-you.invoice-status :state="$invoice['state']" />
                                </div>

                                <p class="text-xl font-bold text-text">NPR {{ number_format($invoice['amount'], 2) }}</p>

                                <p class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-text-muted">
                                    <span>{{ __('member_dashboard.invoices.col.issued') }} {{ $invoice['issued_at'] ?? '—' }}</span>
                                    @if ($invoice['due_at'])
                                        <span aria-hidden="true">·</span>
                                        <span @class(['font-semibold text-status-danger' => $invoice['is_overdue']])>
                                            {{ $invoice['is_overdue'] ? __('member_dashboard.invoices.overdue_on', ['date' => $invoice['due_at']]) : __('member_dashboard.invoices.due_on', ['date' => $invoice['due_at']]) }}
                                        </span>
                                    @endif
                                    @if ($invoice['payment_method'])
                                        <span aria-hidden="true">·</span>
                                        <span>{{ $invoice['payment_method'] }}</span>
                                    @endif
                                </p>

                                {{-- The state's own one-liner. Same source of truth as the
                                     detail page, so the two never contradict each other. --}}
                                @if ($invoice['state'] === MemberInvoiceState::UNDER_REVIEW)
                                    <p class="text-xs text-text">
                                        {{ __('member_dashboard.invoices.review.submitted_on', ['date' => $invoice['submitted_at'] ?? '—']) }}
                                    </p>
                                @elseif ($invoice['state'] === MemberInvoiceState::REJECTED && $invoice['review_notes'])
                                    <p class="text-xs text-text">
                                        <span class="font-semibold text-status-danger">{{ __('member_dashboard.invoices.rejected.reason_label') }}</span>
                                        {{ $invoice['review_notes'] }}
                                    </p>
                                @elseif ($invoice['state'] === MemberInvoiceState::SETTLED && ($invoice['marked_paid_at'] ?? $invoice['paid_at']))
                                    <p class="text-xs text-text">
                                        {{ __('member_dashboard.invoices.settled.paid_on', ['date' => $invoice['marked_paid_at'] ?? $invoice['paid_at']]) }}
                                    </p>
                                @elseif ($invoice['state'] === MemberInvoiceState::VOIDED && $invoice['voided_reason'])
                                    <p class="text-xs text-text-muted">{{ $invoice['voided_reason'] }}</p>
                                @endif
                            </div>

                            {{-- CTA column. `cta` comes from MemberInvoiceState — an invoice
                                 whose slip is already under review offers NOTHING here. --}}
                            <div class="flex shrink-0 flex-wrap items-center gap-2 md:justify-end">
                                @if ($invoice['cta'] === MemberInvoiceState::CTA_SUBMIT)
                                    <a href="{{ route('dashboard.payments.show', $invoice['id']) }}#pay" class="btn-primary w-full px-4 py-2 text-xs md:w-auto">
                                        {{ __('member_dashboard.invoices.submit_payment') }}
                                    </a>
                                @elseif ($invoice['cta'] === MemberInvoiceState::CTA_RESUBMIT)
                                    <a href="{{ route('dashboard.payments.show', $invoice['id']) }}#pay" class="btn-primary w-full px-4 py-2 text-xs md:w-auto">
                                        {{ __('member_dashboard.invoices.resubmit_payment') }}
                                    </a>
                                @endif

                                <a href="{{ route('dashboard.payments.show', $invoice['id']) }}" class="btn-secondary w-full px-4 py-2 text-xs md:w-auto">
                                    {{ __('member_dashboard.invoices.view_details') }}
                                </a>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>

            <x-pagination.summary :paginator="$invoices" class="mt-4 border-t border-border pt-4" />
        @endif
    </div>

    {{-- NOTE: this <script> lives INSIDE the component's single root <section>.
         A Livewire 3 component view must have exactly ONE root element — hoisting
         it out would make the view double-rooted and break the component. --}}
    @once
    {{-- Keyboard support for the tab strip (WAI-ARIA tabs, MANUAL activation:
         arrows move focus, Enter/Space activates). Manual rather than automatic
         because activating a tab is a Livewire round trip — arrowing across the
         strip must not fire four network requests.

         Vanilla JS + delegation on `document`, so it survives every Livewire DOM
         morph without re-binding (and so it works on the public "You" layout,
         which loads no Alpine of its own). --}}
    <script>
        (function () {
            if (window.__youInvoiceTabsBound) return;
            window.__youInvoiceTabsBound = true;

            document.addEventListener('keydown', function (event) {
                var tab = event.target.closest('[data-invoice-tabs] [role="tab"]');
                if (!tab) return;

                var keys = ['ArrowRight', 'ArrowLeft', 'Home', 'End'];
                if (keys.indexOf(event.key) === -1) return;

                var strip = tab.closest('[data-invoice-tabs]');
                var tabs = Array.prototype.slice.call(strip.querySelectorAll('[role="tab"]'));
                var index = tabs.indexOf(tab);
                var next = index;

                if (event.key === 'ArrowRight') next = (index + 1) % tabs.length;
                if (event.key === 'ArrowLeft') next = (index - 1 + tabs.length) % tabs.length;
                if (event.key === 'Home') next = 0;
                if (event.key === 'End') next = tabs.length - 1;

                event.preventDefault();

                // Roving tabindex: only the focused tab is in the tab order.
                tabs.forEach(function (item) { item.setAttribute('tabindex', '-1'); });
                tabs[next].setAttribute('tabindex', '0');
                tabs[next].focus();
            });
        })();
    </script>
    @endonce
</section>
