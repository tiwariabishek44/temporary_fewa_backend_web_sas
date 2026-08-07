<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ __('removal.email.heading') }}</title>
</head>
<body style="font-family: 'Inter', Arial, sans-serif; color: #111827; background-color: #f9fafb; padding: 24px;">
    <table role="presentation" style="max-width: 520px; margin: 0 auto; background: #ffffff; border-radius: 12px; padding: 24px; border: 1px solid #e5e7eb;">
        <tr>
            <td>
                <h1 style="font-family: 'Poppins', Arial, sans-serif; font-size: 20px; margin: 0 0 12px; color: #111827;">{{ __('removal.email.heading') }}</h1>
                <p style="font-size: 14px; line-height: 20px; margin: 0 0 16px; color: #4b5563;">
                    {{ __('removal.email.intro') }}
                </p>
                <table role="presentation" style="width: 100%; font-size: 14px; line-height: 20px; color: #111827; border-collapse: collapse;">
                    <tr><td style="padding: 4px 0; color: #6b7280; width: 120px;">{{ __('removal.form.name') }}</td><td style="padding: 4px 0;">{{ $request->name }}</td></tr>
                    <tr><td style="padding: 4px 0; color: #6b7280;">{{ __('removal.form.phone') }}</td><td style="padding: 4px 0;">{{ $request->phone }}</td></tr>
                    <tr><td style="padding: 4px 0; color: #6b7280;">{{ __('removal.form.email') }}</td><td style="padding: 4px 0;">{{ $request->email ?: '—' }}</td></tr>
                    <tr><td style="padding: 4px 0; color: #6b7280;">{{ __('removal.form.reason') }}</td><td style="padding: 4px 0;">{{ $request->reason }}</td></tr>
                </table>
                <p style="font-size: 14px; line-height: 20px; margin: 24px 0 0; color: #4b5563;">
                    {{ __('removal.email.footer') }}
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
