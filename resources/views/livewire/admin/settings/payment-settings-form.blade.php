<div class="space-y-6">
    <form wire:submit.prevent="save" class="space-y-6" enctype="multipart/form-data">
        <div class="space-y-1">
            <h2 class="text-lg font-semibold text-text">{{ __('settings.payment.heading') }}</h2>
            <p class="text-sm text-text-muted">{{ __('settings.payment.subheading') }}</p>
        </div>

        {{-- QR image --}}
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-base font-semibold text-text">{{ __('settings.payment.sections.qr') }}</h3>
            @php
                // qrImagePath is a relative disk path; resolve to a URL for the
                // preview (legacy absolute URLs pass through unchanged).
                $qrPreview = $qrImagePath
                    ? (filter_var($qrImagePath, FILTER_VALIDATE_URL)
                        ? $qrImagePath
                        : \Illuminate\Support\Facades\Storage::disk('public')->url($qrImagePath))
                    : null;
            @endphp
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start">
                @if ($qrPreview)
                    <img src="{{ $qrPreview }}" alt="Payment QR" class="h-32 w-32 border border-border object-contain p-1">
                @endif
                <div class="flex-1 space-y-2">
                    <label class="block text-sm font-medium text-text">{{ __('settings.payment.fields.qr_image') }}</label>
                    <input
                        type="file"
                        wire:model="qrImage"
                        accept="image/*"
                        class="block w-full text-sm text-text file:mr-3 file:border file:border-border file:bg-surface file:px-3 file:py-1.5 file:text-sm file:text-text"
                    >
                    <p class="text-xs text-text-muted">{{ __('settings.payment.help.qr_image') }}</p>
                    <div wire:loading wire:target="qrImage" class="text-xs text-text-muted">{{ __('settings.payment.uploading') }}</div>
                    @error('qrImage')
                        <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </section>

        {{-- Bank details --}}
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-base font-semibold text-text">{{ __('settings.payment.sections.bank') }}</h3>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label class="mb-1 block text-sm font-medium text-text">{{ __('settings.payment.fields.bank_en') }}</label>
                    <textarea wire:model="bankDetailsEn" rows="4"
                        class="block w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-0"
                        placeholder="{{ __('settings.payment.placeholders.bank_en') }}"></textarea>
                    @error('bankDetailsEn')<p class="mt-1 text-xs text-status-danger">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-text">{{ __('settings.payment.fields.bank_ne') }}</label>
                    <textarea wire:model="bankDetailsNe" rows="4"
                        class="block w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-0"
                        placeholder="{{ __('settings.payment.placeholders.bank_ne') }}"></textarea>
                    @error('bankDetailsNe')<p class="mt-1 text-xs text-status-danger">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        {{-- eSewa details --}}
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-base font-semibold text-text">{{ __('settings.payment.sections.esewa') }}</h3>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label class="mb-1 block text-sm font-medium text-text">{{ __('settings.payment.fields.esewa_en') }}</label>
                    <textarea wire:model="esewaDetailsEn" rows="3"
                        class="block w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-0"
                        placeholder="{{ __('settings.payment.placeholders.esewa_en') }}"></textarea>
                    @error('esewaDetailsEn')<p class="mt-1 text-xs text-status-danger">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-text">{{ __('settings.payment.fields.esewa_ne') }}</label>
                    <textarea wire:model="esewaDetailsNe" rows="3"
                        class="block w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-0"
                        placeholder="{{ __('settings.payment.placeholders.esewa_ne') }}"></textarea>
                    @error('esewaDetailsNe')<p class="mt-1 text-xs text-status-danger">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        {{-- Instructions --}}
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-base font-semibold text-text">{{ __('settings.payment.sections.instructions') }}</h3>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label class="mb-1 block text-sm font-medium text-text">{{ __('settings.payment.fields.instructions_en') }}</label>
                    <textarea wire:model="instructionsEn" rows="3"
                        class="block w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-0"></textarea>
                    @error('instructionsEn')<p class="mt-1 text-xs text-status-danger">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-text">{{ __('settings.payment.fields.instructions_ne') }}</label>
                    <textarea wire:model="instructionsNe" rows="3"
                        class="block w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-0"></textarea>
                    @error('instructionsNe')<p class="mt-1 text-xs text-status-danger">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <div class="flex justify-end">
            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">{{ __('settings.payment.actions.save') }}</button>
        </div>
    </form>
</div>
