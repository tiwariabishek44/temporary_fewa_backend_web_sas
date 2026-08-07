@extends('marketing.layout', ['title' => __('marketing.signup.disabled.title')])

@section('content')
    <section style="padding:6rem 0;">
        <div class="container" style="max-width:540px;text-align:center;">
            <h1 style="font-size:2rem;color:#f8fafc;margin-bottom:.75rem;">{{ __('marketing.signup.disabled.title') }}</h1>
            <p style="color:#94a3b8;margin-bottom:2rem;">{{ __('marketing.signup.disabled.body') }}</p>
            <a href="{{ route('marketing.contact.show') }}" class="btn btn-primary">{{ __('marketing.nav.contact') }}</a>
        </div>
    </section>
@endsection
