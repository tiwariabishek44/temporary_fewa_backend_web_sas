@extends('marketing.layout', [
    'title' => $page->meta_title ?: $page->title,
    'description' => $page->meta_description,
])

@section('content')
    <section style="padding:5rem 0 2rem;">
        <div class="container" style="max-width:820px;">
            <h1 style="font-size:2.25rem;color:#f8fafc;margin-bottom:.5rem;">{{ $page->title }}</h1>
        </div>
    </section>

    <section style="padding:1rem 0 4rem;">
        <div class="container" style="max-width:820px;">
            @forelse($page->sections as $section)
                @include('marketing.content.section', ['section' => $section])
            @empty
                <div style="background:#1e293b;border:1px solid #334155;border-radius:12px;padding:2rem;text-align:center;color:#94a3b8;">
                    {{ $fallbackTitle }} — coming soon.
                </div>
            @endforelse
        </div>
    </section>
@endsection
