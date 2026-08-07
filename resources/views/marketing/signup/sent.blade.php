@extends('marketing.layout', ['title' => __('marketing.signup.sent.title')])

@section('content')
    <section style="padding:6rem 0;">
        <div class="container" style="max-width:540px;text-align:center;">
            <div style="width:64px;height:64px;background:#1e293b;border:1px solid #334155;border-radius:50%;display:flex;align-items:center;justify-content:center;margin:0 auto 1.5rem;font-size:1.75rem;">📬</div>
            <h1 style="font-size:2rem;color:#f8fafc;margin-bottom:.75rem;">{{ __('marketing.signup.sent.title') }}</h1>
            <p style="color:#94a3b8;margin-bottom:1.5rem;">
                {!! __('marketing.signup.sent.body', ['email' => '<strong style="color:#cbd5e1;">'.e($signupRequest->admin_email).'</strong>']) !!}
            </p>
            <div style="background:#1e293b;border:1px solid #334155;border-radius:8px;padding:1rem;color:#94a3b8;font-size:.875rem;margin-bottom:1.5rem;">
                {!! __('marketing.signup.sent.expires', [
                    'hours' => (int) \App\Models\PlatformSetting::get('signup.verification_ttl_hours'),
                    'try_again' => '<a href="'.route('marketing.signup.show').'" style="color:#a5b4fc;">'.__('marketing.signup.sent.try_again').'</a>',
                ]) !!}
            </div>
        </div>
    </section>
@endsection
