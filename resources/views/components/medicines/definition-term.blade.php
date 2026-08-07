{{--
    One glossary term, as a CSS-only accordion row.

    <details>/<summary> — NOT Alpine. Public pages get no Alpine (the layout ships
    only @vite(app.js) and Alpine boots via Livewire, which no public page
    renders), so x-data/x-show here would render a permanently-closed accordion
    with no error. Native <details> also means: works with JS off, expands for
    Ctrl+F in Chrome, and prints open (see the print rule in definitions.blade.php).

    The chevron rotation and marker reset live in that same page's inline <style>
    block — inline in the BODY, because @push('head') from the body is dropped.

    BILINGUAL: read content ONLY through localized*(). `$term->name` is now the
    raw JSON base ({"en": "…"}) and would render as "Array". localized*() falls
    back to English when the Nepali is missing — which is the table's shipping
    state, so on /ne EVERY term takes that path today. A blank cell here is the
    single failure this feature exists to prevent.
--}}
@props(['term'])

@php
    $example = $term->localizedExample();
    $exampleExplained = $term->localizedExampleExplained();
@endphp

<details class="def-term group rounded-2xl border border-border bg-white shadow-lg shadow-slate-900/5 transition hover:border-brand-primary/50"
         data-glossary-term
         data-glossary-group="{{ $term->group }}">
    <summary class="flex items-center justify-between gap-4 rounded-2xl px-6 py-5">
        <h3 class="font-display text-lg font-semibold text-text">{{ $term->localizedName() }}</h3>

        {{-- A plus that rotates 45° into a cross when open. --}}
        <span class="def-chevron flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand-primary/10 text-brand-primary" aria-hidden="true">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14" />
            </svg>
        </span>
    </summary>

    <div class="def-body border-t border-border px-6 pb-6 pt-5">
        <p class="text-base leading-relaxed text-text">{{ $term->localizedExplanation() }}</p>

        @if ($example)
            <div class="mt-5 rounded-xl bg-surface p-4">
                <p class="text-xs font-semibold uppercase tracking-wider text-text-muted">
                    {{ __('medicines.definitions.example') }}
                </p>
                <p class="mt-1 font-semibold text-text">{{ $example }}</p>

                @if ($exampleExplained)
                    <p class="mt-3 text-xs font-semibold uppercase tracking-wider text-text-muted">
                        {{ __('medicines.definitions.example_explained') }}
                    </p>
                    <p class="mt-1 text-sm leading-relaxed text-text-muted">{{ $exampleExplained }}</p>
                @endif
            </div>
        @endif
    </div>
</details>
