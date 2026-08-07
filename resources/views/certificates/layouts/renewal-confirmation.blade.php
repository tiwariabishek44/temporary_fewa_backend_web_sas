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
    color: #1F2937;
}

/* Clean document-style layout */
.rc-outer {
    position: relative;
    width: {{ $dimensions['width'] }}px;
    height: {{ $dimensions['height'] }}px;
    background-color: {{ $background_color ?? '#FFFFFF' }};
    overflow: hidden;
}

/* Header bar with brand color */
.rc-header-bar {
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 100px;
    background: {{ $border_color ?? '#1D4ED8' }};
    z-index: 2;
}
.rc-header-bar-bottom-accent {
    position: absolute;
    bottom: 0; left: 0; right: 0;
    height: 6px;
    background: linear-gradient(to right, rgba(255,255,255,0.0), rgba(255,255,255,0.3), rgba(255,255,255,0.0));
}

/* Header row: logo left, org info center, "RENEWAL" badge right */
.rc-header-table {
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 100px;
    z-index: 3;
    display: table;
    width: 100%;
    padding: 0 64px;
    table-layout: fixed;
}
.rc-header-left, .rc-header-center, .rc-header-right {
    display: table-cell;
    vertical-align: middle;
}
.rc-header-center { text-align: center; }
.rc-header-right { text-align: right; width: 180px; }
.rc-header-left { width: 140px; }

.rc-logo {
    width: 72px;
    height: 72px;
    object-fit: contain;
}
.rc-org-name {
    font-size: 22px;
    font-weight: 600;
    color: #FFFFFF;
    margin: 0 0 4px 0;
    letter-spacing: 0.04em;
}
.rc-org-sub {
    font-size: 15px;
    color: rgba(255,255,255,0.75);
    margin: 0;
}

/* "RENEWAL" badge */
.rc-badge {
    display: inline-block;
    background: rgba(255,255,255,0.18);
    border: 2px solid rgba(255,255,255,0.5);
    border-radius: 6px;
    padding: 8px 18px;
    font-size: 14px;
    font-weight: 600;
    letter-spacing: 0.22em;
    text-transform: uppercase;
    color: #FFFFFF;
}

/* Vertical left accent strip for content area */
.rc-left-strip {
    position: absolute;
    top: 100px; bottom: 0; left: 0;
    width: 8px;
    background: {{ $border_color ?? '#1D4ED8' }};
    z-index: 2;
}

/* Main content area */
.rc-content {
    position: absolute;
    top: 120px;
    left: 40px;
    right: 64px;
    bottom: 80px;
    z-index: 3;
    padding-left: 40px;
}

/* Document title row */
.rc-doc-title {
    font-size: 38px;
    font-weight: 600;
    color: #111827;
    margin: 0 0 6px 0;
    letter-spacing: 0.01em;
}
.rc-doc-subtitle {
    font-size: 18px;
    color: #6B7280;
    margin: 0 0 28px 0;
    letter-spacing: 0.02em;
}

/* Confirmation box — the renewal period statement */
.rc-period-box {
    background: #F0F7FF;
    border-left: 5px solid {{ $border_color ?? '#1D4ED8' }};
    padding: 20px 28px;
    margin-bottom: 32px;
}
.rc-period-label {
    font-size: 14px;
    font-weight: 600;
    letter-spacing: 0.18em;
    text-transform: uppercase;
    color: {{ $border_color ?? '#1D4ED8' }};
    margin: 0 0 8px 0;
}
.rc-period-text {
    font-size: 26px;
    font-weight: 600;
    color: #111827;
    margin: 0;
    line-height: 1.4;
}

/* Statement text */
.rc-statement {
    font-size: 20px;
    color: #374151;
    line-height: 1.7;
    margin-bottom: 28px;
    max-width: 900px;
}

/* Fields — clean document rows with dotted rule */
.rc-fields {
    margin-bottom: 32px;
}
.rc-field-row {
    display: table;
    width: 100%;
    border-bottom: 1px dotted #D1D5DB;
    padding: 10px 0;
}
.rc-field-label {
    display: table-cell;
    width: 280px;
    font-size: 18px;
    font-weight: 600;
    color: #374151;
    vertical-align: middle;
}
.rc-field-value {
    display: table-cell;
    font-size: 18px;
    color: #111827;
    vertical-align: middle;
}

