<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Your {{ $tenantName }} admin account is ready</title>
</head>
<body style="font-family: system-ui, -apple-system, sans-serif; background:#f8fafc; margin:0; padding:24px; color:#0f172a;">
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:12px;padding:32px;">
        <tr>
            <td>
                <h1 style="font-size:22px;margin:0 0 16px;color:#0f172a;">
                    Hi {{ $recipientName }},
                </h1>

                <p style="font-size:15px;line-height:1.6;color:#334155;margin:0 0 16px;">
                    Your <strong>{{ $tenantName }}</strong> workspace on FewaOMS is ready. Use the credentials below to sign in to the admin panel.
                </p>

                <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="width:100%;background:#f1f5f9;border-radius:8px;padding:16px;margin:20px 0;">
                    <tr>
                        <td style="padding:6px 0;font-size:13px;color:#475569;width:120px;">Login URL</td>
                        <td style="padding:6px 0;font-size:13px;color:#0f172a;word-break:break-all;">
                            <a href="{{ $loginUrl }}" style="color:#4f46e5;text-decoration:none;">{{ $loginUrl }}</a>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:6px 0;font-size:13px;color:#475569;">Username</td>
                        <td style="padding:6px 0;font-size:13px;color:#0f172a;font-family:ui-monospace,Menlo,Consolas,monospace;">{{ $username }}</td>
                    </tr>
                    @if ($plaintextPassword !== null)
                        <tr>
                            <td style="padding:6px 0;font-size:13px;color:#475569;">Password</td>
                            <td style="padding:6px 0;font-size:13px;color:#0f172a;font-family:ui-monospace,Menlo,Consolas,monospace;">{{ $plaintextPassword }}</td>
                        </tr>
                    @endif
                </table>

                <p style="text-align:center;margin:28px 0;">
                    <a href="{{ $loginUrl }}"
                       style="background:#4f46e5;color:#ffffff;text-decoration:none;padding:12px 24px;border-radius:8px;font-weight:600;display:inline-block;">
                        Sign in to admin panel
                    </a>
                </p>

                @if ($plaintextPassword !== null)
                    <p style="font-size:13px;color:#64748b;margin:0 0 8px;">
                        For security, change this password after your first login.
                    </p>
                @else
                    <p style="font-size:13px;color:#64748b;margin:0 0 8px;">
                        Use the password your administrator shared with you.
                    </p>
                @endif

                <hr style="border:0;border-top:1px solid #e2e8f0;margin:24px 0;">

                <p style="font-size:12px;color:#94a3b8;margin:0;">
                    If you weren't expecting this account, contact the person who set up your workspace.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
