@props([
    'paginator',
])

@php
    $from = $paginator->firstItem();
    $to = $paginator->lastItem();
    $total = $paginator->total();
@endphp

<div {{ $attributes->class(['flex flex-col gap-3 md:flex-row md:items-center md:justify-between']) }}>
    <p class="text-sm text-text-muted">
        {{ __('pagination.showing', [
            'from' => $from !== null ? number_format($from) : 0,
            'to' => $to !== null ? number_format($to) : ($from !== null ? number_format($from) : 0),
            'total' => number_format($total),
        ]) }}
    </p>
    <div class="w-full md:w-auto">
        {{ $paginator->onEachSide(1)->links('vendor.pagination.tailwind') }}
    </div>
</div>
