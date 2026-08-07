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
    .gradient-strip-top {
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 80px;
        background: linear-gradient(135deg, {{ $colors['primary'] }}, {{ $colors['secondary'] }});
    }
    .gradient-strip-bottom {
        position: absolute;
        bottom: 0;
        left: 0;
        right: 0;
        height: 40px;
        background: linear-gradient(135deg, {{ $colors['secondary'] }}, {{ $colors['primary'] }});
    }
    .content {
        position: relative;
        z-index: 1;
        display: flex;
        flex-direction: column;
        align-items: center;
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
        width: 160px;
        height: 160px;
        border: 3px solid {{ $colors['primary'] }};
        border-radius: 8px;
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
    <div class="gradient-strip-top"></div>
    <div class="gradient-strip-bottom"></div>
    <div class="content">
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
        <div class="return-notice">If found, please return to the address above.</div>
    </div>
</div>
</body>
</html>
