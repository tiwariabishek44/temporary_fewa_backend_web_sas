@extends('layouts.public')

@section('title', 'Our Works')

@php
    $locale = app()->getLocale();
@endphp

@section('content')

{{-- Page header --}}
<section class="bg-surface px-4 py-8 sm:px-6 lg:px-8">
    <div class="mx-auto max-w-6xl">
        <h1 class="font-display text-3xl font-bold text-text sm:text-4xl">What We Do</h1>
        <p class="mt-2 text-base text-text-muted">Activities, projects and initiatives that define our mission.</p>
    </div>
</section>

{{-- Category filter tabs --}}
@if ($categories->isNotEmpty())
<section class="bg-white border-b border-border sticky top-[var(--header-height,0px)] z-40 shadow-sm">
    <div class="mx-auto max-w-6xl px-4 py-3 sm:px-6 lg:px-8 flex flex-wrap items-center gap-2 overflow-x-auto">
        <a href="{{ route('public.activities.index') }}"
           class="shrink-0 rounded-full px-4 py-1.5 text-sm font-semibold transition-all duration-200 border {{ !$activeCategory ? 'bg-brand-primary text-white border-brand-primary shadow' : 'bg-white text-text border-border hover:border-brand-primary hover:text-brand-primary' }}">
            All
        </a>
        @foreach ($categories as $cat)
            <a href="{{ route('public.activities.index', ['category' => $cat->slug]) }}"
               class="shrink-0 rounded-full px-4 py-1.5 text-sm font-semibold transition-all duration-200 border {{ $activeCategory === $cat->slug ? 'bg-brand-primary text-white border-brand-primary shadow' : 'bg-white text-text border-border hover:border-brand-primary hover:text-brand-primary' }}">
                {{ $cat->localizedName($locale) }}
            </a>
        @endforeach
    </div>
</section>
@endif

{{-- Activities feed --}}
<section class="bg-surface px-4 py-8 sm:px-6 sm:py-10 lg:px-8 lg:py-12">
    <div class="mx-auto max-w-2xl">
        @forelse ($activities as $activity)
            <div class="mb-6 last:mb-0">
                <x-activities.post-card :activity="$activity" :locale="$locale" />
            </div>
        @empty
            <div class="rounded-2xl border-2 border-dashed border-border bg-white p-12 text-center">
                <svg class="mx-auto h-16 w-16 text-text-muted/40" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/>
                </svg>
                <h2 class="mt-4 text-xl font-bold text-text">{{ __('activities.no_activities_yet') }}</h2>
                <p class="mt-2 text-sm text-text-muted">{{ __('activities.no_activities_soon') }}</p>
            </div>
        @endforelse

        {{-- Cursor pagination --}}
        @if ($activities->hasPages())
            <div class="mt-8 flex flex-wrap items-center justify-center gap-4">
                @if ($activities->previousPageUrl())
                    <a href="{{ $activities->previousPageUrl() }}"
                       class="group inline-flex items-center gap-2 rounded-xl border border-border bg-white px-6 py-3 text-sm font-semibold text-text shadow-sm transition-all duration-200 hover:-translate-y-0.5 hover:border-brand-primary hover:text-brand-primary hover:shadow-md">
                        <svg class="h-4 w-4 transition-transform duration-200 group-hover:-translate-x-1" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 17l-5-5m0 0l5-5m-5 5h12"/>
                        </svg>
                        {{ __('activities.newer') }}
                    </a>
                @endif
                @if ($activities->nextPageUrl())
                    <a href="{{ $activities->nextPageUrl() }}"
                       class="group inline-flex items-center gap-2 rounded-xl bg-brand-primary px-6 py-3 text-sm font-semibold text-white shadow transition-all duration-200 hover:-translate-y-0.5 hover:shadow-md">
                        {{ __('activities.older') }}
                        <svg class="h-4 w-4 transition-transform duration-200 group-hover:translate-x-1" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                        </svg>
                    </a>
                @endif
            </div>
        @endif
    </div>
</section>

@endsection

