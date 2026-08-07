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
    }
    .left-column {
        width: 380px;
        height: 100%;
        background: {{ $colors['primary'] }};
        display: flex;
        flex-direction: column;
        align-items: center;
        padding: 30px;
        position: relative;
    }
    .left-column::after {
        content: '';
        position: absolute;
        top: 0;
        right: 0;
        width: 4px;
        height: 100%;
        background: {{ $colors['accent'] }};
    }
    .logo-area {
        margin-bottom: 14px;
    }
    .logo-area img {
        max-width: 65px;
        max-height: 48px;
        object-fit: contain;
    }
    .photo-frame {
        width: 180px;
        height: 200px;
        background: #FFFFFF;
        padding: 4px;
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
        background: #E8E8E8;
        color: #999;
        font-size: 13px;
    }
    .left-name {
        font-size: 20px;
        font-weight: 600;
        color: #FFFFFF;
        text-align: center;
        margin-top: 14px;
        line-height: 1.2;
    }
    .left-code {
        font-size: 11px;
        color: {{ $colors['accent'] }};
        font-weight: 600;
        letter-spacing: 2px;
        margin-top: 6px;
    }
    .membership-tag {
        margin-top: 8px;
        font-size: 10px;
        font-weight: 600;
        color: {{ $colors['primary'] }};
        background: {{ $colors['accent'] }};
        padding: 3px 12px;
        text-transform: uppercase;
        letter-spacing: 1px;
    }
    .right-column {
        flex: 1;
        padding: 35px 35px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }
    .section-label {
        font-size: 9px;
        font-weight: 600;
        color: {{ $colors['primary'] }};
        text-transform: uppercase;
        letter-spacing: 2px;
        margin-bottom: 14px;
        opacity: 0.6;
    }
    .details {
        display: flex;
        flex-direction: column;
        gap: 12px;
    }
    .detail-item {
        border-left: 3px solid {{ $colors['accent'] }};
        padding-left: 12px;
    }
    .detail-item .label {
        font-size: 9px;
        font-weight: 600;
        color: #AAA;
        text-transform: uppercase;
        letter-spacing: 1px;
        display: block;
    }
    .detail-item .value {
        font-size: 14px;
        color: #333;
        margin-top: 1px;
    }
    .bottom-section {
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
        width: 100px;
        height: 100px;
        border: 2px solid {{ $colors['primary'] }};
        padding: 3px;
    }
    .qr-code img {
        width: 100%;
        height: 100%;
    }
</style>
</head>
<body>
<div class="card">
    <div class="left-column">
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
        <div class="left-name">{{ $payload['name'] }}</div>
        <div class="left-code">{{ $payload['member_code'] }}</div>
        <div class="membership-tag">{{ $payload['membership_type'] }}</div>
    </div>
    <div class="right-column">
        <div>
            <div class="section-label">Member Details</div>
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
        <div class="bottom-section">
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
