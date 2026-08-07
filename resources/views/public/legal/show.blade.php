@extends('layouts.public')

@php
    $isNepali = app()->getLocale() === 'ne';
@endphp

@section('title', $isNepali ? $document->title_ne : $document->title_en)

@section('content')
    <article class="bg-surface py-16">
        <div class="mx-auto max-w-4xl px-4 sm:px-6">
            <nav class="mb-6 text-sm text-text-muted">
                <a href="{{ route('public.legal') }}" class="text-brand-primary hover:underline">
                    {{ __('legal.public.show.back') }}
                </a>
            </nav>

            <header class="mb-8">
                <h1 class="font-display text-4xl font-semibold text-text">
                    {{ $isNepali ? $document->title_ne : $document->title_en }}
                </h1>
                @if ($document->effective_from)
                    <div class="mt-4 flex flex-wrap items-center gap-3 text-xs text-text-muted">
                        <span>{{ __('legal.public.show.effective_from', ['date' => $document->effective_from?->translatedFormat('M d, Y')]) }}</span>
                    </div>
                @endif
            </header>

            <div class="prose prose-base mt-8 max-w-none text-text">
                {!! clean($isNepali ? $document->body_ne : $document->body_en, 'richtext') !!}
            </div>

            @if ($document->attachments->isNotEmpty())
                @php
                    $documentTitle = $isNepali ? $document->title_ne : $document->title_en;
                    // Compute each attachment URL once; a PDF needs both the right mime AND a
                    // non-empty URL (an orphaned/misconfigured file yields '' -> skip it).
                    $pdfAttachments = $document->attachments
                        ->map(function ($attachment) use ($isNepali) {
                            $url = (string) ($attachment->file?->url() ?? '');

                            return [
                                'url' => $url,
                                'mime' => (string) optional($attachment->file)->mime_type,
                                'caption' => $isNepali ? $attachment->caption_ne : $attachment->caption_en,
                            ];
                        })
                        ->filter(fn ($item) => $item['mime'] === 'application/pdf' && ! empty($item['url']))
                        ->values();
                    $imageUrls = $document->attachments
                        ->filter(fn ($attachment) => str_starts_with((string) optional($attachment->file)->mime_type, 'image/'))
                        ->map(fn ($attachment) => $attachment->file?->url())
                        ->filter()
                        ->values()
                        ->all();
                @endphp
                <section class="mt-12 border-t border-border pt-8">
                    <h2 class="text-lg font-semibold text-text">{{ __('legal.public.show.attachments') }}</h2>
                    <div class="mt-6 space-y-8">
                        @foreach ($pdfAttachments as $pdf)
                            <div class="rounded-2xl border border-border bg-white p-4">
                                @if ($pdf['caption'])
                                    <p class="mb-3 text-sm font-semibold text-text">{{ $pdf['caption'] }}</p>
                                @endif
                                <x-public.book-reader
                                    :source="['type' => 'pdf', 'url' => $pdf['url']]"
                                    :title="$pdf['caption'] ?: $documentTitle" />
                            </div>
                        @endforeach

                        @if (! empty($imageUrls))
                            <div class="rounded-2xl border border-border bg-white p-4">
                                <x-public.book-reader
                                    :source="['type' => 'images', 'urls' => $imageUrls]"
                                    :title="$documentTitle" />
                            </div>
                        @endif
                    </div>
                </section>
            @endif
        </div>
    </article>
@endsection
