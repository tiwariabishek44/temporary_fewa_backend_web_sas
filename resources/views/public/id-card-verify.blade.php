<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ __('ID Card Verification') }}</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #f5f5f5; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 20px; }
        .card { background: white; border-radius: 12px; box-shadow: 0 4px 24px rgba(0,0,0,0.1); max-width: 480px; width: 100%; padding: 40px; text-align: center; }
        .icon { width: 64px; height: 64px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 20px; font-size: 28px; }
        .icon-valid { background: #dcfce7; color: #16a34a; }
        .icon-expired { background: #fef3c7; color: #d97706; }
        .icon-invalid { background: #fee2e2; color: #dc2626; }
        h1 { font-size: 22px; font-weight: 600; margin-bottom: 8px; color: #1a1a1a; }
        .subtitle { color: #666; font-size: 14px; margin-bottom: 24px; }
        .details { text-align: left; background: #f9fafb; border-radius: 8px; padding: 20px; margin-bottom: 20px; }
        .detail-row { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #e5e7eb; }
        .detail-row:last-child { border-bottom: none; }
        .detail-label { color: #6b7280; font-size: 13px; }
        .detail-value { color: #1a1a1a; font-size: 13px; font-weight: 500; }
        .status-badge { display: inline-flex; align-items: center; gap: 6px; padding: 6px 16px; border-radius: 20px; font-size: 13px; font-weight: 600; }
        .status-valid { background: #dcfce7; color: #16a34a; }
        .status-expired { background: #fef3c7; color: #d97706; }
        .status-invalid { background: #fee2e2; color: #dc2626; }
        .serial { font-family: monospace; color: #6b7280; font-size: 12px; margin-top: 16px; }
    </style>
</head>
<body>
    <div class="card">
        @php
            // 'revoked' / 'superseded' are invalidating states even though the row is
            // still status=generated — the card exists but must NOT read as valid.
            $isInvalidated = in_array($state ?? null, ['revoked', 'superseded'], true);
        @endphp
        @if ($issue && ! $isInvalidated)
            @php
                $payload = $issue->payload_json ?? [];
                $isExpired = ($state ?? null) === 'expired';
                $recipient = $issue->recipient();
                $name = $payload['name'] ?? 'Unknown';
                $membershipType = $payload['membership_type'] ?? ucfirst(str_replace('_', ' ', $issue->recipient_type));
            @endphp

            <div class="icon {{ $isExpired ? 'icon-expired' : 'icon-valid' }}">
                @if ($isExpired)
                    &#9888;
                @else
                    &#10003;
                @endif
            </div>

            <h1>{{ $isExpired ? __('ID Card Expired') : __('ID Card Verified') }}</h1>
            <p class="subtitle">{{ $isExpired ? __('This ID card has expired.') : __('This is a valid ID card.') }}</p>

            <div class="details">
                <div class="detail-row">
                    <span class="detail-label">{{ __('Name') }}</span>
                    <span class="detail-value">{{ e($name) }}</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">{{ __('Type') }}</span>
                    <span class="detail-value">{{ e($membershipType) }}</span>
                </div>
                @if (!empty($payload['member_code']))
                    <div class="detail-row">
                        <span class="detail-label">{{ __('ID') }}</span>
                        <span class="detail-value">{{ e($payload['member_code']) }}</span>
                    </div>
                @endif
                <div class="detail-row">
                    <span class="detail-label">{{ __('Valid From') }}</span>
                    <span class="detail-value">{{ optional($issue->valid_from)->format('M d, Y') ?? '—' }}</span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">{{ __('Valid Until') }}</span>
                    <span class="detail-value">{{ $issue->valid_until ? $issue->valid_until->format('M d, Y') : __('Lifetime') }}</span>
                </div>
            </div>

            <div>
                <span class="status-badge {{ $isExpired ? 'status-expired' : 'status-valid' }}">
                    {{ $isExpired ? __('Expired') : __('Active') }}
                </span>
            </div>

            <p class="serial">{{ $issue->serial }}</p>
        @elseif ($isInvalidated)
            <div class="icon icon-invalid">&#10007;</div>
            <h1>{{ ($state === 'revoked') ? __('ID Card Revoked') : __('ID Card No Longer Valid') }}</h1>
            <p class="subtitle">
                {{ ($state === 'revoked')
                    ? __('This ID card has been revoked and is not valid.')
                    : __('This ID card has been replaced by a newer one and is not valid.') }}
            </p>
            <div>
                <span class="status-badge status-invalid">{{ ($state === 'revoked') ? __('Revoked') : __('Replaced') }}</span>
            </div>
            <p class="serial">{{ e($serial) }}</p>
        @else
            <div class="icon icon-invalid">&#10007;</div>
            <h1>{{ __('Card Not Found') }}</h1>
            <p class="subtitle">{{ __('No valid ID card was found with the serial number provided.') }}</p>
            <p class="serial">{{ e($serial) }}</p>
        @endif
    </div>
</body>
</html>
