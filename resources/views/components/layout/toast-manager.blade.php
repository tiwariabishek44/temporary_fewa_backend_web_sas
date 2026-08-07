@php
    $toastTranslations = [
        'genericError' => __('js.toast.generic_error'),
        'sessionExpired' => __('js.toast.session_expired'),
        'sessionRefreshed' => __('js.toast.session_refreshed'),
        'networkError' => __('js.toast.network_error'),
        'httpStatus' => __('js.toast.http_status'),
    ];
@endphp

<div
    data-toast-root
    aria-live="polite"
    aria-atomic="true"
    class="pointer-events-none fixed inset-0 z-[100] flex flex-col gap-4 px-4 py-6 sm:items-end sm:justify-start sm:gap-3 sm:px-6 sm:py-8"
    data-toast-translations='@json($toastTranslations)'
>
    <template data-toast-template>
        <div
            class="pointer-events-auto flex w-full max-w-sm overflow-hidden rounded-2xl bg-white/95 shadow-xl ring-1 ring-border/40 backdrop-blur transition duration-300"
            data-toast
            role="status"
        >
            <div data-toast-accent class="w-1 bg-brand-primary"></div>
            <div class="flex flex-1 items-start gap-3 px-4 py-4">
                <div data-toast-icon class="flex h-9 w-9 items-center justify-center rounded-xl text-xl"></div>
                <div class="flex-1 space-y-1">
                    <p data-toast-message class="text-sm font-semibold text-text"></p>
                    <p data-toast-detail class="text-xs text-text-muted"></p>
                </div>
                <button
                    type="button"
                    class="inline-flex h-7 w-7 flex-shrink-0 items-center justify-center rounded-full text-text-muted transition hover:bg-surface hover:text-text focus:outline-none focus-visible:ring focus-visible:ring-brand-primary/40"
                    data-toast-close
                >
                    <span class="sr-only">{{ __('common.close_toast') }}</span>
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" class="h-4 w-4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M18 6 6 18" />
                    </svg>
                </button>
            </div>
        </div>
    </template>
    <div data-toast-stack class="flex flex-col items-stretch gap-3 sm:w-full sm:max-w-md"></div>
</div>
