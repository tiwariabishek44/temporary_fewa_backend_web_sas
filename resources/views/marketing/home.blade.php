@extends('marketing.layout', ['title' => __('marketing.home.hero.title_a').' '.__('marketing.home.hero.title_b')])

@section('content')
    <section style="padding:6rem 0 4rem;text-align:center;">
        <div class="container">
            <h1 style="font-size:clamp(2.25rem,5vw,3.75rem);font-weight:700;color:#f8fafc;line-height:1.15;margin-bottom:1.25rem;letter-spacing:-.02em;">
                {{ __('marketing.home.hero.title_a') }}<br>
                <span style="background:linear-gradient(135deg,#3b82f6,#8b5cf6);-webkit-background-clip:text;-webkit-text-fill-color:transparent">{{ __('marketing.home.hero.title_b') }}</span>
            </h1>
            <p style="font-size:1.15rem;color:#94a3b8;max-width:640px;margin:0 auto 2rem;">
                {{ __('marketing.home.hero.subtitle') }}
            </p>
            <div style="display:flex;gap:.75rem;justify-content:center;flex-wrap:wrap;">
                <a href="{{ route('marketing.signup.show') }}" class="btn btn-primary btn-lg">{{ __('marketing.home.hero.primary_cta') }}</a>
                <a href="{{ route('marketing.pricing') }}" class="btn btn-secondary btn-lg">{{ __('marketing.home.hero.secondary_cta') }}</a>
            </div>
        </div>
    </section>

    <section style="padding:3rem 0;">
        <div class="container">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:1.25rem;">
                @foreach ([
                    ['marketing.home.feature.bilingual.title', 'marketing.home.feature.bilingual.body'],
                    ['marketing.home.feature.isolated.title', 'marketing.home.feature.isolated.body'],
                    ['marketing.home.feature.modular.title', 'marketing.home.feature.modular.body'],
                ] as [$titleKey, $bodyKey])
                    <div style="background:#1e293b;border:1px solid #334155;border-radius:12px;padding:1.5rem;">
                        <h3 style="color:#f8fafc;margin-bottom:.5rem;">{{ __($titleKey) }}</h3>
                        <p style="color:#94a3b8;font-size:.9rem;">{{ __($bodyKey) }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    @if($featuredPlans->isNotEmpty())
        <section style="padding:3rem 0;">
            <div class="container" style="text-align:center;">
                <h2 style="color:#f8fafc;font-size:1.875rem;margin-bottom:.5rem;">{{ __('marketing.home.plans.title') }}</h2>
                <p style="color:#94a3b8;margin-bottom:2rem;">{{ __('marketing.home.plans.subtitle') }}</p>
                <a href="{{ route('marketing.pricing') }}" class="btn btn-primary">{{ __('marketing.home.plans.cta') }}</a>
            </div>
        </section>
    @endif

    @if($testimonials->isNotEmpty())
        <section style="padding:3rem 0;">
            <div class="container">
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:1.25rem;">
                    @foreach($testimonials as $testimonial)
                        <div style="background:#1e293b;border:1px solid #334155;border-radius:12px;padding:1.5rem;">
                            <p style="color:#cbd5e1;font-style:italic;margin-bottom:1rem;">“{{ $testimonial->quote }}”</p>
                            <div style="color:#94a3b8;font-size:.875rem;">
                                <strong style="color:#e2e8f0;">{{ $testimonial->name }}</strong>
                                @if($testimonial->organization)<br>{{ $testimonial->organization }}@endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif
@endsection
