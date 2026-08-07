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
        border: 1px solid #E0E0E0;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
        padding: 40px 60px;
        position: relative;
    }
    .top-line {
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 4px;
        background: {{ $colors['primary'] }};
    }
    .logo-area {
        margin-bottom: 16px;
    }
    .logo-area img {
        max-width: 70px;
        max-height: 50px;
        object-fit: contain;
    }
    .org-notice {
        font-size: 13px;
        color: #666;
        line-height: 1.6;
        margin-bottom: 20px;
        max-width: 450px;
    }
    .qr-code {
        width: 150px;
        height: 150px;
        margin-bottom: 16px;
    }
    .qr-code img {
        width: 100%;
        height: 100%;
    }
    .serial-number {
        font-size: 11px;
        color: #AAA;
        letter-spacing: 2px;
        margin-bottom: 16px;
    }
    .thin-divider {
        width: 50px;
        height: 1px;
        background: #DDD;
        margin-bottom: 16px;
    }
    .return-notice {
        font-size: 11px;
        color: #AAA;
        max-width: 400px;
        line-height: 1.5;
    }
</style>
</head>
<body>
<div class="card">
    <div class="top-line"></div>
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
    <div class="thin-divider"></div>
    <div class="return-notice">If found, please return to the address above.</div>
</div>
</body>
</html>
