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
        padding: 40px;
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
    .left-section {
        display: flex;
        flex-direction: column;
        margin-right: 40px;
    }
    .logo-area {
        margin-bottom: 16px;
    }
    .logo-area img {
        max-width: 70px;
        max-height: 50px;
        object-fit: contain;
    }
    .photo-frame {
        width: 180px;
        height: 210px;
        border: 1px solid #E0E0E0;
        overflow: hidden;
        background: #FAFAFA;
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
        color: #CCC;
        font-size: 13px;
    }
    .member-code {
        font-size: 11px;
        color: #999;
        letter-spacing: 1px;
        margin-top: 10px;
    }
    .right-section {
        flex: 1;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }
    .name-area {
        margin-bottom: 8px;
    }
    .member-name {
        font-size: 28px;
        font-weight: 600;
        color: #222;
        line-height: 1.2;
    }
    .membership-type {
        font-size: 12px;
        font-weight: 600;
        color: {{ $colors['primary'] }};
        text-transform: uppercase;
        letter-spacing: 1.5px;
        margin-top: 6px;
    }
    .thin-divider {
        width: 50px;
        height: 1px;
        background: #DDD;
        margin: 12px 0;
    }
    .details {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }
    .detail-row {
        font-size: 13px;
        color: #555;
    }
    .detail-row .label {
        color: #AAA;
        font-size: 9px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 1px;
        display: block;
        margin-bottom: 1px;
    }
    .bottom-area {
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
        color: #666;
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
    <div class="top-line"></div>
    <div class="left-section">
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
    </div>
    <div class="right-section">
        <div>
            <div class="name-area">
                <div class="member-name">{{ $payload['name'] }}</div>
                <div class="membership-type">{{ $payload['membership_type'] }}</div>
            </div>
            <div class="thin-divider"></div>
            <div class="details">
                @if($payload['address'])
                <div class="detail-row">
                    <span class="label">Address</span>
                    {{ $payload['address'] }}
                </div>
                @endif
                @if($payload['phone'])
                <div class="detail-row">
                    <span class="label">Phone</span>
                    {{ $payload['phone'] }}
                </div>
                @endif
                @if($payload['email'])
                <div class="detail-row">
                    <span class="label">Email</span>
                    {{ $payload['email'] }}
                </div>
                @endif
            </div>
        </div>
        <div class="bottom-area">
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
