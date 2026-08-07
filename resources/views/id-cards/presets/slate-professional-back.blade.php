<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<style>
    @font-face {
        font-family: 'NotoSans';
        src: url('{!! $fonts['notoSansRegular'] !!}') format('truetype');
        font-weight: 400;
    }
    @font-face {
        font-family: 'NotoSans';
        src: url('{!! $fonts['notoSansSemiBold'] !!}') format('truetype');
        font-weight: 600;
    }
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body {
        width: {{ $dimensions['width'] }}px;
        height: {{ $dimensions['height'] }}px;
        font-family: 'NotoSans', sans-serif;
        overflow: hidden;
        background: #FFFFFF;
    }
    .card {
        width: 100%;
        height: 100%;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
        padding: 40px 60px;
        position: relative;
    }
    .left-bar {
        position: absolute;
        top: 0;
        left: 0;
        width: 6px;
        height: 100%;
        background: {{ $colors['primary'] }};
    }
    .accent-strip {
        position: absolute;
        top: 0;
        left: 6px;
        width: 3px;
        height: 100%;
        background: {{ $colors['accent'] }};
    }
    .logo-area {
        margin-bottom: 16px;
    }
    .logo-area img {
        max-width: 75px;
        max-height: 55px;
        object-fit: contain;
    }
    .org-notice {
        font-size: 13px;
        color: #555;
        line-height: 1.6;
        margin-bottom: 20px;
        max-width: 480px;
    }
    .qr-code {
        width: 160px;
        height: 160px;
        border: 2px solid {{ $colors['primary'] }};
        padding: 4px;
        margin-bottom: 16px;
    }
    .qr-code img {
        width: 100%;
        height: 100%;
    }
    .serial-number {
        font-size: 11px;
        font-weight: 600;
        color: {{ $colors['primary'] }};
        letter-spacing: 2px;
        margin-bottom: 16px;
    }
    .slate-divider {
        width: 80px;
        height: 2px;
        background: {{ $colors['accent'] }};
        margin-bottom: 16px;
    }
    .return-notice {
        font-size: 11px;
        color: #888;
        max-width: 400px;
        line-height: 1.5;
    }
</style>
</head>
<body>
<div class="card">
    <div class="left-bar"></div>
    <div class="accent-strip"></div>
    @if($logo)
    <div class="logo-area">
        <img src="{!! $logo !!}" alt="Logo">
    </div>
    @endif
    <div class="org-notice">This card is property of the organization.</div>
    <div class="qr-code">
        <img src="{!! $qr_code !!}" alt="QR Code">
    </div>
    <div class="serial-number">{{ $serial }}</div>
    <div class="slate-divider"></div>
    <div class="return-notice">If found, please return to the address above.</div>
</div>
</body>
</html>
