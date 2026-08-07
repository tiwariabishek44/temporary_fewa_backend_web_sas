<div
    data-document-modal
    class="fixed inset-0 z-[80] hidden items-center justify-center p-6"
    role="dialog"
    aria-modal="true"
    aria-labelledby="document-modal-title"
    tabindex="-1"
>
    <div data-document-modal-backdrop class="absolute inset-0 bg-black/60"></div>
    <div class="relative z-[81] mx-auto w-full max-w-5xl rounded-2xl border border-border bg-white shadow-2xl">
        <div class="flex items-start justify-between border-b border-border px-6 py-4">
            <div>
                <h2 id="document-modal-title" data-document-modal-title class="text-lg font-semibold text-text"></h2>
                <p class="mt-1 text-xs text-text-muted">{{ __('documents.preview.subtitle') }}</p>
            </div>
            <button
                type="button"
                class="ml-4 inline-flex h-10 w-10 items-center justify-center rounded-full border border-border text-text transition hover:border-brand-primary hover:text-brand-primary"
                data-document-modal-close
                aria-label="{{ __('documents.preview.close') }}"
            >
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
        <div class="max-h-[75vh] overflow-hidden px-6 pb-6 pt-4">
            <iframe
                data-document-modal-frame
                class="h-[70vh] w-full rounded-xl border border-border"
                title="{{ __('documents.preview.frame_title') }}"
            ></iframe>
            <div class="mt-4 flex items-center justify-between gap-3 text-sm">
                <p class="text-xs text-text-muted">{{ __('documents.preview.download_hint') }}</p>
                <a
                    data-document-modal-download
                    href="#"
                    target="_blank"
                    rel="noopener"
                    class="inline-flex items-center gap-2 rounded-lg border border-border px-4 py-2 text-sm font-semibold text-brand-primary transition hover:border-brand-primary hover:bg-brand-primary/5"
                >
                    {{ __('documents.preview.download_button') }}
                </a>
            </div>
        </div>
    </div>
</div>
