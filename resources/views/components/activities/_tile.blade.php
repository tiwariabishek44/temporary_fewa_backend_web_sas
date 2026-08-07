{{--
    Mosaic tile partial — used by post-card.blade.php only.
    Vars: $img (array{url, file_id, caption}), $idx (int), $group (string), $extra (int), $large (bool)
--}}
@php
    $isLarge = $large ?? false;
    $extra   = $extra ?? 0;
@endphp
<div
    class="mosaic-tile {{ $isLarge ? 'mosaic-tile-large' : '' }}"
    data-lightbox-index="{{ $idx }}"
    data-lightbox-group="{{ $group }}"
    data-lightbox-url="{{ $img['url'] }}"
    data-lightbox-caption="{{ $img['caption'] ?? '' }}"
    role="button"
    tabindex="0"
    aria-label="View photo {{ $idx + 1 }}"
>
    <img
        src="{{ $img['url'] }}"
        alt="{{ $img['caption'] ?? 'Activity photo ' . ($idx + 1) }}"
        loading="lazy"
    >
    @if ($extra > 0)
        <div class="mosaic-tile-overlay" aria-hidden="true">
            <span>+{{ $extra }}</span>
        </div>
    @endif
</div>
