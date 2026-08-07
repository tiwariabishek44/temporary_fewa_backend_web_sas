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
        background: #FFFDF5;
    }
    .card {
        width: 100%;
        height: 100%;
        border: 4px solid {{ $colors['accent'] }};
        position: relative;
    }
    .inner-border {
        position: absolute;
        top: 4px; left: 4px; right: 4px; bottom: 4px;
        border: 1px solid {{ $colors['accent'] }};
        opacity: 0.5;
    }
    .header-strip {
        background: {{ $colors['primary'] }};
        height: 100px;
        display: flex;
        align-items: center;
        padding: 0 40px;
        position: relative;
    }
    .header-logo {
        margin-right: 20px;
    }
    .header-logo img {
        max-width: 60px;
        max-height: 50px;
        object-fit: contain;
    }
    .header-text {
        flex: 1;
    }
    .header-title {
        font-size: 12px;
        font-weight: 600;
        color: {{ $colors['accent'] }};
        text-transform: uppercase;
        letter-spacing: 3px;
    }
    .header-name {
        font-size: 26px;
        font-weight: 600;
        color: #FFFFFF;
        margin-top: 4px;
    }
    .ornament-line {
        height: 3px;
        background: linear-gradient(90deg, transparent, {{ $colors['accent'] }}, transparent);
    }
    .body-area {
        display: flex;
        padding: 24px 40px 20px 40px;
        height: calc(100% - 103px);
    }
    .photo-section {
        margin-right: 30px;
        display: flex;
        flex-direction: column;
        align-items: center;
    }
    .photo-frame {
        width: 170px;
        height: 190px;
        border: 3px solid {{ $colors['accent'] }};
        padding: 4px;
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
        background: #F0EBD8;
        color: #999;
        font-size: 13px;
    }
    .member-code-badge {
        background: {{ $colors['primary'] }};
        color: {{ $colors['accent'] }};
        font-size: 11px;
        font-weight: 600;
        padding: 4px 16px;
        margin-top: 10px;
        letter-spacing: 1px;
    }
    .info-section {
        flex: 1;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }
    .details-grid {
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .detail-item {
        display: flex;
        flex-direction: column;
    }
    .detail-label {
        font-size: 9px;
        font-weight: 600;
        color: {{ $colors['accent'] }};
        text-transform: uppercase;
        letter-spacing: 1.5px;
        filter: brightness(0.6);
    }
    .detail-value {
        font-size: 14px;
        color: #333;
        margin-top: 1px;
    }
    .membership-badge {
        display: inline-block;
        background: {{ $colors['accent'] }};
        color: {{ $colors['primary'] }};
        font-size: 11px;
        font-weight: 600;
        padding: 3px 12px;
        text-transform: uppercase;
        letter-spacing: 1px;
    }
    .bottom-row {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
    }
    .validity-info {
        font-size: 11px;
        color: #666;
        line-height: 1.6;
    }
    .validity-info strong {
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
    <div class="inner-border"></div>
    <div class="header-strip">
        @if($logo)
        <div class="header-logo">
            <img src="{!! $logo !!}" alt="Logo">
        </div>
        @endif
        <div class="header-text">
            <div class="header-title">Member Card</div>
            <div class="header-name">{{ $payload['name'] }}</div>
        </div>
    </div>
    <div class="ornament-line"></div>
    <div class="body-area">
        <div class="photo-section">
            <div class="photo-frame">
                @if($photo)
                    <img src="{!! $photo !!}" alt="Photo">
                @else
                    <div class="photo-placeholder">No Photo</div>
                @endif
            </div>
            <div class="member-code-badge">{{ $payload['member_code'] }}</div>
        </div>
        <div class="info-section">
            <div class="details-grid">
                <div class="detail-item">
                    <span class="detail-label">Membership</span>
                    <span class="membership-badge">{{ $payload['membership_type'] }}</span>
                </div>
                @if($payload['address'])
                <div class="detail-item">
                    <span class="detail-label">Address</span>
                    <span class="detail-value">{{ $payload['address'] }}</span>
                </div>
                @endif
                @if($payload['phone'])
                <div class="detail-item">
                    <span class="detail-label">Phone</span>
                    <span class="detail-value">{{ $payload['phone'] }}</span>
                </div>
                @endif
                @if($payload['email'])
                <div class="detail-item">
                    <span class="detail-label">Email</span>
                    <span class="detail-value">{{ $payload['email'] }}</span>
                </div>
                @endif
            </div>
            <div class="bottom-row">
                <div class="validity-info">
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
