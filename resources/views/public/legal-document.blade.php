@extends('layouts.public')

@section('title', $title)

@section('content')
    <section class="bg-surface px-4 py-12 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-3xl">
            <h1 class="font-display text-3xl font-bold text-text sm:text-4xl">{{ $title }}</h1>

            @if ($body)
                {{-- $body is sanitized HTML (Purifier richtext profile). --}}
                <div class="prose prose-neutral mt-8 max-w-none leading-relaxed text-text-muted">
                    {!! $body !!}
                </div>
            @else
                <div class="mt-8 rounded-lg border border-border bg-surface-muted p-8 text-center">
                    <p class="text-base text-text-muted">
                        {{ __('This document has not been published yet.') }}
                    </p>
                </div>
            @endif
        </div>
    </section>
@endsection
