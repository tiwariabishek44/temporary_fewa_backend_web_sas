@php
    use App\Support\Settings\Settings;
    use Illuminate\Support\Facades\Storage;

    $locale = app()->getLocale();
    $pick = static function (string $base) use ($locale) {
        $en = Settings::get($base.'_en');
        $ne = Settings::get($base.'_ne');

        return $locale === 'ne' ? ($ne ?: $en) : ($en ?: $ne);
    };

    // qr_image_path is stored as a RELATIVE disk path (not a baked URL) so it
    // survives a canonical/custom-domain switch — resolve it to a URL here, at
    // read time. Legacy rows that hold an absolute URL pass through unchanged.
    $qrPath = Settings::get('payment.qr_image_path');
    $qrSrc = filled($qrPath)
        ? (filter_var($qrPath, FILTER_VALIDATE_URL) ? $qrPath : Storage::disk('public')->url($qrPath))
        : null;

    $bank = $pick('payment.bank_details');
    $esewa = $pick('payment.esewa_details');
    $instructions = $pick('payment.instructions');

    $hasAny = filled($qrSrc) || filled($bank) || filled($esewa) || filled($instructions);
@endphp

@if ($hasAny)
    <div class="rounded-2xl border border-brand-primary/20 bg-brand-primary/5 p-5 shadow-sm">
        <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('payments.org_qr.title') }}</p>
        <p class="mt-1 text-sm text-text-muted">{{ __('payments.org_qr.subtitle') }}</p>

        <div class="mt-4 flex flex-col gap-4">
            @if (filled($qrSrc))
                {{-- Full-width clickable QR: spans the card, capped + centered on large screens. --}}
                <a
                    href="{{ $qrSrc }}"
                    target="_blank"
                    rel="noopener"
                    class="mx-auto block w-full max-w-[400px] overflow-hidden rounded-xl border border-border bg-white p-3"
                >
                    <img
                        src="{{ $qrSrc }}"
                        alt="{{ __('payments.org_qr.qr_alt') }}"
                        class="mx-auto block h-auto w-full object-contain"
                    >
                </a>

                {{-- Download QR (plain <a download>, no JS — same-origin via Storage url). --}}
                <a
                    href="{{ $qrSrc }}"
                    download="payment-qr.png"
                    class="mx-auto inline-flex items-center gap-2 rounded-xl bg-brand-primary px-4 py-2 text-sm font-medium text-white shadow-sm transition hover:opacity-90"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="h-4 w-4" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                    </svg>
                    {{ __('payments.org_qr.download') }}
                </a>
            @endif

            @if (filled($bank) || filled($esewa) || filled($instructions))
                <div class="space-y-3 text-sm">
                    @if (filled($bank))
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('payments.org_qr.bank_heading') }}</p>
                            <p class="mt-0.5 whitespace-pre-line text-text">{{ $bank }}</p>
                        </div>
                    @endif

                    @if (filled($esewa))
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('payments.org_qr.esewa_heading') }}</p>
                            <p class="mt-0.5 whitespace-pre-line text-text">{{ $esewa }}</p>
                        </div>
                    @endif

                    @if (filled($instructions))
                        <p class="whitespace-pre-line text-xs text-text-muted">{{ $instructions }}</p>
                    @endif
                </div>
            @endif
        </div>
    </div>
@endif
