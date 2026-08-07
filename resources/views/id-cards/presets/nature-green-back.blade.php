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
        background: #F7FBF5;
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
    .leaf-accent-tl {
        position: absolute;
        top: -10px;
        left: -10px;
        width: 100px;
        height: 100px;
        opacity: 0.07;
    }
    .leaf-accent-tl::before {
        content: '';
        position: absolute;
        width: 80px;
        height: 80px;
        border-radius: 0 70% 0 70%;
        background: {{ $colors['primary'] }};
    }
    .leaf-accent-br {
        position: absolute;
        bottom: -10px;
        right: -10px;
        width: 100px;
        height: 100px;
        opacity: 0.07;
    }
    .leaf-accent-br::before {
        content: '';
        position: absolute;
        width: 80px;
        height: 80px;
        border-radius: 70% 0 70% 0;
        background: {{ $colors['primary'] }};
        bottom: 0;
        right: 0;
    }
    .side-accent {
        position: absolute;
        left: 0;
        top: 0;
        width: 4px;
        height: 100%;
        background: {{ $colors['primary'] }};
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
        border-radius: 10px;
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
    .green-divider {
        width: 50px;
        height: 3px;
        background: {{ $colors['accent'] }};
        border-radius: 2px;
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
    <div class="leaf-accent-tl"></div>
    <div class="leaf-accent-br"></div>
    <div class="side-accent"></div>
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
    <div class="green-divider"></div>
    <div class="return-notice">If found, please return to the address above.</div>
</div>
</body>
</html>
