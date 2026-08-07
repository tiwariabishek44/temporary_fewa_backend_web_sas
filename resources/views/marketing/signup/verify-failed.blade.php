@extends('marketing.layout', ['title' => __('marketing.signup.verify_failed.title')])

@section('content')
    <section style="padding:6rem 0;">
        <div class="container" style="max-width:540px;text-align:center;">
            @php
                $reason = $reason ?? 'unknown';
                $messageKey = match($reason) {
                    'expired' => 'marketing.signup.verify_failed.expired',
                    'invalid_state' => 'marketing.signup.verify_failed.invalid_state',
                    default => 'marketing.signup.verify_failed.unknown',
                };
            @endphp
            <div style="font-size:3rem;margin-bottom:1rem;">⚠️</div>
            <h1 style="font-size:1.75rem;color:#f8fafc;margin-bottom:.75rem;">{{ __('marketing.signup.verify_failed.title') }}</h1>
            <p style="color:#94a3b8;margin-bottom:2rem;">{{ __($messageKey) }}</p>
            <a href="{{ route('marketing.signup.show') }}" class="btn btn-primary">{{ __('marketing.signup.verify_failed.cta') }}</a>
        </div>
    </section>
@endsection
