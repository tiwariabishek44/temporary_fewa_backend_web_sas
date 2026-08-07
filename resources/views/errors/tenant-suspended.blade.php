<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Service Suspended — {{ $tenant->name ?? config('app.name') }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html, body { height: 100%; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            color: #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            padding: 1.5rem;
        }
        .card {
            max-width: 32rem;
            width: 100%;
            background: rgba(15, 23, 42, 0.6);
            border: 1px solid rgba(248, 113, 113, 0.3);
            border-radius: 0.75rem;
            padding: 2.5rem;
            text-align: center;
            backdrop-filter: blur(10px);
        }
        .icon {
            width: 4rem;
            height: 4rem;
            margin: 0 auto 1.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(248, 113, 113, 0.1);
            border: 1px solid rgba(248, 113, 113, 0.3);
            border-radius: 9999px;
            color: #f87171;
            font-size: 1.75rem;
        }
        h1 {
            font-size: 1.5rem;
            font-weight: 600;
            color: #f1f5f9;
            margin-bottom: 0.75rem;
        }
        p {
            color: #94a3b8;
            line-height: 1.6;
            margin-bottom: 1rem;
        }
        .reason {
            margin-top: 1.5rem;
            padding: 0.75rem 1rem;
            background: rgba(15, 23, 42, 0.5);
            border-left: 3px solid #f87171;
            border-radius: 0.25rem;
            font-size: 0.875rem;
            text-align: left;
            color: #cbd5e1;
        }
        .reason strong {
            color: #f1f5f9;
            display: block;
            margin-bottom: 0.25rem;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        .footer {
            margin-top: 2rem;
            padding-top: 1.5rem;
            border-top: 1px solid rgba(148, 163, 184, 0.15);
            font-size: 0.8125rem;
            color: #64748b;
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="icon">!</div>
        <h1>Service Suspended</h1>
        <p>
            Access to <strong style="color:#f1f5f9;">{{ $tenant->name }}</strong> is currently suspended.
        </p>
        <p>
            Please contact the administrator to restore service.
        </p>
        @if ($tenant->suspended_reason)
            <div class="reason">
                <strong>Reason</strong>
                {{ $tenant->suspended_reason }}
            </div>
        @endif
        <div class="footer">
            If you believe this is an error, please contact support.
        </div>
    </div>
</body>
</html>
