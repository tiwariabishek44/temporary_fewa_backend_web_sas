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
}

.mc-outer {
    position: relative;
    width: {{ $dimensions['width'] }}px;
    height: {{ $dimensions['height'] }}px;
    background-color: {{ $background_color ?? '#FFFDF7' }};
    overflow: hidden;
}

/* Background image layer */
.mc-bg {
    position: absolute;
    top: 0; left: 0; right: 0; bottom: 0;
    @if(!empty($assets['background']))
    background-image: url('{{ $assets['background'] }}');
    background-size: cover;
    background-position: center;
    background-repeat: no-repeat;
    opacity: 0.08;
    @endif
    z-index: 0;
}

/* Outer decorative border */
.mc-border-outer {
    position: absolute;
    top: 20px; left: 20px; right: 20px; bottom: 20px;
    border: 6px solid {{ $border_color ?? '#8B6914' }};
    z-index: 1;
}

/* Inner decorative border */
.mc-border-inner {
    position: absolute;
    top: 32px; left: 32px; right: 32px; bottom: 32px;
    border: 2px solid {{ $border_color ?? '#8B6914' }};
    z-index: 1;
}

/* Corner ornaments using pure CSS */
.mc-corner {
    position: absolute;
    width: 60px;
    height: 60px;
    z-index: 2;
}
.mc-corner--tl { top: 14px; left: 14px; border-top: 8px solid {{ $border_color ?? '#8B6914' }}; border-left: 8px solid {{ $border_color ?? '#8B6914' }}; }
.mc-corner--tr { top: 14px; right: 14px; border-top: 8px solid {{ $border_color ?? '#8B6914' }}; border-right: 8px solid {{ $border_color ?? '#8B6914' }}; }
.mc-corner--bl { bottom: 14px; left: 14px; border-bottom: 8px solid {{ $border_color ?? '#8B6914' }}; border-left: 8px solid {{ $border_color ?? '#8B6914' }}; }
.mc-corner--br { bottom: 14px; right: 14px; border-bottom: 8px solid {{ $border_color ?? '#8B6914' }}; border-right: 8px solid {{ $border_color ?? '#8B6914' }}; }

/* Content wrapper */
.mc-content {
    position: absolute;
    top: 50px; left: 60px; right: 60px; bottom: 50px;
    z-index: 3;
}

/* Header: logo left, org info center, seal right — using table layout */
.mc-header {
    display: table;
    width: 100%;
    table-layout: fixed;
    margin-bottom: 28px;
}
.mc-header-cell {
    display: table-cell;
    vertical-align: middle;
}
.mc-header-cell--left {
    width: 140px;
    text-align: left;
}
.mc-header-cell--center {
    text-align: center;
}
.mc-header-cell--right {
    width: 140px;
    text-align: right;
}

.mc-logo {
    width: 110px;
    height: 110px;
    object-fit: contain;
}

/* Decorative seal placeholder (CSS-only ring) */
.mc-seal {
    display: inline-block;
    width: 100px;
    height: 100px;
    border-radius: 50%;
    border: 4px solid {{ $border_color ?? '#8B6914' }};
    position: relative;
}
.mc-seal-inner {
    position: absolute;
    top: 8px; left: 8px; right: 8px; bottom: 8px;
    border-radius: 50%;
    border: 2px dashed {{ $border_color ?? '#8B6914' }};
}

.mc-org-name {
    font-size: 32px;
    font-weight: 600;
    color: {{ $border_color ?? '#8B1E3F' }};
    margin: 0 0 6px 0;
}
.mc-org-tagline {
    font-size: 18px;
    color: #4B5563;
    margin: 0;
}

/* Horizontal rule */
.mc-rule {
    border: none;
    border-top: 3px solid {{ $border_color ?? '#8B6914' }};
    margin: 0 0 24px 0;
}

/* Certificate title banner */
.mc-title-wrap {
    text-align: center;
    margin-bottom: 20px;
}
.mc-title-en {
    font-size: 52px;
    font-weight: 600;
    letter-spacing: 0.12em;
    color: {{ $border_color ?? '#8B1E3F' }};
    margin: 0;
    text-transform: uppercase;
}

/* Statement section */
.mc-statement {
    text-align: center;
    font-size: 22px;
    color: #374151;
    line-height: 1.7;
    margin-bottom: 20px;
    padding: 0 80px;
}

