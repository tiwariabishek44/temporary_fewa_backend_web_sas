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
        position: relative;
        display: flex;
    }
    /* CSS leaf pattern accent */
    .leaf-pattern {
        position: absolute;
        top: 0;
        right: 0;
        width: 200px;
        height: 200px;
        opacity: 0.06;
        overflow: hidden;
    }
    .leaf-pattern::before {
        content: '';
        position: absolute;
        width: 120px;
        height: 120px;
        border-radius: 0 80% 0 80%;
        background: {{ $colors['primary'] }};
        top: -20px;
        right: -20px;
    }
    .leaf-pattern::after {
        content: '';
        position: absolute;
        width: 80px;
        height: 80px;
        border-radius: 0 80% 0 80%;
        background: {{ $colors['secondary'] }};
        top: 60px;
        right: 40px;
    }
    .leaf-bottom {
        position: absolute;
        bottom: 0;
        left: 0;
        width: 160px;
        height: 160px;
        opacity: 0.05;
        overflow: hidden;
    }
    .leaf-bottom::before {
        content: '';
        position: absolute;
        width: 100px;
        height: 100px;
        border-radius: 80% 0 80% 0;
        background: {{ $colors['primary'] }};
        bottom: -20px;
        left: -20px;
    }
    .left-panel {
        width: 340px;
        padding: 35px 30px;
        display: flex;
        flex-direction: column;
        align-items: center;
        border-right: 3px solid {{ $colors['primary'] }};
        position: relative;
        z-index: 1;
    }
    .logo-area {
        margin-bottom: 14px;
    }
    .logo-area img {
        max-width: 70px;
        max-height: 50px;
        object-fit: contain;
    }
    .photo-frame {
        width: 175px;
        height: 200px;
        border-radius: 12px;
        overflow: hidden;
        border: 3px solid {{ $colors['primary'] }};
    }
    .photo-frame img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .photo-placeholder {
        width: 100%;
        height: 100%;
        display: flex;
        align-items: center;
        justify-content: center;
        background: #EAF2E5;
        color: #AAA;
        font-size: 13px;
    }
    .member-code {
        font-size: 12px;
        font-weight: 600;
        color: {{ $colors['primary'] }};
        margin-top: 10px;
        letter-spacing: 1px;
    }
    .membership-tag {
        margin-top: 8px;
        font-size: 10px;
        font-weight: 600;
        color: #FFFFFF;
        background: {{ $colors['primary'] }};
        padding: 3px 14px;
        border-radius: 20px;
        text-transform: uppercase;
        letter-spacing: 1px;
    }
    .right-panel {
        flex: 1;
        padding: 35px 35px 30px 35px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        position: relative;
        z-index: 1;
    }
    .member-name {
        font-size: 28px;
        font-weight: 600;
        color: {{ $colors['primary'] }};
        line-height: 1.2;
        margin-bottom: 4px;
    }
    .green-divider {
        width: 50px;
        height: 3px;
        background: {{ $colors['accent'] }};
        border-radius: 2px;
        margin: 10px 0 16px 0;
    }
    .details {
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .detail-item .label {
        font-size: 9px;
        font-weight: 600;
        color: {{ $colors['secondary'] }};
        text-transform: uppercase;
        letter-spacing: 1px;
        display: block;
        margin-bottom: 1px;
    }
    .detail-item .value {
        font-size: 13px;
        color: #444;
    }
    .bottom-row {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
    }
    .validity {
        font-size: 11px;
        color: #777;
        line-height: 1.8;
    }
    .validity strong {
        color: {{ $colors['primary'] }};
    }
    .qr-code {
        width: 95px;
        height: 95px;
    }
    .qr-code img {
        width: 100%;
        height: 100%;
    }
</style>
</head>
<body>
<div class="card">
    <div class="leaf-pattern"></div>
    <div class="leaf-bottom"></div>
    <div class="left-panel">
        @if($logo)
        <div class="logo-area">
            <img src="{!! $logo !!}" alt="Logo">
        </div>
        @endif
        <div class="photo-frame">
            @if($photo)
                <img src="{!! $photo !!}" alt="Photo">
            @else
                <div class="photo-placeholder">No Photo</div>
            @endif
        </div>
        <div class="member-code">{{ $payload['member_code'] }}</div>
        <div class="membership-tag">{{ $payload['membership_type'] }}</div>
    </div>
    <div class="right-panel">
        <div>
            <div class="member-name">{{ $payload['name'] }}</div>
            <div class="green-divider"></div>
            <div class="details">
                @if($payload['address'])
                <div class="detail-item">
                    <span class="label">Address</span>
                    <span class="value">{{ $payload['address'] }}</span>
                </div>
                @endif
                @if($payload['phone'])
                <div class="detail-item">
                    <span class="label">Phone</span>
                    <span class="value">{{ $payload['phone'] }}</span>
                </div>
                @endif
                @if($payload['email'])
                <div class="detail-item">
                    <span class="label">Email</span>
                    <span class="value">{{ $payload['email'] }}</span>
                </div>
                @endif
            </div>
        </div>
        <div class="bottom-row">
            <div class="validity">
                <div><strong>Valid From:</strong> {{ $valid_from }}</div>
                <div><strong>Valid Until:</strong> {{ $is_lifetime ? 'Lifetime' : $valid_until }}</div>
            </div>
            <div class="qr-code">
                <img src="{!! $qr_code !!}" alt="QR Code">
            </div>
        </div>
    </div>
</div>
</body>
</html>
