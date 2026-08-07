@extends('layouts.dashboard')

@section('title', __('membership.empty.title'))

@section('content')
    <div class="space-y-4">
        <h1 class="font-display text-2xl font-semibold text-text">{{ __('membership.empty.heading') }}</h1>
        <p class="text-sm text-text-muted">{{ __('membership.empty.description') }}</p>
        <a href="{{ route('register.show') }}" class="btn-primary inline-flex items-center gap-2">
            {{ __('membership.empty.start_registration') }}
        </a>
    </div>
@endsection
