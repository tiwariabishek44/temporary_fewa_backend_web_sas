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
        position: relative;
    }
    .header-bar {
        height: 110px;
        background: {{ $colors['primary'] }};
        display: flex;
        align-items: center;
        padding: 0 40px;
    }
    .logo-area {
        margin-right: 20px;
    }
    .logo-area img {
        max-width: 60px;
        max-height: 50px;
        object-fit: contain;
    }
    .header-info {
        flex: 1;
    }
    .header-label {
        font-size: 10px;
        font-weight: 600;
        color: rgba(255,255,255,0.6);
        text-transform: uppercase;
        letter-spacing: 2px;
    }
    .header-name {
        font-size: 28px;
        font-weight: 600;
        color: #FFFFFF;
        line-height: 1.2;
    }
    .accent-line {
        height: 4px;
        background: {{ $colors['accent'] }};
    }
    .body-area {
        display: flex;
        padding: 28px 40px;
        height: calc(100% - 114px);
    }
    .photo-col {
        display: flex;
        flex-direction: column;
        align-items: center;
        margin-right: 35px;
    }
    .photo-circle {
        width: 180px;
        height: 180px;
        border-radius: 50%;
        overflow: hidden;
        border: 4px solid {{ $colors['primary'] }};
    }
    .photo-circle img {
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
        background: #F5F5F5;
        color: #BBB;
        font-size: 13px;
    }
    .member-code {
        font-size: 12px;
        font-weight: 600;
        color: {{ $colors['primary'] }};
        margin-top: 10px;
        letter-spacing: 1px;
    }
    .info-col {
        flex: 1;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }
    .membership-badge {
        display: inline-block;
        background: {{ $colors['primary'] }};
        color: #FFFFFF;
        font-size: 11px;
        font-weight: 600;
        padding: 4px 16px;
        border-radius: 3px;
        text-transform: uppercase;
        letter-spacing: 1px;
        margin-bottom: 14px;
    }
    .details {
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .detail-row {
        display: flex;
        align-items: baseline;
        border-bottom: 1px solid #F0F0F0;
        padding-bottom: 6px;
    }
    .detail-label {
        font-size: 10px;
        font-weight: 600;
        color: {{ $colors['primary'] }};
        text-transform: uppercase;
        letter-spacing: 1px;
        width: 90px;
        flex-shrink: 0;
    }
    .detail-value {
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
        color: #888;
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
    <div class="header-bar">
        @if($logo)
        <div class="logo-area">
            <img src="{!! $logo !!}" alt="Logo">
        </div>
        @endif
        <div class="header-info">
            <div class="header-label">Membership Card</div>
            <div class="header-name">{{ $payload['name'] }}</div>
        </div>
    </div>
    <div class="accent-line"></div>
    <div class="body-area">
        <div class="photo-col">
            <div class="photo-circle">
                @if($photo)
                    <img src="{!! $photo !!}" alt="Photo">
                @else
                    <div class="photo-placeholder">No Photo</div>
                @endif
            </div>
            <div class="member-code">{{ $payload['member_code'] }}</div>
        </div>
        <div class="info-col">
            <div>
                <div class="membership-badge">{{ $payload['membership_type'] }}</div>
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
