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
        background: #FFF9F0;
    }
    .card {
        width: 100%;
        height: 100%;
        position: relative;
    }
    .warm-header {
        height: 180px;
        background: linear-gradient(135deg, {{ $colors['primary'] }}, {{ $colors['secondary'] }});
        border-radius: 0 0 30px 0;
        display: flex;
        align-items: flex-start;
        padding: 30px 40px;
        position: relative;
    }
    .warm-header::after {
        content: '';
        position: absolute;
        bottom: -1px;
        left: 0;
        right: 0;
        height: 4px;
        background: {{ $colors['accent'] }};
        border-radius: 0 0 30px 0;
    }
    .logo-area {
        margin-right: 16px;
    }
    .logo-area img {
        max-width: 55px;
        max-height: 45px;
        object-fit: contain;
    }
    .header-text {
        flex: 1;
    }
    .header-label {
        font-size: 10px;
        font-weight: 600;
        color: rgba(255,255,255,0.7);
        text-transform: uppercase;
        letter-spacing: 2px;
    }
    .member-name {
        font-size: 26px;
        font-weight: 600;
        color: #FFFFFF;
        line-height: 1.2;
        margin-top: 4px;
    }
    .membership-badge {
        display: inline-block;
        background: rgba(255,255,255,0.2);
        color: #FFFFFF;
        font-size: 10px;
        font-weight: 600;
        padding: 3px 14px;
        border-radius: 20px;
        text-transform: uppercase;
        letter-spacing: 1px;
        margin-top: 8px;
    }
    .body-area {
        display: flex;
        padding: 0 40px 25px 40px;
        height: calc(100% - 180px);
    }
    .photo-container {
        margin-top: -60px;
        margin-right: 30px;
        position: relative;
        z-index: 2;
    }
    .photo-frame {
        width: 165px;
        height: 195px;
        border-radius: 10px;
        overflow: hidden;
        border: 4px solid {{ $colors['accent'] }};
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
        background: #FFF0E0;
        color: #CCA080;
        font-size: 13px;
    }
    .code-tag {
        text-align: center;
        font-size: 11px;
        font-weight: 600;
        color: {{ $colors['primary'] }};
        margin-top: 8px;
        letter-spacing: 1px;
    }
    .info-col {
        flex: 1;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        padding-top: 14px;
    }
    .details {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }
    .detail-item .label {
        font-size: 9px;
        font-weight: 600;
        color: {{ $colors['primary'] }};
        text-transform: uppercase;
        letter-spacing: 1px;
        display: block;
        margin-bottom: 1px;
        opacity: 0.7;
    }
    .detail-item .value {
        font-size: 13px;
        color: #555;
    }
    .bottom-row {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
    }
    .validity {
        font-size: 11px;
        color: #999;
        line-height: 1.8;
    }
    .validity strong {
        color: {{ $colors['primary'] }};
    }
    .qr-code {
        width: 90px;
        height: 90px;
    }
    .qr-code img {
        width: 100%;
        height: 100%;
    }
</style>
</head>
<body>
<div class="card">
    <div class="warm-header">
        @if($logo)
        <div class="logo-area">
            <img src="{!! $logo !!}" alt="Logo">
        </div>
        @endif
        <div class="header-text">
            <div class="header-label">Membership Card</div>
            <div class="member-name">{{ $payload['name'] }}</div>
            <div class="membership-badge">{{ $payload['membership_type'] }}</div>
        </div>
    </div>
    <div class="body-area">
        <div class="photo-container">
            <div class="photo-frame">
                @if($photo)
                    <img src="{!! $photo !!}" alt="Photo">
                @else
                    <div class="photo-placeholder">No Photo</div>
                @endif
            </div>
            <div class="code-tag">{{ $payload['member_code'] }}</div>
        </div>
        <div class="info-col">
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
</div>
</body>
</html>
