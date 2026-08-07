@php
    use Illuminate\Support\Carbon;

    $user = $member->user;
    $name = $user?->name ?: '—';
    $code = $member->member_code ?: '—';
    $typeLabel = $member->membershipType?->name_en ?: '';
    // Composed from the member's structured location — mirrors
    // IdCards\IssueService::composeAddress(). The free-text users.user_address
    // was dropped with the legacy store fields.
    $address = implode(', ', array_filter([
        $member->localLevel?->name_en,
        $member->district?->name_en,
        $member->province?->name_en,
    ]));
    $phone = $user?->phone ?: '';
    $email = $user?->email ?: '';

    $term = $member->currentMembershipTerm;
    $isLifetime = (bool) ($member->is_lifetime || $term?->is_lifetime);
    $validUntil = $term?->term_end ? Carbon::parse($term->term_end) : null;
    $validityLabel = $isLifetime
        ? 'Lifetime member'
        : ($validUntil ? 'Valid until '.$validUntil->format('M j, Y') : 'Active');

    $primary = '#1E3A5F';
    $primarySoft = 'rgba(30, 58, 95, 0.82)';
    $accent = '#4A90D9';
    $textDark = '#222222';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Member ID Card — {{ $code }}</title>
<style>
    *, *::before, *::after { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; }
    body {
        width: 638px;
        height: 1012px;
        font-family: 'Inter', 'Helvetica Neue', Arial, sans-serif;
        background: #ffffff;
        color: {{ $textDark }};
        -webkit-font-smoothing: antialiased;
    }
    .card {
        width: 638px;
        height: 1012px;
        background: #ffffff;
        border-radius: 24px;
        overflow: hidden;
        position: relative;
        box-shadow: 0 10px 32px rgba(0,0,0,0.12);
        display: flex;
        flex-direction: column;
    }
    .header {
        padding: 28px 36px;
        background: linear-gradient(135deg, {{ $primary }} 0%, {{ $primarySoft }} 100%);
        color: #ffffff;
        display: flex;
        align-items: center;
        gap: 16px;
    }
    .header .badge {
        width: 44px; height: 44px;
        background: rgba(255,255,255,0.18);
        border-radius: 10px;
        display: flex; align-items: center; justify-content: center;
        font-size: 22px;
    }
    .header .titles .small {
        font-size: 14px;
        letter-spacing: 3.5px;
        font-weight: 600;
        opacity: 0.78;
        line-height: 1;
    }
    .header .titles .big {
        margin-top: 4px;
        font-size: 22px;
        letter-spacing: 2px;
        font-weight: 700;
        line-height: 1;
    }
    .photo-wrap {
        padding: 36px 0 14px;
        display: flex; justify-content: center;
    }
    .photo {
        width: 210px;
        height: 240px;
        border: 4px solid {{ $accent }};
        background: #f2f3f6;
        overflow: hidden;
        display: flex; align-items: center; justify-content: center;
        color: #b9bcc4;
        font-size: 56px;
    }
    .photo img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .name {
        text-align: center;
        font-size: 30px;
        font-weight: 700;
        color: {{ $primary }};
        margin: 4px 24px 8px;
        line-height: 1.2;
    }
    .type-badge {
        margin: 0 auto 18px;
        display: inline-block;
        background: {{ $accent }};
        color: #ffffff;
        padding: 6px 14px;
        border-radius: 6px;
        font-size: 13px;
        letter-spacing: 1.8px;
        font-weight: 600;
        text-transform: uppercase;
    }
    .type-row { text-align: center; }
    .details {
        padding: 12px 40px 18px;
        flex: 1;
    }
    .detail-row {
        display: flex;
        align-items: flex-start;
        margin: 10px 0;
    }
    .detail-row .label {
        width: 110px;
        flex-shrink: 0;
        color: {{ $accent }};
        font-size: 12px;
        font-weight: 600;
        letter-spacing: 1.6px;
        text-transform: uppercase;
        padding-top: 2px;
    }
    .detail-row .value {
        flex: 1;
        color: {{ $textDark }};
        font-size: 16px;
        line-height: 1.35;
        word-break: break-word;
    }
    .footer {
        background: {{ $primary }};
        color: #ffffff;
        padding: 22px 36px;
        display: flex;
        align-items: center;
        gap: 16px;
    }
    .footer .meta { flex: 1; }
    .footer .label {
        font-size: 12px;
        letter-spacing: 2.4px;
        font-weight: 600;
        opacity: 0.78;
    }
    .footer .validity {
        margin-top: 6px;
        font-size: 17px;
        font-weight: 600;
    }
    .footer .code {
        margin-top: 8px;
        font-size: 12px;
        letter-spacing: 2px;
        opacity: 0.68;
    }
    .footer .qr {
        background: #ffffff;
        padding: 10px;
        border-radius: 10px;
    }
    .footer .qr img { display: block; width: 110px; height: 110px; }
</style>
</head>
<body>
<div class="card">
    <div class="header">
        <div class="badge">&#10003;</div>
        <div class="titles">
            <div class="small">MEMBERSHIP</div>
            <div class="big">ID CARD</div>
        </div>
    </div>

    <div class="photo-wrap">
        <div class="photo">
            @if ($photoDataUri)
                <img src="{{ $photoDataUri }}" alt="">
            @else
                &#9787;
            @endif
        </div>
    </div>

    <div style="text-align:center;">
        <div class="name">{{ $name }}</div>
        @if ($typeLabel)
            <div class="type-row"><span class="type-badge">{{ $typeLabel }}</span></div>
        @endif
    </div>

    <div class="details">
        <div class="detail-row">
            <div class="label">Member ID</div>
            <div class="value">{{ $code }}</div>
        </div>
        @if ($address)
            <div class="detail-row">
                <div class="label">Address</div>
                <div class="value">{{ $address }}</div>
            </div>
        @endif
        @if ($phone)
            <div class="detail-row">
                <div class="label">Phone</div>
                <div class="value">{{ $phone }}</div>
            </div>
        @endif
        @if ($email)
            <div class="detail-row">
                <div class="label">Email</div>
                <div class="value">{{ $email }}</div>
            </div>
        @endif
    </div>

    <div class="footer">
        <div class="meta">
            <div class="label">VALIDITY</div>
            <div class="validity">{{ $validityLabel }}</div>
            @if ($code !== '—')
                <div class="code">{{ $code }}</div>
            @endif
        </div>
        <div class="qr">
            <img src="{{ $qrDataUri }}" alt="QR">
        </div>
    </div>
</div>
</body>
</html>
