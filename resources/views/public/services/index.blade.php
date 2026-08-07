@extends('layouts.public')

@section('title', __('services.public_title'))

@php
    use Illuminate\Support\Str;

    $locale = app()->getLocale();
    $isNe   = $locale === 'ne';

    /**
     * Bilingual label helper: prefer the current-locale value, fall back to EN.
     */
    $label = function (?string $en, ?string $ne) use ($isNe): string {
        $val = $isNe ? ($ne ?: $en) : ($en ?: $ne);

        return (string) ($val ?? '');
    };

    /**
     * Strip trailing language-name parentheticals from a label.
     * Only removes: (English), (Nepali), (अंग्रेजी), (नेपाली) — case-insensitive
     * for the Latin variants.  Other parentheticals like "(NPR)" or "(रू)" are kept.
     */
    $stripLangParens = function (string $text): string {
        return (string) preg_replace(
            '/\s*\((English|Nepali|अंग्रेजी|नेपाली)\)\s*$/iu',
            '',
            $text
        );
    };

    /**
     * Resolve a select/multiselect option's display label from a field's
     * options array, falling back to the raw stored value.
     */
    $optionLabel = function (array $options, $value) use ($label): string {
        foreach ($options as $opt) {
            if ((string) ($opt['value'] ?? '') === (string) $value) {
                return $label($opt['label_en'] ?? null, $opt['label_ne'] ?? null) ?: (string) $value;
            }
        }

        return (string) $value;
    };

    /**
     * Split multi-line text into clean lines: trim each, strip a leading bullet
     * glyph (numbered markers like "1." are preserved), drop blanks.
     */
    $cleanLines = function (string $text): array {
        $cleaned = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
            $line = (string) preg_replace('/^[•●‣·▪\-–—*]\s*/u', '', trim($line));
            if ($line !== '') {
                $cleaned[] = $line;
            }
        }

        return $cleaned;
    };

    /**
     * Render textarea content as clean HTML.
     *  - single line  → <p>
     *  - multiple lines → a check-marked checklist <ul>
     * All text is escaped via e(); long Nepali words wrap via break-words.
     */
    $renderChecklist = function (string $text) use ($cleanLines): string {
        $cleaned = $cleanLines($text);
        if (empty($cleaned)) {
            return '';
        }

        if (count($cleaned) === 1) {
            return '<p class="whitespace-pre-line break-words leading-relaxed">' . e($cleaned[0]) . '</p>';
        }

        $check = '<svg class="mt-0.5 h-4 w-4 shrink-0 text-brand-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/></svg>';

        $items = implode('', array_map(
            fn ($l) => '<li class="flex gap-2 leading-relaxed">' . $check . '<span class="break-words">' . e($l) . '</span></li>',
            $cleaned
        ));

        return '<ul class="space-y-1.5">' . $items . '</ul>';
    };

    /**
     * Check if a value is considered non-empty for a given field type.
     * Used for mobile card row skipping.
     */
    $isNonEmpty = function ($value, string $type): bool {
        if ($type === 'boolean') {
            return $value === true;
        }
        if (is_array($value)) {
            return ! empty($value);
        }

        return $value !== null && $value !== '';
    };
@endphp

@section('content')

{{-- Page header --}}
<section class="bg-surface px-4 py-8 sm:px-6 lg:px-8">
    <div class="mx-auto max-w-7xl">
        <h1 class="font-display text-3xl font-bold tracking-tight text-text sm:text-4xl">{{ __('services.public_title') }}</h1>
        <p class="mt-2 text-base text-text-muted">{{ __('services.public_subtitle') }}</p>
    </div>
</section>

{{-- Category filter tabs --}}
@if ($categories->isNotEmpty())
<section class="sticky top-[var(--header-height,0px)] z-40 border-b border-border bg-white/90 backdrop-blur supports-[backdrop-filter]:bg-white/75">
    <div class="mx-auto flex max-w-7xl flex-wrap items-center gap-2 overflow-x-auto px-4 py-3 sm:px-6 lg:px-8">
        <a href="{{ route('public.services.index') }}"
           class="shrink-0 rounded-full border px-4 py-1.5 text-sm font-semibold transition-colors duration-200 {{ !$selectedCategory ? 'border-brand-primary bg-brand-primary text-white' : 'border-border bg-white text-text-muted hover:border-brand-primary hover:text-brand-primary' }}">
            {{ __('services.all_categories') }}
        </a>
        @foreach ($categories as $cat)
            <a href="{{ route('public.services.index', ['category' => $cat->id]) }}"
               class="shrink-0 rounded-full border px-4 py-1.5 text-sm font-semibold transition-colors duration-200 {{ $selectedCategory === $cat->id ? 'border-brand-primary bg-brand-primary text-white' : 'border-border bg-white text-text-muted hover:border-brand-primary hover:text-brand-primary' }}">
                {{ $label($cat->name_en, $cat->name_ne) }}
            </a>
        @endforeach
    </div>
