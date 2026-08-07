@props(['source', 'title' => ''])
@php
    $type = $source['type'] ?? 'pdf';
    $pdfUrl = $type === 'pdf' ? ($source['url'] ?? '') : '';
    $imageUrls = $type === 'images' ? array_values($source['urls'] ?? []) : [];
    $jsonUrls = htmlspecialchars(json_encode($imageUrls), ENT_QUOTES);
@endphp
<div class="book-reader" data-book-reader data-reader-type="{{ $type }}" data-reader-title="{{ $title }}"
    @if ($type === 'pdf') data-reader-url="{{ $pdfUrl }}" @endif
    @if ($type === 'images') data-reader-urls="{{ $jsonUrls }}" @endif>
    <div class="book-reader__controls" data-reader-controls hidden>
        <button type="button" data-reader-view-toggle data-label-plain="{{ __('reader.plain_view') }}"
            data-label-book="{{ __('reader.book_view') }}">{{ __('reader.plain_view') }}</button>
        <button type="button" data-reader-mute-toggle aria-pressed="false" data-label-mute="{{ __('reader.mute') }}"
            data-label-unmute="{{ __('reader.unmute') }}">{{ __('reader.mute') }}</button>
    </div>
    <div class="book-reader__stage" data-reader-stage hidden></div>
    <div class="book-reader__fallback" data-reader-fallback>
        @if ($type === 'pdf' && $pdfUrl)
            <a href="{{ $pdfUrl }}" target="_blank" rel="noopener"
                class="book-reader__download">{{ __('reader.open_document') }}</a>
        @elseif ($type === 'images')
            <div class="book-reader__images">
                @foreach ($imageUrls as $img)
                    <img src="{{ $img }}" alt="{{ $title }}" loading="lazy">
                @endforeach
            </div>
        @endif
    </div>
</div>
@once
    @push('scripts')
        @vite('resources/js/reader/book-reader.js')
    @endpush
@endonce
