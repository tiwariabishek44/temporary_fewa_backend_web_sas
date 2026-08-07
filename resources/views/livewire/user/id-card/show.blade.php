{{--
    Member-facing ID card (/dashboard/id-card).

    FIVE MUTUALLY-EXCLUSIVE BRANCHES, driven by $state (see App\Livewire\User\
    IdCard\Show): ready | preparing | unavailable | preview | none. The labelled
    PREVIEW must never render beside a real card — hence the strict @if/@elseif
    chain rather than independent blocks.

    NO ALPINE. This is a member surface; the layout ships no Alpine, so x-data /
    x-on would silently no-op. Everything here is plain markup — the card faces
    are <img> tags pointed at a streaming route, and Download is a native
    Content-Disposition anchor. No JS at all.

    The face URLs carry NO identifier (/dashboard/id-card/front|back): the issue
    is resolved from auth on the server. They carry a ?v={id}-{updated_at}
    cache-buster because a regenerate refreshes the member's issue row IN PLACE
    (stable id), so the URL alone would otherwise serve a stale cached card.
--}}
<div class="mx-auto w-full max-w-md px-1 py-2">
    @if ($state === 'ready')
        {{-- The REAL, admin-issued card: the rendered PNG faces, byte-identical
             to what the office prints and what /verify/id-card resolves. --}}
        <section aria-label="{{ __('id_card.title') }}" class="space-y-4">
            <header class="text-center">
                <h1 class="text-lg font-semibold text-text">{{ __('id_card.card.title') }}</h1>
                @if (! empty($card['validity_label']))
                    <p class="mt-1 text-xs text-text-muted">{{ $card['validity_label'] }}</p>
                @endif
            </header>

            {{-- Front face --}}
            <figure class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">
                <img
                    src="{{ $card['front_url'] }}"
                    alt="{{ __('id_card.card.front') }}"
                    class="block w-full"
                >
                <figcaption class="flex items-center justify-between gap-3 border-t border-border px-4 py-3">
                    <span class="text-xs font-semibold uppercase tracking-[0.12em] text-text-muted">
                        {{ __('id_card.card.front') }}
                    </span>
                    <a
                        href="{{ $card['front_download_url'] }}"
                        download
                        class="inline-flex items-center gap-1.5 rounded-lg bg-brand-primary px-3 py-1.5 text-xs font-semibold text-white transition hover:opacity-90"
                    >
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-4 w-4" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-6L12 15m0 0 4.5-4.5M12 15V3" />
                        </svg>
                        {{ __('id_card.card.download_front') }}
                    </a>
                </figcaption>
            </figure>

            {{-- Back face — omitted entirely for front-only templates. --}}
            @if (! empty($card['back_url']))
                <figure class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm">
                    <img
                        src="{{ $card['back_url'] }}"
                        alt="{{ __('id_card.card.back') }}"
                        class="block w-full"
                    >
                    <figcaption class="flex items-center justify-between gap-3 border-t border-border px-4 py-3">
                        <span class="text-xs font-semibold uppercase tracking-[0.12em] text-text-muted">
                            {{ __('id_card.card.back') }}
                        </span>
                        <a
                            href="{{ $card['back_download_url'] }}"
                            download
                            class="inline-flex items-center gap-1.5 rounded-lg bg-brand-primary px-3 py-1.5 text-xs font-semibold text-white transition hover:opacity-90"
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-4 w-4" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-6L12 15m0 0 4.5-4.5M12 15V3" />
                            </svg>
                            {{ __('id_card.card.download_back') }}
                        </a>
                    </figcaption>
                </figure>
            @endif

            <div class="space-y-2 text-center">
                @if (! empty($card['serial']))
                    <p class="text-xs text-text-muted">
                        {{ __('id_card.card.serial') }}
                        <span class="font-mono font-semibold text-text">{{ $card['serial'] }}</span>
                    </p>
                @endif
                @if (! empty($card['verification_url']))
                    <p class="text-xs text-text-muted">
                        {{ __('id_card.verify_hint') }}
                        <a href="{{ $card['verification_url'] }}" class="break-all font-medium text-brand-primary underline">
                            {{ $card['verification_url'] }}
                        </a>
                    </p>
                @endif
            </div>
        </section>
    @elseif ($state === 'preparing')
        {{-- Render queued/running. Poll so the finished card replaces this block
             on its own — the member never has to know to refresh. --}}
        <section
            wire:poll.5s
            class="mx-auto max-w-sm rounded-2xl border border-dashed border-border bg-white p-8 text-center shadow-sm"
            aria-live="polite"
        >
            <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-full bg-brand-primary/10 text-brand-primary">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" class="h-7 w-7 animate-spin" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                </svg>
            </div>
            <h1 class="text-lg font-semibold text-text">{{ __('id_card.preparing.title') }}</h1>
            <p class="mt-2 text-sm text-text-muted">{{ __('id_card.preparing.body') }}</p>
        </section>
    @elseif ($state === 'unavailable')
        {{-- Render failed, OR ready-but-the-bytes-are-gone. Deliberately NEUTRAL:
             failure_reason / render_error carry ImagickException text and absolute
             font paths and are never rendered to a member. --}}
        <section class="mx-auto max-w-sm rounded-2xl border border-dashed border-border bg-white p-8 text-center shadow-sm">
            <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-full bg-brand-primary/10 text-brand-primary">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" class="h-7 w-7" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75A2.25 2.25 0 0 1 6 4.5h12a2.25 2.25 0 0 1 2.25 2.25v10.5A2.25 2.25 0 0 1 18 19.5H6a2.25 2.25 0 0 1-2.25-2.25V6.75Zm3 3.75a1.5 1.5 0 1 1 3 0 1.5 1.5 0 0 1-3 0Zm6 .75h4.5m-4.5 3h4.5m-9 3h9" />
                </svg>
            </div>
            <h1 class="text-lg font-semibold text-text">{{ __('id_card.unavailable.title') }}</h1>
            <p class="mt-2 text-sm text-text-muted">{{ __('id_card.unavailable.body') }}</p>
        </section>
    @elseif ($state === 'preview' && $preview)
        {{-- Verified member, no issue yet. The hand-built lookalike, BADGED as a
             preview so it can never be mistaken for the official card. Mutually
             exclusive with the `ready` branch above. --}}
        <div class="mb-3 flex items-center justify-center gap-2">
            <span class="inline-flex items-center rounded-full border border-border bg-surface-alt px-3 py-1 text-[11px] font-bold uppercase tracking-[0.14em] text-text-muted">
                {{ __('id_card.preview.badge') }}
            </span>
        </div>

        <section
            class="overflow-hidden rounded-2xl border border-dashed border-border bg-white shadow-sm"
            aria-label="{{ __('id_card.preview.title') }}"
        >
            {{-- Header band --}}
            <header class="flex items-center gap-3 bg-brand-primary px-5 py-4 text-white">
                <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-white/15 text-lg" aria-hidden="true">
                    &#10003;
                </span>
                <span class="leading-tight">
                    <span class="block text-[11px] font-semibold uppercase tracking-[0.22em] text-white/75">
                        {{ __('id_card.header.membership') }}
                    </span>
                    <span class="block text-lg font-bold uppercase tracking-[0.12em]">
                        {{ __('id_card.header.id_card') }}
                    </span>
                </span>
            </header>

            {{-- Photo --}}
            <div class="flex justify-center pt-6">
                <div class="flex h-40 w-36 items-center justify-center overflow-hidden border-4 border-brand-primary/70 bg-surface text-4xl text-text-muted">
                    @if (! empty($preview['photo_url']))
                        <img src="{{ $preview['photo_url'] }}" alt="{{ $preview['name'] }}" class="h-full w-full object-cover">
                    @else
                        <span aria-hidden="true">&#9787;</span>
                    @endif
                </div>
            </div>

            {{-- Name + type --}}
            <div class="px-6 pt-4 text-center">
                <h1 class="text-2xl font-bold leading-tight text-brand-primary">{{ $preview['name'] }}</h1>
                @if (! empty($preview['type_label']))
                    <p class="mt-2">
                        <span class="inline-block rounded-md bg-brand-primary px-3 py-1 text-[11px] font-semibold uppercase tracking-[0.14em] text-white">
                            {{ $preview['type_label'] }}
                        </span>
                    </p>
                @endif
            </div>

            {{-- Detail rows --}}
            <dl class="space-y-3 px-6 pb-2 pt-5 text-left">
                <div class="flex items-start gap-3">
                    <dt class="w-24 shrink-0 pt-0.5 text-[11px] font-semibold uppercase tracking-[0.1em] text-brand-primary">
                        {{ __('id_card.fields.member_id') }}
                    </dt>
                    <dd class="flex-1 break-words text-sm font-medium text-text">{{ $preview['code'] }}</dd>
                </div>
                @if (! empty($preview['address']))
                    <div class="flex items-start gap-3">
                        <dt class="w-24 shrink-0 pt-0.5 text-[11px] font-semibold uppercase tracking-[0.1em] text-brand-primary">
                            {{ __('id_card.fields.address') }}
                        </dt>
                        <dd class="flex-1 break-words text-sm text-text">{{ $preview['address'] }}</dd>
                    </div>
                @endif
                @if (! empty($preview['phone']))
                    <div class="flex items-start gap-3">
                        <dt class="w-24 shrink-0 pt-0.5 text-[11px] font-semibold uppercase tracking-[0.1em] text-brand-primary">
                            {{ __('id_card.fields.phone') }}
                        </dt>
                        <dd class="flex-1 break-words text-sm text-text">{{ $preview['phone'] }}</dd>
                    </div>
                @endif
                @if (! empty($preview['email']))
                    <div class="flex items-start gap-3">
                        <dt class="w-24 shrink-0 pt-0.5 text-[11px] font-semibold uppercase tracking-[0.1em] text-brand-primary">
                            {{ __('id_card.fields.email') }}
                        </dt>
                        <dd class="flex-1 break-words text-sm text-text">{{ $preview['email'] }}</dd>
                    </div>
                @endif
            </dl>

            {{-- Footer: validity + QR --}}
            <footer class="mt-3 flex items-center gap-4 bg-brand-primary px-5 py-5 text-white">
                <div class="min-w-0 flex-1">
                    <span class="block text-[11px] font-semibold uppercase tracking-[0.2em] text-white/75">
                        {{ __('id_card.validity.label') }}
                    </span>
                    <span class="mt-1 block text-base font-semibold">{{ $preview['validity_label'] }}</span>
                    @if ($preview['has_code'])
                        <span class="mt-1 block break-all text-[11px] tracking-[0.12em] text-white/65">{{ $preview['code'] }}</span>
                    @endif
                </div>
                <div class="shrink-0 rounded-lg bg-white p-2">
                    <img src="{{ $preview['qr_data_uri'] }}" alt="{{ __('id_card.qr_alt') }}" class="block h-24 w-24">
                </div>
            </footer>
        </section>

        {{-- Preview disclaimer + verify link --}}
        <div class="mt-4 space-y-3 text-center">
            <p class="text-sm font-semibold text-text">{{ __('id_card.preview.title') }}</p>
            <p class="text-xs text-text-muted">{{ __('id_card.preview.body') }}</p>
            <p class="text-xs text-text-muted">
                {{ __('id_card.verify_hint') }}
                <a href="{{ $preview['verification_url'] }}" class="break-all font-medium text-brand-primary underline">
                    {{ $preview['verification_url'] }}
                </a>
            </p>
        </div>
    @else
        {{-- Not verified and no card. Friendly backstop — never a 403/500. --}}
        <section class="mx-auto max-w-sm rounded-2xl border border-dashed border-border bg-white p-8 text-center shadow-sm">
            <div class="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-full bg-brand-primary/10 text-brand-primary">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" class="h-7 w-7" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75A2.25 2.25 0 0 1 6 4.5h12a2.25 2.25 0 0 1 2.25 2.25v10.5A2.25 2.25 0 0 1 18 19.5H6a2.25 2.25 0 0 1-2.25-2.25V6.75Zm3 3.75a1.5 1.5 0 1 1 3 0 1.5 1.5 0 0 1-3 0Zm6 .75h4.5m-4.5 3h4.5m-9 3h9" />
                </svg>
            </div>
            <h1 class="text-lg font-semibold text-text">{{ __('id_card.not_verified.title') }}</h1>
            <p class="mt-2 text-sm text-text-muted">{{ __('id_card.not_verified.body') }}</p>
            <a href="{{ route('dashboard.profile.index') }}"
               class="mt-5 inline-flex items-center justify-center rounded-xl bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:opacity-90">
                {{ __('id_card.not_verified.cta') }}
            </a>
        </section>
    @endif
</div>
