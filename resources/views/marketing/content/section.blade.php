@php
    $title = $section->localized('title') ?: $section->title;
    $body = $section->localized('body');
    $items = $section->items();
@endphp

<div style="margin-bottom:2rem;">
    @switch($section->type)
        @case(\App\Models\LandingPageSection::TYPE_HERO)
            <div style="text-align:center;padding:2rem 0;">
                @if($title)<h2 style="color:#f8fafc;font-size:2rem;margin-bottom:.75rem;">{{ $title }}</h2>@endif
                @if($body)<p style="color:#94a3b8;max-width:560px;margin:0 auto;">{{ $body }}</p>@endif
            </div>
            @break

        @case(\App\Models\LandingPageSection::TYPE_TEXT)
            @if($title)<h2 style="color:#f8fafc;font-size:1.5rem;margin-bottom:.75rem;">{{ $title }}</h2>@endif
            @if($body)<div style="color:#cbd5e1;line-height:1.75;white-space:pre-line;">{{ $body }}</div>@endif
            @break

        @case(\App\Models\LandingPageSection::TYPE_FEATURES)
            @if($title)<h2 style="color:#f8fafc;font-size:1.5rem;margin-bottom:1rem;">{{ $title }}</h2>@endif
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:1rem;">
                @foreach($items as $item)
                    <div style="background:#1e293b;border:1px solid #334155;border-radius:10px;padding:1.25rem;">
                        @if(!empty($item['title']))<h3 style="color:#f8fafc;font-size:1rem;margin-bottom:.4rem;">{{ $item['title'] }}</h3>@endif
                        @if(!empty($item['body']))<p style="color:#94a3b8;font-size:.9rem;">{{ $item['body'] }}</p>@endif
                    </div>
                @endforeach
            </div>
            @break

        @case(\App\Models\LandingPageSection::TYPE_FAQ)
            @if($title)<h2 style="color:#f8fafc;font-size:1.5rem;margin-bottom:1rem;">{{ $title }}</h2>@endif
            <div style="display:flex;flex-direction:column;gap:.5rem;">
                @foreach($items as $item)
                    <details style="background:#1e293b;border:1px solid #334155;border-radius:8px;padding:.85rem 1.15rem;">
                        <summary style="cursor:pointer;color:#f8fafc;font-weight:600;list-style:none;">{{ $item['question'] ?? '' }}</summary>
                        <p style="color:#94a3b8;margin-top:.65rem;">{{ $item['answer'] ?? '' }}</p>
                    </details>
                @endforeach
            </div>
            @break

        @case(\App\Models\LandingPageSection::TYPE_CTA)
            <div style="text-align:center;padding:2rem;background:#1e293b;border:1px solid #334155;border-radius:12px;">
                @if($title)<h2 style="color:#f8fafc;font-size:1.5rem;margin-bottom:.5rem;">{{ $title }}</h2>@endif
                @if($body)<p style="color:#94a3b8;margin-bottom:1.25rem;">{{ $body }}</p>@endif
                @php $href = $section->localized('cta_href') ?: route('marketing.signup.show'); @endphp
                @php $label = $section->localized('cta_label') ?: __('marketing.nav.signup'); @endphp
                <a href="{{ $href }}" class="btn btn-primary">{{ $label }}</a>
            </div>
            @break

        @case(\App\Models\LandingPageSection::TYPE_TESTIMONIALS)
            @if($title)<h2 style="color:#f8fafc;font-size:1.5rem;margin-bottom:1rem;">{{ $title }}</h2>@endif
            @php
                $testimonials = \App\Models\LandingTestimonial::query()->active()->limit(6)->get();
            @endphp
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:1rem;">
                @foreach($testimonials as $t)
                    <div style="background:#1e293b;border:1px solid #334155;border-radius:10px;padding:1.25rem;">
                        <p style="color:#cbd5e1;font-style:italic;">“{{ $t->quote }}”</p>
                        <div style="margin-top:.75rem;color:#94a3b8;font-size:.875rem;"><strong style="color:#e2e8f0;">{{ $t->name }}</strong>@if($t->organization) · {{ $t->organization }}@endif</div>
                    </div>
                @endforeach
            </div>
            @break
    @endswitch
</div>
