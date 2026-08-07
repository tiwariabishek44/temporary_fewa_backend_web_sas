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
    font-family: 'NotoSansDevanagari', 'NotoSansLatin', sans-serif;
}

/* Dark dramatic base */
.ae-outer {
    position: relative;
    width: {{ $dimensions['width'] }}px;
    height: {{ $dimensions['height'] }}px;
    background-color: {{ $background_color ?? '#0F172A' }};
    overflow: hidden;
    color: #F8FAFC;
}

/* Radial glow in center */
.ae-glow {
    position: absolute;
    top: 35%;
    left: 50%;
    width: 700px;
    height: 400px;
    margin-left: -350px;
    margin-top: -200px;
    border-radius: 50%;
    background: radial-gradient(ellipse at center, rgba(180,140,0,0.18) 0%, transparent 70%);
    z-index: 0;
}

/* Background image */
@if(!empty($assets['background']))
.ae-bg {
    position: absolute;
    top: 0; left: 0; right: 0; bottom: 0;
    background-image: url('{{ $assets['background'] }}');
    background-size: cover;
    background-position: center;
    opacity: 0.05;
    z-index: 0;
}
@endif

/* Top gold stripe */
.ae-top-stripe {
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 8px;
    background: linear-gradient(to right, {{ $border_color ?? '#B8860B' }}, #FFD700, {{ $border_color ?? '#B8860B' }});
    z-index: 5;
}
/* Bottom gold stripe */
.ae-bottom-stripe {
    position: absolute;
    bottom: 0; left: 0; right: 0;
    height: 8px;
    background: linear-gradient(to right, {{ $border_color ?? '#B8860B' }}, #FFD700, {{ $border_color ?? '#B8860B' }});
    z-index: 5;
}

/* CSS laurel branches — left side */
/* Built from stacked border-arcs */
.ae-laurel {
    position: absolute;
    top: 50%;
    z-index: 3;
}
.ae-laurel--left {
    left: 48px;
    margin-top: -130px;
}
.ae-laurel--right {
    right: 48px;
    margin-top: -130px;
    transform: scaleX(-1);
}

/* Each leaf: an ellipse rotated to form a laurel-like arc */
.ae-leaf {
    position: absolute;
    width: 22px;
    height: 38px;
    border-radius: 50% 50% 50% 50% / 60% 60% 40% 40%;
    background: {{ $border_color ?? '#B8860B' }};
    opacity: 0.85;
    transform-origin: bottom center;
}
.ae-leaf:nth-child(1)  { bottom: 0;   left: 8px;  transform: rotate(-5deg); }
.ae-leaf:nth-child(2)  { bottom: 32px; left: 0px;  transform: rotate(-18deg); }
.ae-leaf:nth-child(3)  { bottom: 62px; left: 0px;  transform: rotate(-32deg); }
.ae-leaf:nth-child(4)  { bottom: 90px; left: 6px;  transform: rotate(-48deg); }
.ae-leaf:nth-child(5)  { bottom: 116px; left: 14px; transform: rotate(-62deg); }
.ae-leaf:nth-child(6)  { bottom: 140px; left: 24px; transform: rotate(-76deg); }
.ae-leaf:nth-child(7)  { bottom: 160px; left: 36px; transform: rotate(-88deg); }

/* Laurel tie at bottom */
.ae-laurel-tie {
    position: absolute;
    bottom: -12px;
    left: 50%;
    margin-left: -16px;
    width: 32px;
    height: 12px;
    background: {{ $border_color ?? '#B8860B' }};
    border-radius: 4px;
}

/* Main content — centered column */
.ae-content {
    position: absolute;
    top: 8px;
    left: 120px;
    right: 120px;
    bottom: 8px;
    z-index: 4;
    text-align: center;
    padding: 52px 40px 52px 40px;
}

/* Logo + org section */
.ae-logo {
    display: block;
    margin: 0 auto 12px auto;
    width: 80px;
    height: 80px;
    object-fit: contain;
}
.ae-org-name {
    font-size: 20px;
    font-weight: 600;
    color: {{ $border_color ?? '#FFD700' }};
    letter-spacing: 0.18em;
    text-transform: uppercase;
    margin: 0 0 4px 0;
}
.ae-org-tagline {
    font-size: 15px;
    color: rgba(248,250,252,0.6);
    margin: 0 0 24px 0;
    letter-spacing: 0.06em;
}

/* Award of Excellence title */
.ae-award-label {
    font-size: 16px;
    font-weight: 400;
    letter-spacing: 0.4em;
    text-transform: uppercase;
    color: {{ $border_color ?? '#FFD700' }};
    margin: 0 0 8px 0;
}
.ae-title {
    font-size: 64px;
    font-weight: 600;
    color: #FFFFFF;
    line-height: 1.1;
    margin: 0 0 10px 0;
    text-shadow: 0 2px 12px rgba(180,140,0,0.4);
}

/* Gold divider */
.ae-divider {
    border: none;
    height: 2px;
    background: linear-gradient(to right, transparent, {{ $border_color ?? '#FFD700' }}, transparent);
    margin: 14px auto;
    width: 50%;
}

/* "Presented to" */
.ae-presented {
    font-size: 16px;
    letter-spacing: 0.25em;
    text-transform: uppercase;
    color: rgba(248,250,252,0.5);
    margin: 0 0 6px 0;
}

/* Recipient name — very large */
.ae-recipient {
    font-size: 72px;
    font-weight: 600;
    color: {{ $border_color ?? '#FFD700' }};
    margin: 0 0 12px 0;
    line-height: 1.1;
    text-shadow: 0 2px 16px rgba(180,140,0,0.5);
}

/* Statement */
.ae-statement {
    font-size: 20px;
    color: rgba(248,250,252,0.75);
    line-height: 1.65;
    margin: 0 auto 20px auto;
    max-width: 800px;
}

/* Fields — horizontally stacked pills */
.ae-fields {
    margin-bottom: 20px;
}
.ae-field-pill {
    display: inline-block;
    background: rgba(255,255,255,0.08);
    border: 1px solid rgba(180,140,0,0.4);
    border-radius: 4px;
    padding: 6px 18px;
    margin: 4px 6px;
    font-size: 17px;
    color: rgba(248,250,252,0.85);
}
.ae-field-pill strong {
    color: {{ $border_color ?? '#FFD700' }};
    font-weight: 600;
    margin-right: 6px;
}

/* Footer — signatures table */
.ae-footer {
    position: absolute;
    bottom: 40px;
    left: 120px;
    right: 120px;
    z-index: 4;
}
.ae-signatures {
    display: table;
    width: 100%;
    table-layout: fixed;
}
.ae-sig-cell {
    display: table-cell;
    text-align: center;
    vertical-align: bottom;
    padding: 0 20px;
}
.ae-sig-img {
    display: block;
    margin: 0 auto 4px auto;
    width: 160px;
    height: 70px;
    object-fit: contain;
    opacity: 0.9;
}
.ae-sig-line {
    display: block;
    width: 60%;
    margin: 0 auto 5px auto;
    border-top: 1px solid rgba(180,140,0,0.6);
}
.ae-sig-label {
    font-size: 13px;
    font-weight: 600;
    letter-spacing: 0.14em;
    text-transform: uppercase;
    color: rgba(248,250,252,0.6);
}
</style>
</head>
<body>
<div class="ae-outer">
    <div class="ae-glow"></div>
    @if(!empty($assets['background']))
        <div class="ae-bg"></div>
    @endif
    <div class="ae-top-stripe"></div>
    <div class="ae-bottom-stripe"></div>

    <!-- Laurel branches -->
    <div class="ae-laurel ae-laurel--left">
        <div class="ae-leaf"></div>
        <div class="ae-leaf"></div>
        <div class="ae-leaf"></div>
        <div class="ae-leaf"></div>
        <div class="ae-leaf"></div>
        <div class="ae-leaf"></div>
        <div class="ae-leaf"></div>
        <div class="ae-laurel-tie"></div>
    </div>
    <div class="ae-laurel ae-laurel--right">
        <div class="ae-leaf"></div>
        <div class="ae-leaf"></div>
        <div class="ae-leaf"></div>
        <div class="ae-leaf"></div>
        <div class="ae-leaf"></div>
        <div class="ae-leaf"></div>
        <div class="ae-leaf"></div>
        <div class="ae-laurel-tie"></div>
    </div>

    <!-- Main content -->
    <div class="ae-content">
        @if(!empty($assets['logo']))
            <img class="ae-logo" src="{{ $assets['logo'] }}" alt="Logo">
        @endif
        @if(!empty($header['center']['heading_en']))
            <p class="ae-org-name">{{ mb_strtoupper($header['center']['heading_en']) }}</p>
        @endif
        @if(!empty($header['center']['tagline']))
            <p class="ae-org-tagline">{{ $header['center']['tagline'] }}</p>
        @endif

        <p class="ae-award-label">Presents the</p>
        <h1 class="ae-title">{{ $title['text'] ?: ($title['fallback'] ?? 'Award of Excellence') }}</h1>

        <hr class="ae-divider">

        <p class="ae-presented">Presented to</p>

        @php
            $recipientField = collect($fields ?? [])->first(fn($f) => in_array($f['key'] ?? '', ['name','recipient_name','full_name']));
            $recipientDisplay = $recipientField['display'] ?? '';
        @endphp
        <h2 class="ae-recipient">{{ $recipientDisplay ?: '&nbsp;' }}</h2>

        @if(!empty($statement['text']))
            <div class="ae-statement">{!! $statement['text'] !!}</div>
        @endif

        @if(!empty($fields))
            <div class="ae-fields">
                @foreach($fields as $field)
                    @if(!in_array($field['key'] ?? '', ['name','recipient_name','full_name']))
                        <span class="ae-field-pill">
                            <strong>{{ $field['label'] }}</strong>{!! $field['display'] !!}
                        </span>
                    @endif
                @endforeach
            </div>
        @endif
    </div>

    <!-- Signatures -->
    @if(!empty($footer['signatories']))
        <div class="ae-footer">
            <div class="ae-signatures">
                @foreach($footer['signatories'] as $sig)
                    <div class="ae-sig-cell">
                        @if(!empty($sig['asset']))
                            <img class="ae-sig-img" src="{{ $sig['asset'] }}" alt="Signature">
                        @endif
                        <span class="ae-sig-line"></span>
                        <span class="ae-sig-label">{{ $sig['label'] ?? '' }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
</body>
</html>