/* Fields — two-column table */
.mc-fields {
    margin: 0 60px 24px 60px;
}
.mc-field-row {
    display: table;
    width: 100%;
    margin-bottom: 12px;
}
.mc-field-label {
    display: table-cell;
    width: 220px;
    font-size: 20px;
    font-weight: 600;
    color: #1F2937;
    vertical-align: top;
    padding-right: 12px;
}
.mc-field-sep {
    display: table-cell;
    width: 16px;
    font-size: 20px;
    color: #6B7280;
    vertical-align: top;
}
.mc-field-value {
    display: table-cell;
    font-size: 20px;
    color: #111827;
    vertical-align: top;
    border-bottom: 1px dotted #9CA3AF;
    padding-bottom: 8px;
}

/* Signatures footer — absolute positioned at bottom */
.mc-footer {
    position: absolute;
    bottom: 0; left: 0; right: 0;
}
.mc-footer-divider {
    border: none;
    border-top: 2px solid {{ $border_color ?? '#8B6914' }};
    margin-bottom: 20px;
}
.mc-signatures {
    display: table;
    width: 100%;
    table-layout: fixed;
}
.mc-sig-cell {
    display: table-cell;
    text-align: center;
    vertical-align: bottom;
    padding: 0 20px;
}
.mc-sig-image {
    display: block;
    margin: 0 auto 4px auto;
    width: 180px;
    height: 80px;
    object-fit: contain;
}
.mc-sig-line {
    display: block;
    width: 80%;
    margin: 0 auto 6px auto;
    border-top: 1px solid #374151;
}
.mc-sig-label {
    font-size: 15px;
    font-weight: 600;
    letter-spacing: 0.1em;
    text-transform: uppercase;
    color: #374151;
}
</style>
</head>
<body>
<div class="mc-outer">
    <div class="mc-bg"></div>
    <div class="mc-border-outer"></div>
    <div class="mc-border-inner"></div>
    <div class="mc-corner mc-corner--tl"></div>
    <div class="mc-corner mc-corner--tr"></div>
    <div class="mc-corner mc-corner--bl"></div>
    <div class="mc-corner mc-corner--br"></div>

    <div class="mc-content">
        <!-- Header row: logo | org info | seal -->
        <div class="mc-header">
            <div class="mc-header-cell mc-header-cell--left">
                @if(!empty($assets['logo']))
                    <img class="mc-logo" src="{{ $assets['logo'] }}" alt="Organization Logo">
                @endif
            </div>
            <div class="mc-header-cell mc-header-cell--center">
                @if(!empty($header['center']['heading_ne']))
                    <p class="mc-org-name">{{ $header['center']['heading_ne'] }}</p>
                @endif
                @if(!empty($header['center']['heading_en']))
                    <p class="mc-org-tagline">{{ $header['center']['heading_en'] }}</p>
                @endif
                @if(!empty($header['center']['tagline']))
                    <p class="mc-org-tagline">{{ $header['center']['tagline'] }}</p>
                @endif
            </div>
            <div class="mc-header-cell mc-header-cell--right">
                <div class="mc-seal"><div class="mc-seal-inner"></div></div>
            </div>
        </div>

        <hr class="mc-rule">

        <!-- Certificate title -->
        <div class="mc-title-wrap">
            <h1 class="mc-title-en">{{ $title['text'] ?: ($title['fallback'] ?? 'Membership Certificate') }}</h1>
        </div>

        <!-- Statement -->
        @if(!empty($statement['text']))
            <div class="mc-statement">{!! $statement['text'] !!}</div>
        @endif

        <!-- Fields -->
        @if(!empty($fields))
            <div class="mc-fields">
                @foreach($fields as $field)
                    <div class="mc-field-row">
                        <div class="mc-field-label">{{ $field['label'] }}</div>
                        <div class="mc-field-sep">:</div>
                        <div class="mc-field-value">{!! $field['display'] !!}</div>
                    </div>
                @endforeach
            </div>
        @endif

        <!-- Footer signatures -->
        <div class="mc-footer">
            <hr class="mc-footer-divider">
            @if(!empty($footer['signatories']))
                <div class="mc-signatures">
                    @foreach($footer['signatories'] as $sig)
                        <div class="mc-sig-cell">
                            @if(!empty($sig['asset']))
                                <img class="mc-sig-image" src="{{ $sig['asset'] }}" alt="Signature">
                            @endif
                            <span class="mc-sig-line"></span>
                            <span class="mc-sig-label">{{ $sig['label'] ?? '' }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
</body>
</html>
