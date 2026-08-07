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

/* ── Outer shell ── */
.tc-outer {
    position: relative;
    width: {{ $dimensions['width'] }}px;
    height: {{ $dimensions['height'] }}px;
    background-color: {{ $background_color ?? '#F0F7FF' }};
    overflow: hidden;
}

/* Left accent sidebar */
.tc-sidebar {
    position: absolute;
    top: 0; left: 0;
    width: 200px;
    height: 100%;
    background: {{ $border_color ?? '#1D4ED8' }};
    z-index: 1;
}
.tc-sidebar-stripe {
    position: absolute;
    top: 0; right: 0;
    width: 12px;
    height: 100%;
    background: rgba(255,255,255,0.25);
}

/* Badge graphic (CSS-only) in sidebar */
.tc-badge {
    position: absolute;
    top: 50%;
    left: 0;
    width: 200px;
    text-align: center;
    /* vertically centre the badge */
    margin-top: -120px;
}
.tc-badge-ring {
    display: inline-block;
    width: 130px;
    height: 130px;
    border-radius: 50%;
    background: rgba(255,255,255,0.15);
    border: 5px solid rgba(255,255,255,0.6);
    position: relative;
}
.tc-badge-ring-inner {
    position: absolute;
    top: 10px; left: 10px; right: 10px; bottom: 10px;
    border-radius: 50%;
    border: 2px solid rgba(255,255,255,0.4);
}
.tc-badge-checkmark {
    position: absolute;
    top: 50%;
    left: 50%;
    margin-top: -22px;
    margin-left: -16px;
    font-size: 44px;
    color: #FFFFFF;
    font-weight: 600;
    line-height: 1;
}
.tc-badge-label {
    margin-top: 12px;
    font-size: 13px;
    font-weight: 600;
    letter-spacing: 0.18em;
    text-transform: uppercase;
    color: rgba(255,255,255,0.85);
}

/* Logo in sidebar top */
.tc-sidebar-logo {
    position: absolute;
    top: 36px;
    left: 0;
    width: 200px;
    text-align: center;
}
.tc-sidebar-logo img {
    width: 80px;
    height: 80px;
    object-fit: contain;
}

/* Right main content area */
.tc-main {
    position: absolute;
    top: 0;
    left: 200px;
    right: 0;
    height: 100%;
    padding: 60px 72px 60px 64px;
    z-index: 2;
}

/* Header bar: org name + background strip */
.tc-header-strip {
    background: {{ $border_color ?? '#1D4ED8' }};
    margin: -60px -72px 40px -64px;
    padding: 18px 64px;
    height: 80px;
    display: table;
    width: calc(100% + 136px);
}
.tc-header-strip-text {
    display: table-cell;
    vertical-align: middle;
    color: #FFFFFF;
    font-size: 20px;
    font-weight: 600;
    letter-spacing: 0.08em;
}

/* "Certificate of Completion" label */
.tc-cert-of {
    font-size: 18px;
    font-weight: 400;
    letter-spacing: 0.3em;
    text-transform: uppercase;
    color: #6B7280;
    margin: 0 0 8px 0;
}

/* Course name — the most prominent element */
.tc-course-name {
    font-size: 56px;
    font-weight: 600;
    color: {{ $border_color ?? '#1D4ED8' }};
    line-height: 1.15;
    margin: 0 0 28px 0;
}

/* "Presented to" label */
.tc-presented {
    font-size: 18px;
    letter-spacing: 0.1em;
    text-transform: uppercase;
    color: #6B7280;
    margin: 0 0 6px 0;
}

/* Recipient name */
.tc-recipient {
    font-size: 44px;
    font-weight: 600;
    color: #111827;
    margin: 0 0 32px 0;
    border-bottom: 3px solid {{ $border_color ?? '#1D4ED8' }};
    padding-bottom: 16px;
}

/* Statement text */
.tc-statement {
    font-size: 20px;
    color: #374151;
    line-height: 1.6;
    margin-bottom: 28px;
}

/* Fields: inline pill rows */
.tc-fields {
    margin-bottom: 36px;
}
.tc-field-row {
    display: table;
    width: 100%;
    margin-bottom: 10px;
}
.tc-field-icon {
    display: table-cell;
    width: 32px;
    vertical-align: middle;
}
.tc-field-dot {
    display: inline-block;
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: {{ $border_color ?? '#1D4ED8' }};
}
.tc-field-label {
    display: table-cell;
    width: 200px;
    font-size: 18px;
    font-weight: 600;
    color: #374151;
    vertical-align: middle;
}
.tc-field-value {
    display: table-cell;
    font-size: 18px;
    color: #111827;
    vertical-align: middle;
}

