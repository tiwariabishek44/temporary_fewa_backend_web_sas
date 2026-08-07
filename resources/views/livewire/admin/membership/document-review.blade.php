<div class="space-y-3 border border-border bg-white p-4 shadow-sm">
    <div class="flex items-center justify-between">
        <div>
            <h3 class="text-sm font-semibold text-text">{{ $document->documentType?->name_en ?? __('membership.documents.untyped_label') }}</h3>
            <p class="text-xs text-text-muted">{{ $document->original_name }}</p>
        </div>
        <span class=" bg-surface px-3 py-1 text-xs font-semibold text-brand-primary">
            {{ __('membership.documents.status.'.$document->status) }}
        </span>
    </div>

    @php
        $previewUrl = URL::signedRoute('files.private', ['path' => $document->filepath, 'preview' => 1]);
        $downloadUrl = URL::signedRoute('files.private', ['path' => $document->filepath]);
        $documentTitle = app()->getLocale() === 'ne'
            ? ($document->documentType?->name_ne ?? $document->documentType?->name_en ?? __('membership.documents.untyped_label'))
            : ($document->documentType?->name_en ?? __('membership.documents.untyped_label'));
    @endphp
    <div class="flex flex-wrap items-center gap-3 text-xs text-text-muted">
        <button
            type="button"
            class="inline-flex items-center gap-2 font-semibold text-brand-primary hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary/60"
            data-document-preview-trigger
            data-document-preview-url="{{ $previewUrl }}"
            data-document-preview-download="{{ $downloadUrl }}"
            data-document-preview-title="{{ $documentTitle }}"
        >
            {{ __('membership.request.view_document') }}
        </button>
        <a href="{{ $downloadUrl }}" class="text-brand-primary hover:underline">
            {{ __('membership.request.download_document') }}
        </a>
    </div>

    <div class="grid gap-3 md:grid-cols-2">
        <div class="space-y-1">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.documents.form.status') }}</label>
            <x-admin.select wire:model="status"
                class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="pending">{{ __('membership.documents.status.pending') }}</option>
                <option value="approved">{{ __('membership.documents.status.approved') }}</option>
                <option value="rejected">{{ __('membership.documents.status.rejected') }}</option>
            </x-admin.select>
            @error('status')
                <p class="text-xs text-status-danger">{{ $message }}</p>
            @enderror
        </div>
        <div class="space-y-1 md:col-span-2">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.documents.form.notes') }}</label>
            <textarea wire:model.defer="reviewNotes" rows="2"
                class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
            @error('reviewNotes')
                <p class="text-xs text-status-danger">{{ $message }}</p>
            @enderror
        </div>
    </div>

    <div class="flex justify-end">
        <button wire:click="save" type="button" class="btn-primary text-sm" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">{{ __('membership.documents.form.save_review') }}</button>
    </div>
</div>
