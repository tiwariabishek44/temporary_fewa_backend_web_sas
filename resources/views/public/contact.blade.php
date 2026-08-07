@extends('layouts.public')

@section('title', $page['banner']['title'] ?? __('nav.public.contact'))

@section('content')
    {{-- Page header --}}
    <section data-section="banner" class="bg-surface px-4 py-8 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl">
            <h1 class="font-display text-3xl font-bold text-text sm:text-4xl">{{ $page['banner']['title'] }}</h1>
            @if (! empty($page['banner']['subtitle']))
                <p class="mt-2 text-base text-text-muted">{{ $page['banner']['subtitle'] }}</p>
            @endif
        </div>
    </section>

    {{-- Contact Section --}}
    <section data-section="content" class="relative bg-surface px-4 py-16 sm:px-6 lg:px-8">
        {{-- Decorative Element --}}
        <div class="absolute left-0 top-1/2 h-96 w-96 -translate-x-1/2 -translate-y-1/2 rounded-full bg-brand-primary/5 blur-3xl"></div>

        <div class="relative mx-auto max-w-7xl">
            <div class="grid gap-10 lg:grid-cols-2">
                {{-- LEFT: Info & Details --}}
                <div class="space-y-8">
                    <div class="space-y-4">
                        <h2 class="section-title text-left">{{ $page['intro']['title'] }}</h2>
                        <p class="text-base leading-relaxed text-text-muted">{{ $page['intro']['body'] }}</p>
                    </div>

                    @if (! empty($page['details']))
                        <div class="grid gap-5 sm:grid-cols-2">
                            @foreach ($page['details'] as $detail)
                                <article class="card group p-5 transition-colors hover:bg-brand-primary/5">
                                    <h3 class="font-semibold text-text">{{ $detail['label'] }}</h3>
                                    <p class="mt-2 text-sm text-text-muted">{{ $detail['value'] }}</p>
                                </article>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- RIGHT: Contact Form --}}
                <div class="card-featured p-8">
                    <h3 class="font-display text-2xl font-bold text-text">{{ $page['form']['heading'] ?? __('nav.public.contact') }}</h3>
                    @if (! empty($page['form']['description']))
                        <p class="mt-2 text-sm text-text-muted">{{ $page['form']['description'] }}</p>
                    @endif

                    @if (session('status'))
                        <div class="mt-4 rounded-lg border border-brand-secondary/20 bg-brand-secondary/10 px-4 py-3 text-sm text-brand-secondary">
                            {{ session('status') }}
                        </div>
                    @endif

                    <form action="{{ route('public.contact.submit') }}" method="POST" class="mt-6 space-y-5">
                        @csrf
                        <div>
                            <label class="block text-sm font-semibold text-text">{{ __('cms.contact.form_fields.name') }}</label>
                            <input type="text" name="name" value="{{ old('name') }}" required
                                class="mt-2 w-full rounded-lg border-2 border-border px-4 py-3 text-sm transition-colors focus:border-brand-primary focus:outline-none focus:ring-4 focus:ring-brand-primary/10">
                            @error('name')
                                <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-text">{{ __('cms.contact.form_fields.email') }}</label>
                            <input type="email" name="email" value="{{ old('email') }}" required
                                class="mt-2 w-full rounded-lg border-2 border-border px-4 py-3 text-sm transition-colors focus:border-brand-primary focus:outline-none focus:ring-4 focus:ring-brand-primary/10">
                            @error('email')
                                <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-text">{{ __('cms.contact.form_fields.message') }}</label>
                            <textarea name="message" rows="5" required
                                class="mt-2 w-full rounded-lg border-2 border-border px-4 py-3 text-sm transition-colors focus:border-brand-primary focus:outline-none focus:ring-4 focus:ring-brand-primary/10">{{ old('message') }}</textarea>
                            @error('message')
                                <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <button type="submit" class="hero-gradient inline-flex w-full items-center justify-center gap-2 rounded-xl px-6 py-4 font-bold text-white shadow-lg shadow-brand-primary/20 transition-all hover:-translate-y-0.5 hover:shadow-xl">
                            {{ __('cms.contact.actions.submit') }}
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                            </svg>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </section>

    {{-- Map Section --}}
    @if (! empty($page['map']['is_enabled']) && ! empty($page['map']['embed_url']))
        <section class="bg-white px-4 py-16 sm:px-6 lg:px-8">
            <div class="mx-auto max-w-7xl space-y-6">
                <h3 class="section-title text-left">{{ __('cms.contact.sections.map') }}</h3>
                <div class="card-featured relative overflow-hidden">
                    <iframe
                        src="{{ $page['map']['embed_url'] }}"
                        allowfullscreen
                        loading="lazy"
                        class="h-[420px] w-full"></iframe>
                    {{-- Decorative corner --}}
                    <div class="absolute -bottom-3 -right-3 h-24 w-24 rounded-full bg-brand-accent/20 blur-2xl"></div>
                </div>
            </div>
        </section>
    @endif
@endsection
