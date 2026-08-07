<div
    wire:init="loadStatus"
    wire:poll.300s="refreshStatus"
    wire:click="refreshStatus"
    @class([
        'flex items-center gap-2 rounded-full border px-3 py-1.5 text-xs font-medium cursor-pointer select-none transition-colors',
        'border-status-warning/40 bg-status-warning/10' => $connected && $lowBalance,
        'border-status-success/30 bg-status-success/10' => $connected && ! $lowBalance,
        'border-white/15 bg-white/5' => ! $connected,
    ])
    title="{{ $connected ? ($lowBalance ? __('SMS balance low – click to refresh') : __('SMS connected – click to refresh')) : __('SMS not connected – click to retry') }}"
>
    {{-- Status dot --}}
    <span class="relative flex h-2.5 w-2.5">
        @if ($loading)
            {{-- Loading spinner dot --}}
            <span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-white/40 animate-pulse"></span>
        @elseif ($connected && $lowBalance)
            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-status-warning opacity-75"></span>
            <span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-status-warning"></span>
        @elseif ($connected)
            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-status-success opacity-75"></span>
            <span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-status-success"></span>
        @else
            <span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-white/30"></span>
        @endif
    </span>

    {{-- Label --}}
    @if ($loading)
        <span class="text-white/40" wire:loading.class="opacity-50">SMS : ...</span>
    @elseif ($connected && $balancePoints !== null)
        <span class="{{ $lowBalance ? 'text-status-warning' : 'text-status-success' }}">SMS : {{ number_format($balancePoints) }} {{ __('pts') }}</span>
    @else
        <span class="text-white/50">SMS : {{ __('Not Connected') }}</span>
    @endif

    {{-- Subtle loading overlay on refresh --}}
    <span wire:loading wire:target="refreshStatus" class="text-white/30">
        <svg class="h-3 w-3 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
        </svg>
    </span>
</div>