</section>
@endif

{{-- Services list --}}
<section class="bg-surface px-4 py-8 sm:px-6 sm:py-10 lg:px-8 lg:py-14">
    <div class="mx-auto max-w-7xl">
        @if ($services->isEmpty())
            {{-- Empty state --}}
            <div class="rounded-2xl border border-dashed border-border bg-white p-12 text-center sm:p-16">
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-brand-primary/10">
                    <svg class="h-7 w-7 text-brand-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                </div>
                <h2 class="mt-4 text-xl font-bold text-text">{{ __('services.public_empty_title') }}</h2>
                <p class="mt-2 text-sm text-text-muted">{{ __('services.public_empty_body') }}</p>
            </div>
        @else
            {{-- ============================================================= --}}
            {{-- Desktop / tablet (md+): table, rows styled as clean cards     --}}
            {{-- ============================================================= --}}
            <div class="hidden overflow-hidden rounded-2xl border border-border bg-white shadow-sm md:block">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <thead>
                            <tr class="border-b border-border bg-surface/70 text-left">
                                <th scope="col" class="sticky left-0 z-10 bg-surface/70 px-6 py-4 text-xs font-semibold uppercase tracking-wider text-text-muted whitespace-nowrap">
                                    {{ __('services.col_category') }}
                                </th>
                                @foreach ($fields as $field)
                                    <th scope="col" class="px-6 py-4 text-xs font-semibold uppercase tracking-wider text-text-muted whitespace-nowrap {{ $field->type === 'number' ? 'text-right' : '' }}">
                                        {{ $stripLangParens($label($field->label_en, $field->label_ne)) }}
                                    </th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border/60">
                            @foreach ($services as $service)
                                @php $cf = $service->custom_fields ?? []; @endphp
                                <tr class="group bg-white transition-colors duration-150 hover:bg-brand-primary/[0.03]">
                                    {{-- Category (sticky first column) + left-accent on hover --}}
                                    <td class="sticky left-0 z-10 border-l-2 border-transparent bg-white px-6 py-5 align-top whitespace-nowrap transition-colors duration-150 group-hover:border-brand-primary group-hover:bg-[#f7f6fd]">
                                        @if ($service->category)
                                            <span class="inline-flex items-center rounded-full bg-brand-primary/10 px-3 py-1 text-xs font-semibold text-brand-primary">
                                                {{ $label($service->category->name_en, $service->category->name_ne) }}
                                            </span>
                                        @else
                                            <span class="inline-flex items-center rounded-full border border-border bg-surface px-3 py-1 text-xs font-medium text-text-muted">
                                                {{ __('services.uncategorised') }}
                                            </span>
                                        @endif
                                    </td>

                                    {{-- One cell per field definition --}}
                                    @foreach ($fields as $field)
                                        @php $value = $cf[$field->key] ?? null; @endphp
                                        <td class="px-6 py-5 align-top text-text {{ $field->type === 'number' ? 'text-right' : 'break-words' }} {{ $field->type === 'textarea' ? 'max-w-sm' : ($field->type === 'text' ? 'max-w-xs' : '') }}">
                                            @switch($field->type)
                                                @case('boolean')
                                                    @if ($value)
                                                        <span class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-status-success/10 text-status-success">
                                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/>
                                                            </svg>
                                                        </span>
                                                        <span class="sr-only">{{ __('services.yes') }}</span>
                                                    @else
                                                        <span class="inline-flex h-6 w-6 items-center justify-center rounded-full bg-border/50 text-text-muted/60">
                                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                                            </svg>
                                                        </span>
                                                        <span class="sr-only">{{ __('services.no') }}</span>
                                                    @endif
                                                    @break

                                                @case('select')
                                                    @if ($value === null || $value === '')
                                                        <span class="text-text-muted/60">{{ __('services.empty_value') }}</span>
                                                    @else
                                                        {{ $optionLabel($field->options ?? [], $value) }}
                                                    @endif
                                                    @break

                                                @case('multiselect')
                                                    @php $vals = is_array($value) ? $value : ($value === null || $value === '' ? [] : [$value]); @endphp
                                                    @if (empty($vals))
                                                        <span class="text-text-muted/60">{{ __('services.empty_value') }}</span>
                                                    @else
                                                        <div class="flex flex-wrap gap-1.5">
                                                            @foreach ($vals as $v)
                                                                <span class="inline-flex items-center rounded-full bg-surface px-2.5 py-0.5 text-xs font-medium text-text-muted border border-border">
                                                                    {{ $optionLabel($field->options ?? [], $v) }}
                                                                </span>
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                    @break

                                                @case('date')
                                                    @if ($value === null || $value === '')
                                                        <span class="text-text-muted/60">{{ __('services.empty_value') }}</span>
                                                    @else
                                                        @php
                                                            try { $dateOut = \Illuminate\Support\Carbon::parse($value)->format('M j, Y'); }
                                                            catch (\Throwable $e) { $dateOut = (string) $value; }
                                                        @endphp
                                                        <span class="whitespace-nowrap">{{ $dateOut }}</span>
                                                    @endif
                                                    @break

                                                @case('number')
                                                    @if ($value === null || $value === '')
                                                        <span class="inline-flex items-center rounded-full bg-status-success/10 px-2.5 py-0.5 text-xs font-semibold text-status-success">{{ __('services.free') }}</span>
                                                    @else
                                                        <span class="whitespace-nowrap"><span class="text-xs font-medium text-text-muted">{{ __('services.currency_prefix') }}</span> <span class="text-base font-bold tabular-nums text-text">{{ $value }}</span></span>
                                                    @endif
                                                    @break

                                                @case('textarea')
                                                    @php $text = trim((string) ($value ?? '')); @endphp
                                                    @if ($text === '')
                                                        <span class="text-text-muted/60">{{ __('services.empty_value') }}</span>
                                                    @else
                                                        @php $lines = $cleanLines($text); @endphp
                                                        @if (count($lines) > 1)
                                                            <div class="mb-2 inline-flex items-center gap-1.5 rounded-full bg-brand-primary/10 px-2.5 py-0.5 text-xs font-semibold text-brand-primary">
                                                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/>
                                                                </svg>
                                                                {{ count($lines) }}
                                                            </div>
                                                        @endif
                                                        <div class="js-clamp-wrap line-clamp-4 leading-relaxed text-text-muted">
                                                            {!! $renderChecklist($text) !!}
                                                        </div>
                                                        <button type="button"
                                                                class="js-clamp-btn mt-1.5 hidden text-xs font-semibold text-brand-primary hover:underline"
                                                                data-more="{{ __('services.show_more') }}"
                                                                data-less="{{ __('services.show_less') }}">
                                                            {{ __('services.show_more') }}
                                                        </button>
                                                    @endif
                                                    @break

                                                @default
                                                    {{-- text & anything unknown --}}
                                                    @php $text = trim((string) ($value ?? '')); @endphp
                                                    @if ($text === '')
                                                        <span class="text-text-muted/60">{{ __('services.empty_value') }}</span>
                                                    @else
                                                        <span class="font-medium text-text">{{ $text }}</span>
                                                    @endif
                                            @endswitch
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- ============================================================= --}}
            {{-- Mobile (< md): stacked cards, no horizontal scroll           --}}
            {{-- ============================================================= --}}
            <div class="space-y-4 md:hidden">
                @foreach ($services as $service)
                    @php $cf = $service->custom_fields ?? []; @endphp
                    <div class="overflow-hidden rounded-2xl border border-l-2 border-border border-l-transparent bg-white shadow-sm transition-colors duration-150 hover:border-l-brand-primary">
                        {{-- Category badge as card header --}}
                        <div class="flex items-center justify-between border-b border-border bg-surface/60 px-4 py-3">
                            @if ($service->category)
                                <span class="inline-flex items-center rounded-full bg-brand-primary/10 px-3 py-1 text-xs font-semibold text-brand-primary">
                                    {{ $label($service->category->name_en, $service->category->name_ne) }}
                                </span>
                            @else
                                <span class="inline-flex items-center rounded-full border border-border bg-surface px-3 py-1 text-xs font-medium text-text-muted">
                                    {{ __('services.uncategorised') }}
                                </span>
                            @endif
                        </div>

                        <dl class="divide-y divide-border/60 px-4">
                            @foreach ($fields as $field)
                                @php $value = $cf[$field->key] ?? null; @endphp
                                {{-- Skip this row entirely when the value is empty for this service --}}
                                @if (! $isNonEmpty($value, $field->type))
                                    @continue
                                @endif
                                @if ($field->type === 'textarea')
                                    {{-- Textarea: stacked layout (label + count on top, checklist below) --}}
                                    @php $text = trim((string) ($value ?? '')); $lines = $cleanLines($text); @endphp
                                    <div class="py-3">
                                        <dt class="mb-1.5 flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-text-muted">
                                            <span>{{ $stripLangParens($label($field->label_en, $field->label_ne)) }}</span>
                                            @if (count($lines) > 1)
                                                <span class="inline-flex items-center rounded-full bg-brand-primary/10 px-2 py-0.5 text-[0.7rem] font-semibold normal-case text-brand-primary">{{ count($lines) }}</span>
                                            @endif
                                        </dt>
                                        <dd class="w-full text-sm text-text-muted">
                                            @if ($text !== '')
                                                <div class="js-clamp-wrap line-clamp-4 leading-relaxed">
                                                    {!! $renderChecklist($text) !!}
                                                </div>
                                                <button type="button"
                                                        class="js-clamp-btn mt-1.5 hidden text-xs font-semibold text-brand-primary hover:underline"
                                                        data-more="{{ __('services.show_more') }}"
                                                        data-less="{{ __('services.show_less') }}">
                                                    {{ __('services.show_more') }}
                                                </button>
                                            @endif
                                        </dd>
                                    </div>
                                @else
                                    {{-- Non-textarea: inline label/value layout --}}
                                    <div class="flex items-start justify-between gap-3 py-3">
                                        <dt class="shrink-0 text-xs font-semibold uppercase tracking-wide text-text-muted">
                                            {{ $stripLangParens($label($field->label_en, $field->label_ne)) }}
                                        </dt>
                                        <dd class="break-words text-right text-sm font-medium text-text">
                                            @switch($field->type)
                                                @case('boolean')
                                                    {{ $value ? __('services.yes') : __('services.no') }}
                                                    @break
                                                @case('select')
                                                    {{ ($value === null || $value === '') ? __('services.empty_value') : $optionLabel($field->options ?? [], $value) }}
                                                    @break
                                                @case('multiselect')
                                                    @php $vals = is_array($value) ? $value : ($value === null || $value === '' ? [] : [$value]); @endphp
                                                    @if (empty($vals))
                                                        {{ __('services.empty_value') }}
                                                    @else
                                                        <div class="flex flex-wrap justify-end gap-1.5">
                                                            @foreach ($vals as $v)
                                                                <span class="inline-flex items-center rounded-full bg-surface px-2.5 py-0.5 text-xs font-medium text-text-muted border border-border">
                                                                    {{ $optionLabel($field->options ?? [], $v) }}
                                                                </span>
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                    @break
                                                @case('date')
                                                    @if ($value === null || $value === '')
                                                        {{ __('services.empty_value') }}
                                                    @else
                                                        @php
                                                            try { $dateOut = \Illuminate\Support\Carbon::parse($value)->format('M j, Y'); }
                                                            catch (\Throwable $e) { $dateOut = (string) $value; }
                                                        @endphp
                                                        {{ $dateOut }}
                                                    @endif
                                                    @break
                                                @case('number')
                                                    @if ($value === null || $value === '')
                                                        <span class="inline-flex items-center rounded-full bg-status-success/10 px-2.5 py-0.5 text-xs font-semibold text-status-success">{{ __('services.free') }}</span>
                                                    @else
                                                        <span class="whitespace-nowrap"><span class="text-xs font-medium text-text-muted">{{ __('services.currency_prefix') }}</span> <span class="font-bold tabular-nums">{{ $value }}</span></span>
                                                    @endif
                                                    @break
                                                @default
                                                    @php $text = trim((string) ($value ?? '')); @endphp
                                                    {{ $text === '' ? __('services.empty_value') : $text }}
                                            @endswitch
                                        </dd>
                                    </div>
                                @endif
                            @endforeach
                        </dl>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</section>

@endsection

@push('scripts')
<script>
(function () {
    'use strict';

    // Textarea "show more / show less" via CSS line-clamp toggle.
    // After a frame (so layout is stable), check each clamp wrapper:
    // if content fits within the clamped height, hide the button (no overflow).
    requestAnimationFrame(function () {
        document.querySelectorAll('.js-clamp-wrap').forEach(function (wrap) {
            var btn = wrap.parentElement ? wrap.parentElement.querySelector('.js-clamp-btn') : null;
            if (!btn) return;

            // Show the button only when content overflows the clamp height.
            if (wrap.scrollHeight > wrap.clientHeight) {
                btn.classList.remove('hidden');
            }

            var expanded = false;
            btn.addEventListener('click', function () {
                expanded = !expanded;
                if (expanded) {
                    wrap.classList.remove('line-clamp-4');
                } else {
                    wrap.classList.add('line-clamp-4');
                }
                btn.textContent = expanded
                    ? (btn.getAttribute('data-less') || btn.textContent)
                    : (btn.getAttribute('data-more') || btn.textContent);
            });
        });
    });
}());
</script>
@endpush
