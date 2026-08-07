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
        position: relative;
        overflow: hidden;
    }
    .diagonal-stripe {
        position: absolute;
        top: -60px;
        right: -60px;
        width: 250px;
        height: 250px;
        background: {{ $colors['primary'] }};
        transform: rotate(45deg);
        opacity: 0.08;
    }
    .diagonal-stripe-accent {
        position: absolute;
        top: -80px;
        right: -30px;
        width: 200px;
        height: 200px;
        background: {{ $colors['accent'] }};
        transform: rotate(45deg);
        opacity: 0.06;
    }
    .top-accent {
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 5px;
        background: linear-gradient(90deg, {{ $colors['primary'] }}, {{ $colors['accent'] }});
    }
    .main-content {
        display: flex;
        height: 100%;
        padding: 35px 40px;
        position: relative;
        z-index: 1;
    }
    .photo-section {
        margin-right: 35px;
        display: flex;
        flex-direction: column;
        align-items: center;
    }
    .photo-frame {
        width: 175px;
        height: 205px;
        border: 2px solid {{ $colors['primary'] }};
        padding: 3px;
        background: #FFFFFF;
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
        background: #F3F0F8;
        color: #BBB;
        font-size: 13px;
    }
    .code-tag {
        margin-top: 10px;
        font-size: 11px;
        font-weight: 600;
        color: {{ $colors['primary'] }};
        letter-spacing: 1.5px;
    }
    .qr-area {
        margin-top: auto;
    }
    .qr-code {
        width: 90px;
        height: 90px;
    }
    .qr-code img {
        width: 100%;
        height: 100%;
    }
    .info-section {
        flex: 1;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }
    .top-info {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
    }
    .name-block {}
    .membership-label {
        font-size: 10px;
        font-weight: 600;
        color: {{ $colors['accent'] }};
        text-transform: uppercase;
        letter-spacing: 2px;
    }
    .member-name {
        font-size: 28px;
        font-weight: 600;
        color: {{ $colors['primary'] }};
        line-height: 1.2;
        margin-top: 4px;
    }
    .membership-badge {
        display: inline-block;
        background: {{ $colors['primary'] }};
        color: #FFFFFF;
        font-size: 10px;
        font-weight: 600;
        padding: 4px 14px;
        border-radius: 3px;
        text-transform: uppercase;
        letter-spacing: 1px;
        margin-top: 8px;
    }
    .logo-area img {
        max-width: 60px;
        max-height: 50px;
        object-fit: contain;
    }
    .purple-divider {
        width: 60px;
        height: 2px;
        background: {{ $colors['accent'] }};
        margin: 16px 0;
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
        color: {{ $colors['primary'] }};
        text-transform: uppercase;
        letter-spacing: 1px;
        width: 80px;
        flex-shrink: 0;
        opacity: 0.7;
    }
    .detail-value {
        font-size: 13px;
        color: #444;
    }
    .validity-row {
        display: flex;
        gap: 30px;
    }
    .validity-item {
        font-size: 11px;
        color: #888;
    }
    .validity-item strong {
        display: block;
        font-size: 9px;
        color: {{ $colors['primary'] }};
        text-transform: uppercase;
        letter-spacing: 1px;
        margin-bottom: 2px;
    }
</style>
</head>
<body>
<div class="card">
    <div class="diagonal-stripe"></div>
    <div class="diagonal-stripe-accent"></div>
    <div class="top-accent"></div>
    <div class="main-content">
        <div class="photo-section">
            <div class="photo-frame">
                @if($photo)
                    <img src="{!! $photo !!}" alt="Photo">
                @else
                    <div class="photo-placeholder">No Photo</div>
                @endif
            </div>
            <div class="code-tag">{{ $payload['member_code'] }}</div>
            <div class="qr-area">
                <div class="qr-code">
                    <img src="{!! $qr_code !!}" alt="QR Code">
                </div>
            </div>
        </div>
        <div class="info-section">
            <div>
                <div class="top-info">
                    <div class="name-block">
                        <div class="membership-label">Member Card</div>
                        <div class="member-name">{{ $payload['name'] }}</div>
                        <div class="membership-badge">{{ $payload['membership_type'] }}</div>
                    </div>
                    @if($logo)
                    <div class="logo-area">
                        <img src="{!! $logo !!}" alt="Logo">
                    </div>
                    @endif
                </div>
                <div class="purple-divider"></div>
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
            </div>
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
</div>
</body>
</html>
