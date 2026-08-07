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
        position: relative;
    }
    .sidebar {
        width: 320px;
        height: 100%;
        background: {{ $colors['primary'] }};
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        padding: 30px;
        position: relative;
    }
    .sidebar::after {
        content: '';
        position: absolute;
        right: -20px;
        top: 0;
        width: 40px;
        height: 100%;
        background: {{ $colors['primary'] }};
        clip-path: polygon(0 0, 0 100%, 100% 100%);
        opacity: 0.15;
    }
    .logo-area {
        margin-bottom: 20px;
    }
    .logo-area img {
        max-width: 80px;
        max-height: 60px;
        object-fit: contain;
    }
    .photo-frame {
        width: 180px;
        height: 200px;
        border: 4px solid {{ $colors['accent'] }};
        overflow: hidden;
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
        background: #E0E0E0;
        color: #999;
        font-size: 14px;
    }
    .sidebar-label {
        color: {{ $colors['accent'] }};
        font-size: 11px;
        font-weight: 600;
        letter-spacing: 2px;
        text-transform: uppercase;
        margin-top: 16px;
    }
    .content {
        flex: 1;
        padding: 40px 40px 30px 50px;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }
    .header-strip {
        border-bottom: 3px solid {{ $colors['primary'] }};
        padding-bottom: 14px;
        margin-bottom: 12px;
    }
    .member-name {
        font-size: 28px;
        font-weight: 600;
        color: {{ $colors['primary'] }};
        line-height: 1.2;
    }
    .membership-type {
        font-size: 13px;
        font-weight: 600;
        color: #FFFFFF;
        background: {{ $colors['secondary'] }};
        display: inline-block;
        padding: 3px 14px;
        border-radius: 3px;
        margin-top: 8px;
        text-transform: uppercase;
        letter-spacing: 1px;
    }
    .details {
        flex: 1;
        display: flex;
        flex-direction: column;
        justify-content: center;
        gap: 10px;
    }
    .detail-row {
        display: flex;
        align-items: baseline;
    }
    .detail-label {
        font-size: 10px;
        font-weight: 600;
        color: #888;
        text-transform: uppercase;
        letter-spacing: 1px;
        width: 110px;
        flex-shrink: 0;
    }
    .detail-value {
        font-size: 14px;
        color: #333;
    }
    .bottom-bar {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
    }
    .validity {
        font-size: 11px;
        color: #666;
    }
    .validity strong {
        color: {{ $colors['primary'] }};
    }
    .qr-code {
        width: 100px;
        height: 100px;
    }
    .qr-code img {
        width: 100%;
        height: 100%;
    }
</style>
</head>
<body>
<div class="card">
    <div class="sidebar">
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
        <div class="sidebar-label">Member</div>
    </div>
    <div class="content">
        <div class="header-strip">
            <div class="member-name">{{ $payload['name'] }}</div>
            <div class="membership-type">{{ $payload['membership_type'] }}</div>
        </div>
        <div class="details">
            <div class="detail-row">
                <span class="detail-label">Member ID</span>
                <span class="detail-value">{{ $payload['member_code'] }}</span>
            </div>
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
        <div class="bottom-bar">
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