@push('scripts')
<script>
(function () {
    'use strict';

    // Build gallery map from JSON data blocks (all images per activity, not just visible tiles)
    // Falls back to DOM tiles for activities without a JSON block.
    var galleryMap = {};
    document.querySelectorAll('script[type="application/json"][data-activity-gallery]').forEach(function (el) {
        var group = el.getAttribute('data-activity-gallery');
        try { galleryMap[group] = JSON.parse(el.textContent); } catch (e) { /* ignore */ }
    });

    // Collect all lightbox-eligible tiles from the page
    var allTiles = Array.from(document.querySelectorAll('.mosaic-tile[data-lightbox-url]'));
    if (allTiles.length === 0 && Object.keys(galleryMap).length === 0) return;

    // --- Build lightbox DOM ---
    var overlay = document.createElement('div');
    overlay.id = 'act-lightbox';
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-modal', 'true');
    overlay.setAttribute('aria-label', 'Photo lightbox');
    overlay.style.cssText = [
        'display:none',
        'position:fixed',
        'inset:0',
        'z-index:9999',
        'background:rgba(0,0,0,0.92)',
        'flex-direction:column',
        'align-items:center',
        'justify-content:center',
        'padding:16px',
    ].join(';');

    var img = document.createElement('img');
    img.id = 'act-lightbox-img';
    img.style.cssText = 'max-width:100%;max-height:80vh;object-fit:contain;border-radius:8px;box-shadow:0 8px 40px rgba(0,0,0,0.6);';
    img.alt = '';

    var caption = document.createElement('p');
    caption.id = 'act-lightbox-caption';
    caption.style.cssText = 'color:#fff;margin-top:12px;font-size:0.9rem;text-align:center;max-width:600px;opacity:0.85;';

    var counter = document.createElement('p');
    counter.id = 'act-lightbox-counter';
    counter.style.cssText = 'color:#fff;font-size:0.75rem;opacity:0.5;margin-top:4px;';

    // Close button
    var closeBtn = document.createElement('button');
    closeBtn.innerHTML = '&#x2715;';
    closeBtn.setAttribute('aria-label', 'Close lightbox');
    closeBtn.style.cssText = 'position:absolute;top:16px;right:20px;background:none;border:none;color:#fff;font-size:2rem;cursor:pointer;line-height:1;opacity:0.8;';
    closeBtn.addEventListener('click', closeLightbox);

    // Prev / Next buttons
    function makeNavBtn(label, html, side) {
        var btn = document.createElement('button');
        btn.innerHTML = html;
        btn.setAttribute('aria-label', label);
        btn.style.cssText = [
            'position:absolute',
            side + ':12px',
            'top:50%',
            'transform:translateY(-50%)',
            'background:rgba(255,255,255,0.15)',
            'border:none',
            'color:#fff',
            'font-size:2rem',
            'line-height:1',
            'cursor:pointer',
            'border-radius:50%',
            'width:48px',
            'height:48px',
            'display:flex',
            'align-items:center',
            'justify-content:center',
            'backdrop-filter:blur(4px)',
            'transition:background 0.2s',
        ].join(';');
        btn.addEventListener('mouseenter', function () { btn.style.background = 'rgba(255,255,255,0.28)'; });
        btn.addEventListener('mouseleave', function () { btn.style.background = 'rgba(255,255,255,0.15)'; });
        return btn;
    }
    var prevBtn = makeNavBtn('Previous photo', '&#8592;', 'left');
    var nextBtn = makeNavBtn('Next photo', '&#8594;', 'right');
    prevBtn.addEventListener('click', function () { navigate(-1); });
    nextBtn.addEventListener('click', function () { navigate(1); });

    var contentWrap = document.createElement('div');
    contentWrap.style.cssText = 'display:flex;flex-direction:column;align-items:center;width:100%;';
    contentWrap.appendChild(img);
    contentWrap.appendChild(caption);
    contentWrap.appendChild(counter);

    overlay.appendChild(closeBtn);
    overlay.appendChild(prevBtn);
    overlay.appendChild(nextBtn);
    overlay.appendChild(contentWrap);
    document.body.appendChild(overlay);

    // --- State ---
    var currentGroup = null;
    var currentIndex = 0;
    var currentGallery = []; // [{url, caption}, ...] — full gallery (all images)

    function openLightbox(group, index) {
        currentGroup = group;
        // Use JSON gallery if available (full set), fall back to DOM tiles
        if (galleryMap[group]) {
            currentGallery = galleryMap[group];
        } else {
            currentGallery = allTiles
                .filter(function (t) { return t.dataset.lightboxGroup === group; })
                .map(function (t) { return { url: t.dataset.lightboxUrl || '', caption: t.dataset.lightboxCaption || '' }; });
        }
        currentIndex = index;
        overlay.style.display = 'flex';
        document.body.style.overflow = 'hidden';
        showImage();
        closeBtn.focus();
    }

    function closeLightbox() {
        overlay.style.display = 'none';
        document.body.style.overflow = '';
        currentGroup = null;
    }

    function showImage() {
        var item = currentGallery[currentIndex];
        if (!item) return;
        img.src = item.url || '';
        img.alt = item.caption || '';
        caption.textContent = item.caption || '';
        caption.style.display = caption.textContent ? '' : 'none';
        counter.textContent = (currentIndex + 1) + ' / ' + currentGallery.length;
        prevBtn.style.display = currentIndex > 0 ? '' : 'none';
        nextBtn.style.display = currentIndex < currentGallery.length - 1 ? '' : 'none';
    }

    function navigate(dir) {
        var next = currentIndex + dir;
        if (next >= 0 && next < currentGallery.length) {
            currentIndex = next;
            showImage();
        }
    }

    // Attach tile click handlers
    allTiles.forEach(function (tile) {
        function openTile() {
            var group = tile.dataset.lightboxGroup;
            var index = parseInt(tile.dataset.lightboxIndex, 10);
            openLightbox(group, index);
        }
        tile.addEventListener('click', openTile);
        tile.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openTile(); }
        });
    });

    // Close on backdrop click (outside content wrap)
    overlay.addEventListener('click', function (e) {
        if (e.target === overlay) { closeLightbox(); }
    });

    // Keyboard navigation
    document.addEventListener('keydown', function (e) {
        if (overlay.style.display === 'none') return;
        if (e.key === 'Escape')     { closeLightbox(); }
        else if (e.key === 'ArrowLeft')  { navigate(-1); }
        else if (e.key === 'ArrowRight') { navigate(1); }
    });

    // Touch/swipe support
    var touchStartX = 0;
    overlay.addEventListener('touchstart', function (e) {
        touchStartX = e.changedTouches[0].screenX;
    }, { passive: true });
    overlay.addEventListener('touchend', function (e) {
        var diff = e.changedTouches[0].screenX - touchStartX;
        if (Math.abs(diff) > 50) { navigate(diff < 0 ? 1 : -1); }
    }, { passive: true });
}());
</script>
@endpush
