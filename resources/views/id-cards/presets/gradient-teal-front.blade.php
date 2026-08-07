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
    .gradient-header {
        height: 200px;
        background: linear-gradient(135deg, {{ $colors['primary'] }}, {{ $colors['secondary'] }});
        position: relative;
    }
    .header-content {
        display: flex;
        align-items: center;
        padding: 30px 40px 0 40px;
    }
    .logo-area {
        margin-right: 16px;
    }
    .logo-area img {
        max-width: 50px;
        max-height: 40px;
        object-fit: contain;
    }
    .header-text {
        flex: 1;
    }
    .org-label {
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
        margin-top: 4px;
    }
    .membership-badge {
        display: inline-block;
        background: {{ $colors['accent'] }};
        color: {{ $colors['primary'] }};
        font-size: 10px;
        font-weight: 600;
        padding: 3px 14px;
        border-radius: 20px;
        text-transform: uppercase;
        letter-spacing: 1px;
        margin-top: 6px;
    }
    .body-area {
        display: flex;
        padding: 0 40px 30px 40px;
        height: calc(100% - 200px);
        position: relative;
    }
    .photo-container {
        position: relative;
        margin-top: -80px;
        margin-right: 30px;
        z-index: 2;
    }
    .photo-frame {
        width: 170px;
        height: 200px;
        border-radius: 10px;
        overflow: hidden;
        border: 4px solid #FFFFFF;
        box-shadow: 0 4px 15px rgba(0,0,0,0.1);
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
        background: #F0F0F0;
        color: #AAA;
        font-size: 13px;
    }
    .code-below-photo {
        text-align: center;
        font-size: 11px;
        color: {{ $colors['primary'] }};
        font-weight: 600;
        margin-top: 8px;
        letter-spacing: 1px;
    }
    .info-area {
        flex: 1;
        padding-top: 16px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }
    .details {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }
    .detail-item {
        font-size: 13px;
        color: #444;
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
        border: 2px solid {{ $colors['primary'] }};
        border-radius: 6px;
        padding: 3px;
        opacity: 0.9;
    }
    .qr-code img {
        width: 100%;
        height: 100%;
    }
</style>
</head>
<body>
<div class="card">
    <div class="gradient-header">
        <div class="header-content">
            @if($logo)
            <div class="logo-area">
                <img src="{!! $logo !!}" alt="Logo">
            </div>
            @endif
            <div class="header-text">
                <div class="org-label">Member Card</div>
                <div class="member-name">{{ $payload['name'] }}</div>
                <div class="membership-badge">{{ $payload['membership_type'] }}</div>
            </div>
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
            <div class="code-below-photo">{{ $payload['member_code'] }}</div>
        </div>
        <div class="info-area">
            <div class="details">
                @if($payload['address'])
                <div class="detail-item">
                    <span class="label">Address</span>
                    {{ $payload['address'] }}
                </div>
                @endif
                @if($payload['phone'])
                <div class="detail-item">
                    <span class="label">Phone</span>
                    {{ $payload['phone'] }}
                </div>
                @endif
                @if($payload['email'])
                <div class="detail-item">
                    <span class="label">Email</span>
                    {{ $payload['email'] }}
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
