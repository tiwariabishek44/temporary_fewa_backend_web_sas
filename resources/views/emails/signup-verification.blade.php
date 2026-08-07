@php
    $isNepali = ($signupRequest->locale ?? 'en') === 'ne';
    $ttlHours = (int) \App\Models\PlatformSetting::get('signup.verification_ttl_hours');
@endphp
<!DOCTYPE html>
<html lang="{{ $isNepali ? 'ne' : 'en' }}">
<head>
    <meta charset="utf-8">
    <title>{{ $isNepali ? 'पुष्टि आवश्यक' : 'Verify your workspace' }}</title>
</head>
<body style="font-family: system-ui, -apple-system, sans-serif; background:#f8fafc; margin:0; padding:24px; color:#0f172a;">
    <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:12px;padding:32px;">
        <tr>
            <td>
                <h1 style="font-size:22px;margin:0 0 16px;color:#0f172a;">
                    {{ $isNepali
                        ? 'नमस्ते '.$signupRequest->admin_name.','
                        : 'Hi '.$signupRequest->admin_name.',' }}
                </h1>

                <p style="font-size:15px;line-height:1.6;color:#334155;margin:0 0 16px;">
                    {{ $isNepali
                        ? 'फेवाओएमएसमा "'.$signupRequest->organization_name.'" कार्यक्षेत्र सिर्जना गर्न अनुरोध प्राप्त भयो। पुष्टि गर्न तलको लिङ्कमा क्लिक गर्नुहोस्।'
                        : 'Someone (hopefully you) requested a FewaOMS workspace for "'.$signupRequest->organization_name.'". Confirm by clicking the link below.' }}
                </p>

                <p style="text-align:center;margin:28px 0;">
                    <a href="{{ $verifyUrl }}"
                       style="background:#4f46e5;color:#ffffff;text-decoration:none;padding:12px 24px;border-radius:8px;font-weight:600;display:inline-block;">
                        {{ $isNepali ? 'कार्यक्षेत्र पुष्टि गर्नुहोस्' : 'Confirm workspace' }}
                    </a>
                </p>

                <p style="font-size:13px;color:#64748b;margin:0 0 8px;">
                    {{ $isNepali
                        ? 'यो लिङ्क '.$ttlHours.' घण्टा भित्र समाप्त हुनेछ।'
                        : 'This link expires in '.$ttlHours.' hours.' }}
                </p>

                <p style="font-size:13px;color:#64748b;margin:0 0 24px;word-break:break-all;">
                    {{ $verifyUrl }}
                </p>

                <hr style="border:0;border-top:1px solid #e2e8f0;margin:24px 0;">

                <p style="font-size:12px;color:#94a3b8;margin:0;">
                    {{ $isNepali
                        ? 'यदि तपाईंले यो अनुरोध गर्नुभएको होइन भने, यो इमेल बेवास्ता गर्नुहोस्। कुनै कार्यक्षेत्र सिर्जना गरिने छैन।'
                        : "If you didn't request this, ignore this email. No workspace will be created." }}
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
