<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<style>
@font-face {
    font-family: 'NotoSansLatin';
    src: url('{{ $fonts['notoSansRegular'] }}') format('truetype');
    font-weight: 400;
    font-display: swap;
}
@font-face {
    font-family: 'NotoSansLatin';
    src: url('{{ $fonts['notoSansSemiBold'] }}') format('truetype');
    font-weight: 600;
    font-display: swap;
}
@font-face {
    font-family: 'NotoSansDevanagari';
    src: url('{{ $fonts['notoSansDevanagariRegular'] }}') format('truetype');
    font-weight: 400;
    font-display: swap;
}
@font-face {
    font-family: 'NotoSansDevanagari';
    src: url('{{ $fonts['notoSansDevanagariSemiBold'] }}') format('truetype');
    font-weight: 600;
    font-display: swap;
}

@page {
    size: {{ $dimensions['width'] }}px {{ $dimensions['height'] }}px;
    margin: 0;
}

* { box-sizing: border-box; }

html, body {
    margin: 0;
    padding: 0;
    width: {{ $dimensions['width'] }}px;
    height: {{ $dimensions['height'] }}px;
    font-family: 'NotoSansDevanagari', 'NotoSansLatin', serif;
    color: #2D1B00;
}

/* Parchment-like base */
.ap-outer {
    position: relative;
    width: {{ $dimensions['width'] }}px;
    height: {{ $dimensions['height'] }}px;
    background-color: {{ $background_color ?? '#FDF6E3' }};
    overflow: hidden;
}

/* Background texture overlay */
@if(!empty($assets['background']))
.ap-bg {
    position: absolute;
    top: 0; left: 0; right: 0; bottom: 0;
    background-image: url('{{ $assets['background'] }}');
    background-size: cover;
    background-position: center;
    opacity: 0.06;
    z-index: 0;
}
@endif

/* Thick gold outer border */
.ap-border-outer {
    position: absolute;
    top: 16px; left: 16px; right: 16px; bottom: 16px;
    border: 8px solid {{ $border_color ?? '#B8860B' }};
    z-index: 1;
}

/* Thin inner border with gap */
.ap-border-inner {
    position: absolute;
    top: 34px; left: 34px; right: 34px; bottom: 34px;
    border: 2px solid {{ $border_color ?? '#B8860B' }};
    z-index: 1;
}

/* Ornate CSS-only corner flourishes */
/* Each corner: two overlapping right-angle arcs */
.ap-ornament {
    position: absolute;
    width: 80px;
    height: 80px;
    z-index: 3;
}
.ap-ornament--tl { top: 10px; left: 10px; }
.ap-ornament--tr { top: 10px; right: 10px; transform: scaleX(-1); }
.ap-ornament--bl { bottom: 10px; left: 10px; transform: scaleY(-1); }
.ap-ornament--br { bottom: 10px; right: 10px; transform: scale(-1,-1); }

/* Corner ornament: L-bracket with inner diamond accent */
.ap-ornament-l {
    position: absolute;
    top: 0; left: 0;
    width: 70px; height: 70px;
    border-top: 6px solid {{ $border_color ?? '#B8860B' }};
    border-left: 6px solid {{ $border_color ?? '#B8860B' }};
}
.ap-ornament-dot {
    position: absolute;
    top: 16px; left: 16px;
    width: 14px; height: 14px;
    background: {{ $border_color ?? '#B8860B' }};
    transform: rotate(45deg);
}
.ap-ornament-dot-sm {
    position: absolute;
    top: 22px; left: 22px;
    width: 6px; height: 6px;
    background: {{ $background_color ?? '#FDF6E3' }};
    transform: rotate(45deg);
}

/* Top decorative swash line */
.ap-swash {
    position: absolute;
    top: 60px; left: 100px; right: 100px;
    text-align: center;
    z-index: 4;
}
.ap-swash-line {
    display: inline-block;
    width: 40%;
    height: 2px;
    background: linear-gradient(to right, transparent, {{ $border_color ?? '#B8860B' }}, transparent);
    vertical-align: middle;
}
.ap-swash-diamond {
    display: inline-block;
    width: 12px;
    height: 12px;
    background: {{ $border_color ?? '#B8860B' }};
    transform: rotate(45deg);
    margin: 0 14px;
    vertical-align: middle;
}

/* Main content */
.ap-content {
    position: absolute;
    top: 90px; left: 80px; right: 80px; bottom: 60px;
    z-index: 4;
    text-align: center;
}

/* Logo centered at top */
.ap-logo {
    display: block;
    margin: 0 auto 16px auto;
    width: 90px;
    height: 90px;
    object-fit: contain;
}

/* Organization name */
.ap-org-name {
    font-size: 24px;
    font-weight: 600;
    color: {{ $border_color ?? '#8B6914' }};
    margin: 0 0 4px 0;
    letter-spacing: 0.06em;
}
.ap-org-tagline {
    font-size: 16px;
    color: #6B5B35;
    margin: 0 0 20px 0;
}

/* "Certificate of Appreciation" heading */
.ap-heading-label {
    font-size: 17px;
    font-weight: 400;
    letter-spacing: 0.35em;
    text-transform: uppercase;
    color: {{ $border_color ?? '#8B6914' }};
    margin: 0 0 6px 0;
}
.ap-title {
    font-size: 58px;
    font-weight: 600;
    color: #2D1B00;
    margin: 0 0 20px 0;
    line-height: 1.1;
}

