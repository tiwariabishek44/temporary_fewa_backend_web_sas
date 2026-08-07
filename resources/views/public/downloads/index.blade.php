@extends('layouts.public')

@section('title', __('downloads.public.index.title'))

@section('content')
    {{-- Page header --}}
    <section class="bg-surface px-4 py-8 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-5xl">
            <h1 class="font-display text-3xl font-bold text-text sm:text-4xl">{{ __('downloads.public.index.heading') }}</h1>
            <p class="mt-2 text-base text-text-muted">{{ __('downloads.public.index.subheading') }}</p>
        </div>
    </section>

    {{-- Downloads List --}}
    <section class="relative bg-surface px-4 py-16 sm:px-6 lg:px-8">
        <div class="absolute right-0 top-0 h-96 w-96 -translate-y-1/2 translate-x-1/2 rounded-full bg-brand-primary/5 blur-3xl"></div>

        <div class="relative mx-auto max-w-5xl">
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @forelse ($downloads as $download)
                    <article class="card-hover group relative flex flex-col overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-border transition-all duration-300 hover:-translate-y-1 hover:shadow-lg hover:ring-brand-primary/20">
                        <div class="flex flex-1 flex-col p-6">
                            {{-- File type icon --}}
                            <div class="mb-4 flex h-12 w-12 items-center justify-center rounded-xl bg-brand-primary/10">
                                @if (str_contains($download['file_type'] ?? '', 'pdf'))
                                    <svg class="h-6 w-6 text-brand-primary" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4z" clip-rule="evenodd"/>
                                    </svg>
                                @else
                                    <svg class="h-6 w-6 text-brand-primary" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M3 17a1 1 0 011-1h12a1 1 0 110 2H4a1 1 0 01-1-1zm3.293-7.707a1 1 0 011.414 0L9 10.586V3a1 1 0 112 0v7.586l1.293-1.293a1 1 0 111.414 1.414l-3 3a1 1 0 01-1.414 0l-3-3a1 1 0 010-1.414z" clip-rule="evenodd"/>
                                    </svg>
                                @endif
                            </div>

                            <h3 class="font-display text-lg font-bold text-text line-clamp-2 group-hover:text-brand-primary transition-colors duration-200">
                                {{ $download['title'] }}
                            </h3>

                            @if ($download['description'])
                                <p class="mt-2 flex-1 text-sm leading-relaxed text-text-muted line-clamp-3">
                                    {{ $download['description'] }}
                                </p>
                            @endif

                            <div class="mt-4 flex items-center justify-between border-t border-border pt-4">
                                <div class="flex items-center gap-3 text-xs text-text-muted">
                                    @if ($download['file_size'])
                                        <span>{{ number_format($download['file_size'] / 1024, 0) }} KB</span>
                                    @endif
                                    @if ($download['download_count'] > 0)
                                        <span>{{ $download['download_count'] }} {{ __('downloads.public.index.downloads_label') }}</span>
                                    @endif
                                </div>
                                <a href="{{ route('public.downloads.file', $download['id']) }}"
                                   class="inline-flex items-center gap-1.5 text-sm font-bold text-brand-primary transition-all group-hover:gap-2.5"
                                   target="_blank">
                                    {{ __('downloads.public.index.download') }}
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                                    </svg>
                                </a>
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="col-span-full rounded-xl border-2 border-dashed border-border p-16 text-center">
                        <svg class="mx-auto h-16 w-16 text-text-muted/50" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        <h2 class="mt-4 text-2xl font-bold text-text">{{ __('downloads.public.index.empty_title') }}</h2>
                        <p class="mt-2 text-base text-text-muted">{{ __('downloads.public.index.empty_body') }}</p>
                    </div>
                @endforelse
            </div>

            {{-- Pagination --}}
            <div class="mt-12 flex flex-wrap items-center justify-center gap-4">
                @if ($prevCursor)
                    <a href="{{ route('public.downloads', array_filter(['cursor' => $prevCursor])) }}"
                       class="inline-flex items-center gap-2 rounded-xl border-2 border-slate-200 bg-white px-6 py-3 font-bold text-slate-700 shadow-sm transition-all hover:-translate-y-0.5 hover:border-brand-primary hover:text-brand-primary">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 17l-5-5m0 0l5-5m-5 5h12"/>
                        </svg>
                        {{ __('downloads.public.index.previous') }}
                    </a>
                @endif
                @if ($nextCursor)
                    <a href="{{ route('public.downloads', array_filter(['cursor' => $nextCursor])) }}"
                       class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-brand-primary to-brand-secondary px-6 py-3 font-bold text-white shadow-lg shadow-brand-primary/20 transition-all hover:-translate-y-0.5 hover:shadow-xl">
                        {{ __('downloads.public.index.next') }}
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                        </svg>
                    </a>
                @endif
            </div>
        </div>
    </section>
@endsection
