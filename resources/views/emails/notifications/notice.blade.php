<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: 'Inter', Arial, sans-serif; color: #111827; margin: 0; padding: 0; }
        .wrapper { max-width: 640px; margin: 0 auto; padding: 32px 24px; background-color: #ffffff; }
        .heading { font-family: 'Poppins', Arial, sans-serif; font-size: 20px; font-weight: 600; margin: 0 0 16px; }
        .meta { font-size: 13px; color: #6b7280; margin-bottom: 24px; }
        .body-copy { font-size: 15px; line-height: 1.6; margin-bottom: 24px; }
        .button { display: inline-block; padding: 12px 20px; border-radius: 6px; background-color: #2563eb; color: #ffffff; text-decoration: none; font-weight: 600; }
        .footer { margin-top: 32px; font-size: 12px; color: #9ca3af; }
    </style>
</head>
<body>
<div class="wrapper">
    <h1 class="heading">{{ $title }}</h1>
    <p class="meta">{{ $environmentLabel }} • {{ $channelsLabel }}</p>
    <div class="body-copy">{!! nl2br(e($body)) !!}</div>
    @if ($link)
        <p><a href="{{ $link }}" class="button">{{ __('notices.public.index.view', [], $locale) }}</a></p>
    @endif
    {{-- :name = THIS tenant's org name (Settings::orgName), never a hardcoded
         one — the shared ne string used to name the founding client in every
         tenant's mail. $locale is the recipient's, matching the rest of the mail. --}}
    <p class="footer">{{ __('notices.admin.mail_footer', ['name' => $orgName], $locale) }}</p>
</div>
</body>
</html>
