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
        background: {{ $colors['primary'] }};
    }
    .card {
        width: 100%;
        height: 100%;
        position: relative;
        display: flex;
        padding: 35px 40px;
    }
    .accent-bar {
        position: absolute;
        top: 0;
        left: 0;
        width: 6px;
        height: 100%;
        background: {{ $colors['accent'] }};
    }
    .accent-glow {
        position: absolute;
        top: -50px;
        right: -50px;
        width: 250px;
        height: 250px;
        border-radius: 50%;
        background: {{ $colors['accent'] }};
        opacity: 0.04;
    }
    .left-col {
        display: flex;
        flex-direction: column;
        align-items: center;
        margin-right: 40px;
    }
    .photo-frame {
        width: 180px;
        height: 210px;
        border-radius: 12px;
        overflow: hidden;
        border: 2px solid {{ $colors['accent'] }};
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
        background: #2A2A3E;
        color: #666;
        font-size: 13px;
    }
    .member-code {
        color: {{ $colors['accent'] }};
        font-size: 12px;
        font-weight: 600;
        letter-spacing: 2px;
        margin-top: 14px;
    }
    .qr-section {
        margin-top: auto;
    }
    .qr-code {
        width: 90px;
        height: 90px;
        background: #FFFFFF;
        padding: 4px;
        border-radius: 6px;
    }
    .qr-code img {
        width: 100%;
        height: 100%;
    }
    .right-col {
        flex: 1;
        display: flex;
        flex-direction: column;
        justify-content: center;
    }
    .logo-row {
        display: flex;
        align-items: center;
        margin-bottom: 20px;
    }
    .logo-row img {
        max-width: 50px;
        max-height: 40px;
        object-fit: contain;
        margin-right: 12px;
    }
    .membership-tag {
        font-size: 10px;
        font-weight: 600;
        color: {{ $colors['primary'] }};
        background: {{ $colors['accent'] }};
        padding: 3px 12px;
        border-radius: 3px;
        text-transform: uppercase;
        letter-spacing: 1.5px;
    }
    .member-name {
        font-size: 30px;
        font-weight: 600;
        color: #FFFFFF;
        line-height: 1.2;
        margin-bottom: 20px;
    }
    .details {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }
    .detail-row {
        display: flex;
        align-items: baseline;
    }
    .detail-label {
        font-size: 9px;
        font-weight: 600;
        color: {{ $colors['accent'] }};
        text-transform: uppercase;
        letter-spacing: 1.5px;
        width: 90px;
        flex-shrink: 0;
    }
    .detail-value {
        font-size: 13px;
        color: #D0D0D0;
    }
    .divider {
        width: 60px;
        height: 2px;
        background: {{ $colors['accent'] }};
        margin: 16px 0;
        opacity: 0.6;
    }
    .validity-row {
        display: flex;
        gap: 30px;
        margin-top: 8px;
    }
    .validity-item {
        font-size: 11px;
        color: #888;
    }
    .validity-item strong {
        color: {{ $colors['accent'] }};
        display: block;
        font-size: 9px;
        text-transform: uppercase;
        letter-spacing: 1px;
        margin-bottom: 2px;
    }
</style>
</head>
<body>
<div class="card">
    <div class="accent-bar"></div>
    <div class="accent-glow"></div>
    <div class="left-col">
        <div class="photo-frame">
            @if($photo)
                <img src="{!! $photo !!}" alt="Photo">
            @else
                <div class="photo-placeholder">No Photo</div>
            @endif
        </div>
        <div class="member-code">{{ $payload['member_code'] }}</div>
        <div class="qr-section">
            <div class="qr-code">
                <img src="{!! $qr_code !!}" alt="QR Code">
            </div>
        </div>
    </div>
    <div class="right-col">
        <div class="logo-row">
            @if($logo)
                <img src="{!! $logo !!}" alt="Logo">
            @endif
            <span class="membership-tag">{{ $payload['membership_type'] }}</span>
        </div>
        <div class="member-name">{{ $payload['name'] }}</div>
        <div class="details">
            @if($payload['address'])
            <div class="detail-row">
                <span class="detail-label">Address</span>
                <span class="detail-value">{{ $payload['address'] }}</span>
            </div>
            @endif
            @if($payload['phone'])
            <div class="detail-row">
                <span class="detail-label">Phone</span>
                <span class="detail-value">{{ $payload['phone'] }}</span>
            </div>
            @endif
            @if($payload['email'])
            <div class="detail-row">
                <span class="detail-label">Email</span>
                <span class="detail-value">{{ $payload['email'] }}</span>
            </div>
            @endif
        </div>
        <div class="divider"></div>
        <div class="validity-row">
            <div class="validity-item">
                <strong>Valid From</strong>
                {{ $valid_from }}
            </div>
            <div class="validity-item">
                <strong>Valid Until</strong>
                {{ $is_lifetime ? 'Lifetime' : $valid_until }}
            </div>
        </div>
    </div>
</div>
</body>
</html>
