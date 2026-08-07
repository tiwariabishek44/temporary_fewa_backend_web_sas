@extends('layouts.public')

@section('content')
<div class="mx-auto max-w-3xl px-4 py-10 space-y-6">
    <a href="{{ route('public.saving-schemes.index') }}" class="text-sm text-text-muted">&larr; {{ __('saving_schemes.public.heading') }}</a>

    <div class="border border-border p-6">
        <div class="text-xs uppercase text-text-muted">
            {{ app()->getLocale() === 'ne' ? $scheme->category?->name_ne : $scheme->category?->name_en }}
        </div>
        <h1 class="mt-1 text-2xl font-semibold">
            {{ app()->getLocale() === 'ne' ? $scheme->name_ne : $scheme->name_en }}
        </h1>

        <dl class="mt-6 space-y-2 text-sm">
            <div>
                <dt class="inline text-text-muted">{{ __('saving_schemes.public.interest_rate') }}:</dt>
                <dd class="inline font-medium text-text">{{ $scheme->interest_rate }}%</dd>
            </div>
            @if ($scheme->deposit_terms_en || $scheme->deposit_terms_ne)
                <div>
                    <dt class="inline text-text-muted">{{ __('saving_schemes.public.deposit_duration') }}:</dt>
                    <dd class="inline text-text">{{ app()->getLocale() === 'ne' ? ($scheme->deposit_terms_ne ?: $scheme->deposit_terms_en) : ($scheme->deposit_terms_en ?: $scheme->deposit_terms_ne) }}</dd>
                </div>
            @endif
        </dl>

        @if ($scheme->description_en || $scheme->description_ne)
            <div class="prose mt-6 whitespace-pre-line text-text">{{ app()->getLocale() === 'ne' ? ($scheme->description_ne ?: $scheme->description_en) : ($scheme->description_en ?: $scheme->description_ne) }}</div>
        @endif
    </div>
</div>
@endsection
