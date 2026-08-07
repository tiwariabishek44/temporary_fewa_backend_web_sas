<form wire:submit.prevent="import" class="space-y-6">
    <div></div>

    <div class="space-y-3">
        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
            {{ __('membership.admin.members.import.file_label') }}
        </label>
        <input type="file" wire:model="importFile"
            class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
        @error('importFile')
            <p class="text-xs text-status-danger">{{ $message }}</p>
        @enderror
        <p class="text-xs text-text-muted">{{ __('membership.admin.members.import.file_help') }}</p>
    </div>

    <div class="flex flex-wrap items-center gap-3">
        <button type="button" wire:click="downloadSample('csv')"
            class="inline-flex items-center gap-2 border border-border px-3 py-2 text-xs font-semibold text-text transition hover:border-brand-primary hover:text-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            {{ __('membership.admin.members.import.sample_csv') }}
        </button>
        <button type="button" wire:click="downloadSample('xlsx')"
            class="inline-flex items-center gap-2 border border-border px-3 py-2 text-xs font-semibold text-text transition hover:border-brand-primary hover:text-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            {{ __('membership.admin.members.import.sample_xlsx') }}
        </button>
    </div>

    @if ($statusMessage)
        <div class="border border-brand-primary/30 bg-brand-primary/5 px-3 py-2 text-sm text-brand-primary">
            {{ $statusMessage }}
            @if ($lastBatchId)
                <a href="{{ route('admin.members.import.documents', $lastBatchId) }}"
                    class="ml-2 inline-flex items-center gap-1 font-semibold underline hover:no-underline">
                    {{ __('membership.admin.members.import.upload_documents_for_batch') }}
                </a>
            @endif
        </div>
    @endif

    <div class="flex items-center justify-end gap-3">
        <button type="submit"
            class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
            wire:loading.attr="disabled">
            <span wire:loading.remove>{{ __('membership.admin.members.import.submit') }}</span>
            <span wire:loading>{{ __('membership.admin.members.import.uploading') }}</span>
        </button>
    </div>

    <div wire:loading.flex wire:target="importFile,import"
        class=" border border-dashed border-brand-primary/40 bg-brand-primary/5 px-3 py-2 text-xs text-brand-primary">
        {{ __('membership.admin.members.import.processing') }}
    </div>
</form>