/* Single signature block at bottom-right */
.tc-footer {
    position: absolute;
    bottom: 60px;
    right: 72px;
    text-align: center;
    min-width: 240px;
}
.tc-footer-sig-img {
    display: block;
    margin: 0 auto 4px auto;
    width: 200px;
    height: 80px;
    object-fit: contain;
}
.tc-footer-sig-line {
    display: block;
    width: 220px;
    margin: 0 auto 6px auto;
    border-top: 1px solid #374151;
}
.tc-footer-sig-label {
    font-size: 14px;
    font-weight: 600;
    letter-spacing: 0.12em;
    text-transform: uppercase;
    color: #374151;
}

/* Issue date bottom-left */
.tc-footer-date {
    position: absolute;
    bottom: 60px;
    left: 64px;
    font-size: 16px;
    color: #6B7280;
}
</style>
</head>
<body>
<div class="tc-outer">
    <!-- Background watermark -->
    @if(!empty($assets['background']))
        <div style="position:absolute;top:0;left:200px;right:0;bottom:0;background-image:url('{{ $assets['background'] }}');background-size:cover;background-position:center;opacity:0.04;z-index:0;"></div>
    @endif

    <!-- Left sidebar -->
    <div class="tc-sidebar">
        <div class="tc-sidebar-stripe"></div>
        <!-- Logo in sidebar -->
        @if(!empty($assets['logo']))
            <div class="tc-sidebar-logo">
                <img src="{{ $assets['logo'] }}" alt="Logo">
            </div>
        @endif
        <!-- CSS badge -->
        <div class="tc-badge">
            <div class="tc-badge-ring">
                <div class="tc-badge-ring-inner"></div>
                <span class="tc-badge-checkmark">&#10003;</span>
            </div>
            <div class="tc-badge-label">Completed</div>
        </div>
    </div>

    <!-- Main content -->
    <div class="tc-main">
        <!-- Header strip -->
        <div class="tc-header-strip">
            <div class="tc-header-strip-text">
                @if(!empty($header['center']['heading_en']))
                    {{ $header['center']['heading_en'] }}
                @elseif(!empty($header['left']['title']))
                    {{ $header['left']['title'] }}
                @else
                    Certificate of Completion
                @endif
            </div>
        </div>

        <p class="tc-cert-of">Certificate of Completion</p>

        <!-- Course name is the title field -->
        <h1 class="tc-course-name">{{ $title['text'] ?: ($title['fallback'] ?? 'Training Program') }}</h1>

        <p class="tc-presented">Presented to</p>

        <!-- Recipient comes from statement or first field with key=name -->
        @php
            $recipientField = collect($fields ?? [])->first(fn($f) => in_array($f['key'] ?? '', ['name','recipient_name','full_name']));
            $recipientDisplay = $recipientField['display'] ?? '';
        @endphp
        <h2 class="tc-recipient">{{ $recipientDisplay ?: '&nbsp;' }}</h2>

        @if(!empty($statement['text']))
            <div class="tc-statement">{!! $statement['text'] !!}</div>
        @endif

        <!-- Remaining fields (skip recipient if already shown) -->
        @if(!empty($fields))
            <div class="tc-fields">
                @foreach($fields as $field)
                    @if(!in_array($field['key'] ?? '', ['name','recipient_name','full_name']))
                        <div class="tc-field-row">
                            <div class="tc-field-icon"><span class="tc-field-dot"></span></div>
                            <div class="tc-field-label">{{ $field['label'] }}</div>
                            <div class="tc-field-value">{!! $field['display'] !!}</div>
                        </div>
                    @endif
                @endforeach
            </div>
        @endif

        <!-- Single signature (first non-seal signatory) -->
        @php
            $primarySig = collect($footer['signatories'] ?? [])->first(fn($s) => ($s['variant'] ?? '') !== 'seal');
        @endphp
        @if($primarySig)
            <div class="tc-footer">
                @if(!empty($primarySig['asset']))
                    <img class="tc-footer-sig-img" src="{{ $primarySig['asset'] }}" alt="Signature">
                @endif
                <span class="tc-footer-sig-line"></span>
                <span class="tc-footer-sig-label">{{ $primarySig['label'] ?? '' }}</span>
            </div>
        @endif
    </div>
</div>
</body>
</html>
