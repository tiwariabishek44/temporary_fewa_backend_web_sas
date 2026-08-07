@extends('marketing.layout', ['title' => __('Page Not Found')])

@section('content')
    <section style="padding:6rem 0;">
        <div class="container" style="max-width:540px;text-align:center;">
            <div style="font-size:5rem;font-weight:700;color:#475569;margin-bottom:1rem;">404</div>
            <h1 style="font-size:1.75rem;color:#f8fafc;margin-bottom:.75rem;">{{ __('Page Not Found') }}</h1>
            <p style="color:#94a3b8;margin-bottom:2rem;">{{ __('The page you are looking for might have been removed, had its name changed, or is temporarily unavailable.') }}</p>
            <a href="{{ route('marketing.home') }}" class="btn btn-primary">{{ __('Go to Homepage') }}</a>
        </div>
    </section>
@endsection
