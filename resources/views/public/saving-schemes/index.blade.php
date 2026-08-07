@extends('layouts.public')

@section('content')
<div class="mx-auto max-w-6xl px-4 py-10 space-y-6">
    <h1 class="text-3xl font-semibold">{{ __('saving_schemes.public.heading') }}</h1>

    {{-- Category filter: plain GET links, NO Alpine --}}
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('public.saving-schemes.index') }}"
           class="border border-border px-3 py-1 text-sm {{ $activeCategory === 0 ? 'bg-brand-primary text-white' : 'text-text' }}">
            {{ __('saving_schemes.public.all') }}
        </a>
        @foreach ($categories as $c)
            <a href="{{ route('public.saving-schemes.index', ['category' => $c->id]) }}"
               class="border border-border px-3 py-1 text-sm {{ $activeCategory === $c->id ? 'bg-brand-primary text-white' : 'text-text' }}">
                {{ app()->getLocale() === 'ne' ? $c->name_ne : $c->name_en }}
            </a>
        @endforeach
    </div>

    @if ($schemes->isEmpty())
        <p class="text-text-muted py-12 text-center">{{ __('saving_schemes.public.empty') }}</p>
    @else
        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            @foreach ($schemes as $scheme)
                <a href="{{ route('public.saving-schemes.show', $scheme->id) }}"
                   class="block border border-border p-4 transition hover:shadow">
                    <div class="text-xs uppercase text-text-muted">
                        {{ app()->getLocale() === 'ne' ? $scheme->category?->name_ne : $scheme->category?->name_en }}
                    </div>
                    <div class="mt-1 text-lg font-medium">
                        {{ app()->getLocale() === 'ne' ? $scheme->name_ne : $scheme->name_en }}
                    </div>
                    <div class="mt-2 text-sm text-text">
                        {{ __('saving_schemes.public.interest_rate') }}: <strong>{{ $scheme->interest_rate }}%</strong>
                    </div>
                    @if ($scheme->deposit_terms_en || $scheme->deposit_terms_ne)
                        <div class="mt-1 text-sm text-text-muted">
                            {{ __('saving_schemes.public.deposit_duration') }}:
                            {{ app()->getLocale() === 'ne' ? ($scheme->deposit_terms_ne ?: $scheme->deposit_terms_en) : ($scheme->deposit_terms_en ?: $scheme->deposit_terms_ne) }}
                        </div>
                    @endif
                </a>
            @endforeach
        </div>

        <div class="mt-6">{{ $schemes->links() }}</div>
    @endif
</div>
@endsection
