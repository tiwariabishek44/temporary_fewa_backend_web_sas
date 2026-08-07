{{--
    Wizard action bar (Back + Continue/Submit).

    Inputs:
      $continueAction  (string)  wire:click target for the primary button
      $continueLabel   (string)  primary button label
      $showBack        (bool)    render the Back button
      $backAction      (string)  wire:click target for Back (default 'previousStep')
      $loadingOnContinue (bool)  show a spinner + disable while the primary action runs

    Behaviour:
      - Desktop (sm+): inline row inside the card — Back left, primary right.
      - Mobile (<sm):  sticky bottom bar pinned to the viewport, primary full-width,
                       ≥44px tap targets, safe-area aware. The layout reserves
                       bottom padding (pb-28) so content is never hidden behind it.
--}}
@php
    $showBack ??= true;
    $backAction ??= 'previousStep';
    $loadingOnContinue ??= false;
@endphp

<div class="fixed inset-x-0 bottom-0 z-30 flex items-center gap-3 border-t border-border bg-surface px-4 py-3 shadow-[0_-8px_24px_-12px_rgba(15,23,42,0.18)] sm:static sm:mt-2 sm:justify-between sm:border-0 sm:bg-transparent sm:p-0 sm:pt-2 sm:shadow-none"
     style="padding-bottom: calc(env(safe-area-inset-bottom) + 0.75rem);">
    @if ($showBack)
        <button type="button"
                wire:click="{{ $backAction }}"
                class="btn btn-secondary shrink-0 sm:w-auto">
            <i class="ph ph-arrow-left" aria-hidden="true"></i>
            <span>{{ __('registration.actions.back_previous') }}</span>
        </button>
    @else
        {{-- Keep the primary button right-aligned on desktop when there is no Back. --}}
        <span class="hidden sm:block"></span>
    @endif

    <button type="button"
            wire:click="{{ $continueAction }}"
            @if ($loadingOnContinue) wire:loading.attr="disabled" wire:target="{{ $continueAction }}" @endif
            class="btn-primary flex-1 justify-center sm:flex-none">
        @if ($loadingOnContinue)
            <span wire:loading.remove wire:target="{{ $continueAction }}" class="inline-flex items-center gap-2">{{ $continueLabel }}</span>
            <span wire:loading wire:target="{{ $continueAction }}" class="inline-flex items-center gap-2">
                <i class="ph ph-circle-notch animate-spin" aria-hidden="true"></i>
                {{ __('registration.actions.processing') }}
            </span>
        @else
            {{ $continueLabel }}
        @endif
    </button>
</div>
