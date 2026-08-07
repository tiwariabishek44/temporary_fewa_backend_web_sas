{{--
    The ONE status pill for member-facing invoices.

    Rendered by BOTH the invoice list rows and the invoice detail page, from the
    same App\Support\Payments\MemberInvoiceState value — which is what guarantees
    the two surfaces can never disagree about an invoice.

    Colour vocabulary (one tone per state, never re-used for another meaning):
      warning → unpaid, your move
      brand   → under review, our move
      danger  → rejected
      success → paid
      neutral → voided / not issued yet

    Readability note: the tone colour is carried by a DOT + a tinted background,
    while the label stays `text-text`. Tenants can override --color-success /
    --color-danger to anything (per-tenant colour settings), so painting label
    text in a tenant token would be a contrast gamble on white; a dot never is.

    Tenant design tokens only. Sharp edges. No dark: variants.
--}}
@props([
    'state',
    'size' => 'sm',
])

@php
    use App\Support\Payments\MemberInvoiceState;

    $tone = MemberInvoiceState::tone($state);

    $box = match ($tone) {
        'warning' => 'border-status-warning/45 bg-status-warning/10',
        'brand' => 'border-brand-primary/45 bg-brand-primary/10',
        'danger' => 'border-status-danger/45 bg-status-danger/10',
        'success' => 'border-status-success/45 bg-status-success/10',
        default => 'border-border bg-surface',
    };

    $dot = match ($tone) {
        'warning' => 'bg-status-warning',
        'brand' => 'bg-brand-primary',
        'danger' => 'bg-status-danger',
        'success' => 'bg-status-success',
        default => 'bg-text-muted',
    };

    $sizing = $size === 'lg'
        ? 'gap-2 px-3 py-1.5 text-sm'
        : 'gap-1.5 px-2.5 py-1 text-xs';
@endphp

<span {{ $attributes->class(['inline-flex items-center border font-semibold text-text', $box, $sizing]) }}>
    <span class="inline-block h-1.5 w-1.5 shrink-0 rounded-full {{ $dot }}" aria-hidden="true"></span>
    <span>{{ __('member_dashboard.invoices.state.'.$state) }}</span>
</span>