/* Gold divider line */
.ap-gold-rule {
    border: none;
    height: 3px;
    background: linear-gradient(to right, transparent 0%, {{ $border_color ?? '#B8860B' }} 25%, {{ $border_color ?? '#B8860B' }} 75%, transparent 100%);
    margin: 0 auto 20px auto;
    width: 60%;
}

/* "in appreciation of" italic label */
.ap-in-appreciation {
    font-size: 20px;
    font-style: italic;
    color: #6B5B35;
    margin: 0 0 10px 0;
    letter-spacing: 0.04em;
}

/* Recipient name */
.ap-recipient {
    font-size: 50px;
    font-weight: 600;
    color: {{ $border_color ?? '#8B1E3F' }};
    margin: 0 0 20px 0;
    line-height: 1.15;
}

/* Statement block */
.ap-statement {
    font-size: 21px;
    color: #374151;
    line-height: 1.75;
    margin: 0 auto 20px auto;
    max-width: 900px;
}

/* Fields — centered inline style */
.ap-fields {
    margin: 0 auto 24px auto;
    max-width: 700px;
}
.ap-field {
    font-size: 19px;
    color: #1F2937;
    margin-bottom: 8px;
}
.ap-field strong {
    font-weight: 600;
    color: #2D1B00;
}

/* Bottom swash mirror */
.ap-swash-bottom {
    position: absolute;
    bottom: 60px; left: 100px; right: 100px;
    text-align: center;
    z-index: 4;
}

/* Footer signatures — table layout, 2 cols */
.ap-footer {
    position: absolute;
    bottom: 44px; left: 80px; right: 80px;
    z-index: 4;
}
.ap-signatures {
    display: table;
    width: 100%;
    table-layout: fixed;
}
.ap-sig-cell {
    display: table-cell;
    text-align: center;
    vertical-align: bottom;
    padding: 0 24px;
}
.ap-sig-img {
    display: block;
    margin: 0 auto 4px auto;
    width: 180px;
    height: 70px;
    object-fit: contain;
}
.ap-sig-line {
    display: block;
    width: 70%;
    margin: 0 auto 5px auto;
    border-top: 1px solid #8B6914;
}
.ap-sig-label {
    font-size: 14px;
    font-weight: 600;
    letter-spacing: 0.12em;
    text-transform: uppercase;
    color: #5C4E2A;
}
</style>
</head>
<body>
<div class="ap-outer">
    @if(!empty($assets['background']))
        <div class="ap-bg"></div>
    @endif
    <div class="ap-border-outer"></div>
    <div class="ap-border-inner"></div>

    <!-- Corner ornaments -->
    @foreach(['tl','tr','bl','br'] as $pos)
        <div class="ap-ornament ap-ornament--{{ $pos }}">
            <div class="ap-ornament-l"></div>
            <div class="ap-ornament-dot"></div>
            <div class="ap-ornament-dot-sm"></div>
        </div>
    @endforeach

    <!-- Top swash decoration -->
    <div class="ap-swash">
        <span class="ap-swash-line"></span>
        <span class="ap-swash-diamond"></span>
        <span class="ap-swash-line"></span>
    </div>

    <div class="ap-content">
        @if(!empty($assets['logo']))
            <img class="ap-logo" src="{{ $assets['logo'] }}" alt="Logo">
        @endif

        @if(!empty($header['center']['heading_ne']))
            <p class="ap-org-name">{{ $header['center']['heading_ne'] }}</p>
        @endif
        @if(!empty($header['center']['heading_en']))
            <p class="ap-org-tagline">{{ $header['center']['heading_en'] }}</p>
        @endif

        <p class="ap-heading-label">Certificate</p>
        <h1 class="ap-title">{{ $title['text'] ?: ($title['fallback'] ?? 'of Appreciation') }}</h1>

        <hr class="ap-gold-rule">

        <p class="ap-in-appreciation">In Appreciation of</p>

        @php
            $recipientField = collect($fields ?? [])->first(fn($f) => in_array($f['key'] ?? '', ['name','recipient_name','full_name']));
            $recipientDisplay = $recipientField['display'] ?? '';
        @endphp
        <h2 class="ap-recipient">{{ $recipientDisplay ?: '&nbsp;' }}</h2>

        @if(!empty($statement['text']))
            <div class="ap-statement">{!! $statement['text'] !!}</div>
        @endif

        @if(!empty($fields))
            <div class="ap-fields">
                @foreach($fields as $field)
                    @if(!in_array($field['key'] ?? '', ['name','recipient_name','full_name']))
                        <div class="ap-field">
                            <strong>{{ $field['label'] }}:</strong> {!! $field['display'] !!}
                        </div>
                    @endif
                @endforeach
            </div>
        @endif
    </div>

    <!-- Bottom swash decoration -->
    <div class="ap-swash-bottom">
        <span class="ap-swash-line"></span>
        <span class="ap-swash-diamond"></span>
        <span class="ap-swash-line"></span>
    </div>

    <!-- Footer signatures -->
    @if(!empty($footer['signatories']))
        <div class="ap-footer">
            <div class="ap-signatures">
                @foreach($footer['signatories'] as $sig)
                    <div class="ap-sig-cell">
                        @if(!empty($sig['asset']))
                            <img class="ap-sig-img" src="{{ $sig['asset'] }}" alt="Signature">
                        @endif
                        <span class="ap-sig-line"></span>
                        <span class="ap-sig-label">{{ $sig['label'] ?? '' }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
</body>
</html>