/* Footer: document number + signature side by side */
.rc-footer {
    position: absolute;
    bottom: 0; left: 40px; right: 64px;
    z-index: 3;
    display: table;
    width: calc(100% - 40px - 64px);
    padding-left: 40px;
    border-top: 2px solid {{ $border_color ?? '#1D4ED8' }};
    padding-top: 16px;
}
.rc-footer-left {
    display: table-cell;
    vertical-align: middle;
    font-size: 14px;
    color: #6B7280;
}
.rc-footer-sigs {
    display: table-cell;
    vertical-align: bottom;
    text-align: right;
}

/* Single signature block */
.rc-sig {
    display: inline-block;
    text-align: center;
    min-width: 200px;
}
.rc-sig-img {
    display: block;
    margin: 0 auto 4px auto;
    width: 160px;
    height: 60px;
    object-fit: contain;
}
.rc-sig-line {
    display: block;
    width: 180px;
    margin: 0 auto 4px auto;
    border-top: 1px solid #374151;
}
.rc-sig-label {
    font-size: 13px;
    font-weight: 600;
    letter-spacing: 0.1em;
    text-transform: uppercase;
    color: #374151;
}

/* Watermark RENEWED text */
.rc-watermark {
    position: absolute;
    top: 50%;
    right: 100px;
    z-index: 1;
    font-size: 180px;
    font-weight: 600;
    color: rgba(29,78,216,0.04);
    letter-spacing: 0.06em;
    text-transform: uppercase;
    transform: rotate(-25deg);
    transform-origin: center center;
    margin-top: -90px;
    white-space: nowrap;
}
</style>
</head>
<body>
<div class="rc-outer">
    <!-- Watermark -->
    <div class="rc-watermark">RENEWED</div>

    <!-- Header bar -->
    <div class="rc-header-bar">
        <div class="rc-header-bar-bottom-accent"></div>
    </div>
    <div class="rc-header-table">
        <div class="rc-header-left">
            @if(!empty($assets['logo']))
                <img class="rc-logo" src="{{ $assets['logo'] }}" alt="Logo">
            @endif
        </div>
        <div class="rc-header-center">
            @if(!empty($header['center']['heading_en']))
                <p class="rc-org-name">{{ $header['center']['heading_en'] }}</p>
            @elseif(!empty($header['center']['heading_ne']))
                <p class="rc-org-name">{{ $header['center']['heading_ne'] }}</p>
            @endif
            @if(!empty($header['center']['tagline']))
                <p class="rc-org-sub">{{ $header['center']['tagline'] }}</p>
            @endif
        </div>
        <div class="rc-header-right">
            <span class="rc-badge">Renewal</span>
        </div>
    </div>

    <!-- Left accent strip -->
    <div class="rc-left-strip"></div>

    <!-- Content -->
    <div class="rc-content">
        <h1 class="rc-doc-title">{{ $title['text'] ?: ($title['fallback'] ?? 'Renewal Confirmation') }}</h1>
        <p class="rc-doc-subtitle">Official confirmation of membership renewal</p>

        <!-- Renewal period statement box -->
        @if(!empty($statement['text']))
            <div class="rc-period-box">
                <p class="rc-period-label">Renewal Period</p>
                <p class="rc-period-text">{!! $statement['text'] !!}</p>
            </div>
        @endif

        <!-- Fields as document rows -->
        @if(!empty($fields))
            <div class="rc-fields">
                @foreach($fields as $field)
                    <div class="rc-field-row">
                        <div class="rc-field-label">{{ $field['label'] }}</div>
                        <div class="rc-field-value">{!! $field['display'] !!}</div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <!-- Footer: metadata + signature -->
    <div class="rc-footer">
        <div class="rc-footer-left">
            @if(!empty($header['left']['title']))
                {{ $header['left']['title'] }}<br>
            @endif
            @if(!empty($header['left']['subtitle']))
                {{ $header['left']['subtitle'] }}
            @endif
        </div>
        <div class="rc-footer-sigs">
            @php
                $primarySig = collect($footer['signatories'] ?? [])->first(fn($s) => ($s['variant'] ?? '') !== 'seal');
            @endphp
            @if($primarySig)
                <div class="rc-sig">
                    @if(!empty($primarySig['asset']))
                        <img class="rc-sig-img" src="{{ $primarySig['asset'] }}" alt="Signature">
                    @endif
                    <span class="rc-sig-line"></span>
                    <span class="rc-sig-label">{{ $primarySig['label'] ?? '' }}</span>
                </div>
            @endif
        </div>
    </div>
</div>
</body>
</html>
