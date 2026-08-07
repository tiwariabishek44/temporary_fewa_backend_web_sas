<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ __('Your OTP Code') }}</title>
</head>
<body style="font-family: 'Inter', Arial, sans-serif; color: #111827; background-color: #f9fafb; padding: 24px;">
    <table role="presentation" style="max-width: 520px; margin: 0 auto; background: #ffffff; border-radius: 12px; padding: 24px; border: 1px solid #e5e7eb;">
        <tr>
            <td>
                <h1 style="font-family: 'Poppins', Arial, sans-serif; font-size: 20px; margin: 0 0 12px; color: #111827;">{{ __('Your one-time password') }}</h1>
                <p style="font-size: 14px; line-height: 20px; margin: 0 0 16px; color: #4b5563;">
                    {{ __('Use the code below to continue signing in to the Fewa Organization Management System.') }}
                </p>
                <div style="display: inline-block; background: #111827; color: #ffffff; padding: 12px 24px; border-radius: 999px; font-size: 24px; letter-spacing: 6px; font-weight: 600;">
                    {{ $code }}
                </div>
                <p style="font-size: 14px; line-height: 20px; margin: 24px 0 0; color: #4b5563;">
                    {{ __('This code expires in :minutes minutes.', ['minutes' => $expiresInMinutes]) }}<br>
                    {{ __('If you did not request this code, you can ignore this email.') }}
                </p>
                <p style="font-size: 14px; line-height: 20px; margin: 24px 0 0; color: #4b5563;">
                    {{ __('ध्यान दिनुहोस्: माथिको OTP कोड :minutes मिनेट भित्र प्रयोग गर्नुहोस्।', ['minutes' => $expiresInMinutes]) }}
                </p>
                <p style="font-size: 14px; line-height: 20px; margin: 24px 0 0; color: #4b5563;">
                    {{ __('Fewa Organization Management System') }}<br>
                    {{ __('This is an automated message. Please do not reply.') }}
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
