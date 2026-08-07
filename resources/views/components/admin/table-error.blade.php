@props([
    'retry' => '$refresh',
])

{{-- Inline error panel for list/table components whose data read failed. --}}
<div class="flex flex-col items-center justify-center gap-3 border border-status-danger/40 bg-status-danger/5 px-6 py-10 text-center">
    <x-icon name="nav-admin-support" class="text-3xl text-status-danger" />
    <p class="text-sm font-semibold text-text">{{ __('common.load_error_title') }}</p>
    <p class="text-xs text-text-muted">{{ __('common.load_error_body') }}</p>
    <button type="button" wire:click="{{ $retry }}"
            wire:loading.attr="disabled" wire:target="{{ $retry }}"
            class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary-600 disabled:cursor-wait disabled:opacity-75">
        <x-loading.button-spinner :target="$retry" />
        {{ __('common.retry') }}
    </button>
</div>
