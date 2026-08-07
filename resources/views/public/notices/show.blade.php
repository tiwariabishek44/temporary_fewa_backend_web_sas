@extends('layouts.public')

@section('title', $notice['title'] ?? __('notices.public.show.title'))

@section('content')
    <article class="bg-surface py-16">
        <div class="mx-auto max-w-3xl px-3 sm:px-6">
            <nav class="mb-6 text-sm text-text-muted">
                <a href="{{ route('public.notices') }}" class="text-brand-primary hover:underline">
                    {{ __('notices.public.show.back_to_list') }}
                </a>
            </nav>

            <header class="mb-6">
                <h1 class="font-display text-2xl font-semibold leading-snug text-text sm:text-3xl md:text-4xl">{{ $notice['title'] }}</h1>
                <div class="mt-3 flex flex-wrap items-center gap-3 text-xs text-text-muted">
                    <time datetime="{{ $notice['published_at'] }}">
                        {{ $notice['published_at'] ? \Illuminate\Support\Carbon::parse($notice['published_at'])->translatedFormat('M d, Y H:i') : '—' }}
                    </time>
                    @if ($notice['valid_to'])
                        <span class="inline-flex items-center rounded-full bg-brand-primary/10 px-3 py-1 font-semibold text-brand-primary">
                            {{ __('notices.public.show.valid_until', ['date' => \Illuminate\Support\Carbon::parse($notice['valid_to'])->translatedFormat('M d, Y')]) }}
                        </span>
                    @endif
                </div>
            </header>

            <div class="prose prose-base mt-6 max-w-none text-text">{!! clean($notice['body']) !!}</div>

            @if (!empty($notice['attachments']))
                @php
                    $attachmentGroups = collect($notice['attachments'])
                        ->partition(fn ($attachment) => ($attachment['is_image'] ?? false) && !empty($attachment['url']));
                    $imageAttachments = $attachmentGroups[0]->values();
                    $fileAttachments = $attachmentGroups[1]->values();
                @endphp

                @if ($imageAttachments->isNotEmpty())
                    <section class="mt-12 border-t border-border pt-8">
                        <h2 class="text-lg font-semibold text-text">{{ __('notices.public.show.images_heading') }}</h2>
                        <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($imageAttachments as $attachment)
                                @php $imageAlt = $attachment['caption'] ?? ($attachment['file_name'] ?? $notice['title']); @endphp
                                <figure class="group overflow-hidden rounded-2xl border border-border bg-white">
                                    <button type="button"
                                            data-notice-lightbox
                                            data-lightbox-src="{{ $attachment['url'] }}"
                                            data-lightbox-alt="{{ $imageAlt }}"
                                            class="block w-full cursor-zoom-in text-left"
                                            aria-label="{{ __('notices.public.show.view_full_image') }}">
                                        <img src="{{ $attachment['url'] }}" alt="{{ $imageAlt }}"
                                             class="h-56 w-full object-cover transition duration-500 group-hover:scale-105" loading="lazy">
                                    </button>
                                    @if (!empty($attachment['caption']))
                                        <figcaption class="p-4">
                                            <p class="text-sm text-text">{{ $attachment['caption'] }}</p>
                                        </figcaption>
                                    @endif
                                </figure>
                            @endforeach
                        </div>
                    </section>
                @endif

                @if ($fileAttachments->isNotEmpty())
                    <section class="mt-12 border-t border-border pt-8">
                        <h2 class="text-lg font-semibold text-text">{{ __('notices.public.show.files_heading') }}</h2>
                        <div class="mt-6 space-y-3">
                            @foreach ($fileAttachments as $attachment)
                                <a href="{{ $attachment['url'] }}" target="_blank" rel="noopener"
                                   class="group flex items-center gap-3 rounded-2xl border border-border bg-white px-4 py-3 transition hover:border-brand-primary hover:bg-brand-primary/5">
                                    <span class="flex h-10 w-10 items-center justify-center rounded-full bg-brand-primary/10 text-brand-primary">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" class="h-5 w-5">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-6m3 6V7m3 10V4" />
                                        </svg>
                                    </span>
                                    <div>
                                        <p class="text-sm font-semibold text-text group-hover:text-brand-primary">{{ $attachment['file_name'] ?? ($attachment['caption'] ?? __('notices.public.show.attachment_download')) }}</p>
                                        @if (!empty($attachment['file_name']) && !empty($attachment['caption']))
                                            <p class="text-xs text-text-muted">{{ $attachment['caption'] }}</p>
                                        @endif
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    </section>
                @endif
            @endif
        </div>
    </article>

    @if (!empty($notice['attachments']) && collect($notice['attachments'])->contains(fn ($attachment) => ($attachment['is_image'] ?? false) && !empty($attachment['url'])))
        <div id="notice-lightbox"
             class="fixed inset-0 z-[60] hidden items-center justify-center bg-black/80 p-4"
             role="dialog" aria-modal="true" aria-label="{{ __('notices.public.show.view_full_image') }}">
            <button type="button" id="notice-lightbox-close"
                    class="absolute right-4 top-4 flex h-11 w-11 items-center justify-center rounded-full bg-white/10 text-white transition hover:bg-white/20 focus:outline-none focus:ring-2 focus:ring-white"
                    aria-label="{{ __('notices.public.show.lightbox_close') }}">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-6 w-6">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 6l12 12M6 18L18 6" />
                </svg>
            </button>
            <img id="notice-lightbox-image" src="" alt=""
                 class="max-h-[90vh] max-w-[92vw] object-contain">
        </div>

        @push('scripts')
            <script>
                (function () {
                    var overlay = document.getElementById('notice-lightbox');
                    if (!overlay) return;

                    var image = document.getElementById('notice-lightbox-image');
                    var closeButton = document.getElementById('notice-lightbox-close');
                    var lastTrigger = null;

                    function open(src, alt, trigger) {
                        lastTrigger = trigger || null;
                        image.src = src;
                        image.alt = alt || '';
                        overlay.classList.remove('hidden');
                        overlay.classList.add('flex');
                        document.body.style.overflow = 'hidden';
                        closeButton.focus();
                    }

                    function close() {
                        overlay.classList.add('hidden');
                        overlay.classList.remove('flex');
                        image.src = '';
                        image.alt = '';
                        document.body.style.overflow = '';
                        if (lastTrigger && typeof lastTrigger.focus === 'function') {
                            lastTrigger.focus();
                        }
                        lastTrigger = null;
                    }

                    document.querySelectorAll('[data-notice-lightbox]').forEach(function (trigger) {
                        trigger.addEventListener('click', function () {
                            open(trigger.getAttribute('data-lightbox-src'), trigger.getAttribute('data-lightbox-alt'), trigger);
                        });
                    });

                    closeButton.addEventListener('click', close);

                    overlay.addEventListener('click', function (event) {
                        if (event.target === overlay) {
                            close();
                        }
                    });

                    document.addEventListener('keydown', function (event) {
                        if (event.key === 'Escape' && !overlay.classList.contains('hidden')) {
                            close();
                        }
                    });
                })();
            </script>
        @endpush
    @endif
@endsection
