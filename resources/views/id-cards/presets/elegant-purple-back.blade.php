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
        background: #FAFAFD;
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
        overflow: hidden;
    }
    .top-accent {
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 5px;
        background: linear-gradient(90deg, {{ $colors['primary'] }}, {{ $colors['accent'] }});
    }
    .diagonal-corner {
        position: absolute;
        bottom: -40px;
        left: -40px;
        width: 160px;
        height: 160px;
        background: {{ $colors['primary'] }};
        transform: rotate(45deg);
        opacity: 0.06;
    }
    .logo-area {
        margin-bottom: 14px;
    }
    .logo-area img {
        max-width: 70px;
        max-height: 55px;
        object-fit: contain;
    }
    .org-notice {
        font-size: 13px;
        color: #555;
        line-height: 1.6;
        margin-bottom: 18px;
        max-width: 480px;
    }
    .qr-code {
        width: 155px;
        height: 155px;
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
        margin-bottom: 14px;
    }
    .purple-divider {
        width: 60px;
        height: 2px;
        background: {{ $colors['accent'] }};
        margin-bottom: 14px;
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
    <div class="top-accent"></div>
    <div class="diagonal-corner"></div>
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
    <div class="purple-divider"></div>
    <div class="return-notice">If found, please return to the address above.</div>
</div>
</body>
</html>
