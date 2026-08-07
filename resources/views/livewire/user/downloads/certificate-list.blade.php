<section class="space-y-6">
    <header></header>

    @if (empty($certificates))
        <div class="rounded-2xl border border-dashed border-border bg-surface px-4 py-12 text-center text-sm text-text-muted">
            {{ __('Certificates will appear here once issued.') }}
        </div>
    @else
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($certificates as $certificate)
                <div class="rounded-2xl border border-border bg-white p-6 shadow-sm">
                    <p class="text-sm font-semibold text-text">{{ __('Serial') }}: {{ $certificate['serial'] }}</p>
                    <p class="mt-2 text-xs text-text-muted">{{ __('Issued on') }} {{ $certificate['issued_at'] }}</p>
                    <p class="mt-1 text-xs text-text-muted">{{ ucfirst($certificate['status']) }}</p>
                    <a href="{{ $certificate['download_route'] }}" class="mt-4 inline-flex items-center justify-center rounded-xl border border-brand-primary px-4 py-2 text-sm font-semibold text-brand-primary transition hover:bg-brand-primary/10">
                        {{ __('Download') }}
                    </a>
                </div>
            @endforeach
        </div>
    @endif
</section>
