@php
    $reason = $reason ?? 'unknown';
    $message = match ($reason) {
        'already_used' => 'This login link has already been used. Sign in with your password instead.',
        'expired' => 'This login link has expired. Use the regular login page.',
        'mismatched_tenant' => 'This link does not belong to this workspace.',
        'no_admin' => 'No admin account was found for this signup. Please contact support.',
        default => 'This login link is invalid or has been revoked.',
    };
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login link unavailable</title>
    <style>
        body{font-family:system-ui,-apple-system,sans-serif;background:#0f172a;color:#e2e8f0;min-height:100vh;display:flex;align-items:center;justify-content:center;margin:0;padding:1.5rem;}
        .card{max-width:460px;background:#1e293b;border:1px solid #334155;border-radius:12px;padding:2rem;text-align:center;}
        h1{color:#f8fafc;font-size:1.5rem;margin:0 0 .5rem;}
        p{color:#94a3b8;margin:.5rem 0 1.5rem;line-height:1.6;}
        .btn{display:inline-block;background:#4f46e5;color:#fff;padding:.625rem 1.25rem;border-radius:8px;text-decoration:none;font-weight:600;}
        .btn:hover{background:#6366f1;}
    </style>
</head>
<body>
    <div class="card">
        <h1>Login link unavailable</h1>
        <p>{{ $message }}</p>
        <a href="{{ route('admin.login.show') }}" class="btn">Go to login</a>
    </div>
</body>
</html>
