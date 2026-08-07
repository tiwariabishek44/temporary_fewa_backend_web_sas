@extends('marketing.layout', ['title' => __('marketing.pricing.title')])

@section('content')
    <section style="padding:5rem 0 2rem;text-align:center;">
        <div class="container">
            <h1 style="font-size:clamp(2rem,4vw,3rem);font-weight:700;color:#f8fafc;margin-bottom:.75rem;">{{ __('marketing.pricing.title') }}</h1>
            <p style="color:#94a3b8;max-width:560px;margin:0 auto;">
                {{ __('marketing.pricing.subtitle') }}
            </p>
        </div>
    </section>

    <section style="padding:2rem 0 3rem;">
        <div class="container">
            @if($plans->isEmpty())
                <div style="text-align:center;padding:3rem;background:#1e293b;border:1px solid #334155;border-radius:12px;">
                    <h3 style="color:#f8fafc;margin-bottom:.75rem;">{{ __('marketing.pricing.empty.title') }}</h3>
                    <p style="color:#94a3b8;margin-bottom:1.5rem;">{{ __('marketing.pricing.empty.body') }}</p>
                    <a href="{{ route('marketing.contact.show') }}" class="btn btn-primary">{{ __('marketing.pricing.empty.cta') }}</a>
                </div>
            @else
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:1.25rem;">
                    @foreach($plans as $plan)
                        @php
                            $features = $plan->marketingFeaturesFor(app()->getLocale());
                        @endphp
                        <div style="background:#1e293b;border:1px solid {{ $plan->is_featured ? '#6366f1' : '#334155' }};border-radius:12px;padding:1.75rem;display:flex;flex-direction:column;{{ $plan->is_featured ? 'box-shadow:0 0 0 4px rgba(99,102,241,.15);' : '' }}">
                            @if($plan->is_featured)
                                <div style="display:inline-block;padding:.25rem .65rem;background:#4338ca;color:#e0e7ff;border-radius:9999px;font-size:.7rem;font-weight:600;letter-spacing:.05em;text-transform:uppercase;align-self:flex-start;margin-bottom:.75rem;">{{ __('marketing.pricing.featured_badge') }}</div>
                            @endif
                            <h3 style="color:#f8fafc;font-size:1.25rem;margin-bottom:.25rem;">{{ $plan->name }}</h3>
                            @if($plan->description)
                                <p style="color:#94a3b8;font-size:.875rem;margin-bottom:1.25rem;">{{ \Illuminate\Support\Str::limit($plan->description, 100) }}</p>
                            @endif
                            <div style="margin-bottom:1.5rem;">
                                <span style="color:#f8fafc;font-size:2.25rem;font-weight:700;">NPR {{ number_format((float) $plan->price_monthly) }}</span>
                                <span style="color:#94a3b8;font-size:.9rem;">{{ __('marketing.pricing.per_month') }}</span>
                            </div>
                            @if(!empty($features))
                                <ul style="list-style:none;flex:1;margin-bottom:1.5rem;">
                                    @foreach($features as $feature)
                                        <li style="padding:.4rem 0;color:#cbd5e1;font-size:.9rem;display:flex;gap:.5rem;align-items:flex-start;">
                                            <span style="color:#34d399;flex-shrink:0;">✓</span>
                                            <span>{{ $feature }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                            <a href="{{ route('marketing.signup.show', ['plan' => $plan->id]) }}"
                               class="btn {{ $plan->is_featured ? 'btn-primary' : 'btn-secondary' }}"
                               style="text-align:center;">
                                {{ __('marketing.pricing.choose', ['plan' => $plan->name]) }}
                            </a>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    @if($faqs->isNotEmpty())
        <section style="padding:2rem 0 5rem;">
            <div class="container" style="max-width:760px;">
                <h2 style="text-align:center;color:#f8fafc;font-size:1.75rem;margin-bottom:2rem;">FAQ</h2>
                <div style="display:flex;flex-direction:column;gap:.75rem;">
                    @foreach($faqs as $faq)
                        <details style="background:#1e293b;border:1px solid #334155;border-radius:8px;padding:1rem 1.25rem;">
                            <summary style="cursor:pointer;color:#f8fafc;font-weight:600;list-style:none;">{{ $faq->question }}</summary>
                            <p style="color:#94a3b8;margin-top:.75rem;line-height:1.65;">{{ $faq->answer }}</p>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>
    @endif
@endsection
