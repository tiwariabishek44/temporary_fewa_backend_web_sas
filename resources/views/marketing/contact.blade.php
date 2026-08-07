@extends('marketing.layout', ['title' => __('marketing.contact.title')])

@section('content')
    <section style="padding:5rem 0 2rem;text-align:center;">
        <div class="container">
            <h1 style="font-size:2rem;color:#f8fafc;margin-bottom:.5rem;">{{ __('marketing.contact.title') }}</h1>
            <p style="color:#94a3b8;max-width:540px;margin:0 auto;">{{ __('marketing.contact.subtitle') }}</p>
        </div>
    </section>

    <section style="padding:1rem 0 5rem;">
        <div class="container" style="max-width:560px;">

            @if(session('lead_received'))
                <div style="background:#064e3b66;border:1px solid #047857;color:#6ee7b7;padding:1rem;border-radius:8px;margin-bottom:1.5rem;">
                    {{ __('marketing.contact.success') }}
                </div>
            @endif

            @if($errors->any())
                <div style="background:#7f1d1d33;border:1px solid #991b1b;color:#fca5a5;padding:1rem;border-radius:8px;margin-bottom:1.5rem;">
                    {{ __('marketing.signup.errors_summary') }}
                </div>
            @endif

            <form method="POST" action="{{ route('marketing.contact.store') }}" style="background:#1e293b;border:1px solid #334155;border-radius:12px;padding:1.75rem;">
                @csrf
                <input type="hidden" name="source_page" value="{{ url()->current() }}">
                {{-- Honeypot --}}
                <div style="position:absolute;left:-10000px;" aria-hidden="true">
                    <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                </div>

                <div style="margin-bottom:1.25rem;">
                    <label style="display:block;color:#cbd5e1;font-size:.875rem;font-weight:500;margin-bottom:.4rem;">{{ __('marketing.contact.name') }}</label>
                    <input type="text" name="name" value="{{ old('name') }}" required
                        style="width:100%;background:#0f172a;border:1px solid #334155;color:#e2e8f0;padding:.625rem .75rem;border-radius:8px;font-size:.95rem;">
                    @error('name')<p style="color:#fca5a5;font-size:.825rem;margin-top:.25rem;">{{ $message }}</p>@enderror
                </div>

                <div style="margin-bottom:1.25rem;">
                    <label style="display:block;color:#cbd5e1;font-size:.875rem;font-weight:500;margin-bottom:.4rem;">{{ __('marketing.contact.email') }}</label>
                    <input type="email" name="email" value="{{ old('email') }}" required
                        style="width:100%;background:#0f172a;border:1px solid #334155;color:#e2e8f0;padding:.625rem .75rem;border-radius:8px;font-size:.95rem;">
                    @error('email')<p style="color:#fca5a5;font-size:.825rem;margin-top:.25rem;">{{ $message }}</p>@enderror
                </div>

                <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1.25rem;">
                    <div>
                        <label style="display:block;color:#cbd5e1;font-size:.875rem;font-weight:500;margin-bottom:.4rem;">{{ __('marketing.contact.organization') }}</label>
                        <input type="text" name="organization" value="{{ old('organization') }}"
                            style="width:100%;background:#0f172a;border:1px solid #334155;color:#e2e8f0;padding:.625rem .75rem;border-radius:8px;font-size:.95rem;">
                    </div>
                    <div>
                        <label style="display:block;color:#cbd5e1;font-size:.875rem;font-weight:500;margin-bottom:.4rem;">{{ __('marketing.contact.phone') }}</label>
                        <input type="tel" name="phone" value="{{ old('phone') }}"
                            style="width:100%;background:#0f172a;border:1px solid #334155;color:#e2e8f0;padding:.625rem .75rem;border-radius:8px;font-size:.95rem;">
                    </div>
                </div>

                <div style="margin-bottom:1.5rem;">
                    <label style="display:block;color:#cbd5e1;font-size:.875rem;font-weight:500;margin-bottom:.4rem;">{{ __('marketing.contact.message') }}</label>
                    <textarea name="message" rows="5" required
                        style="width:100%;background:#0f172a;border:1px solid #334155;color:#e2e8f0;padding:.625rem .75rem;border-radius:8px;font-size:.95rem;">{{ old('message') }}</textarea>
                    @error('message')<p style="color:#fca5a5;font-size:.825rem;margin-top:.25rem;">{{ $message }}</p>@enderror
                </div>

                <button type="submit" class="btn btn-primary btn-lg" style="width:100%;">{{ __('marketing.contact.submit') }}</button>
            </form>

            @if($page && $page->sections->isNotEmpty())
                <div style="margin-top:2rem;">
                    @foreach($page->sections as $section)
                        @include('marketing.content.section', ['section' => $section])
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endsection
