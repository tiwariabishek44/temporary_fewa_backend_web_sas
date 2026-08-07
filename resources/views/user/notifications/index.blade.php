{{-- A /you shell sub-page — see layouts/you.blade.php. --}}
@extends('layouts.you')

@section('title', __('notifications.title'))

@section('content')
    <section class="rounded-2xl border border-border bg-white p-6 shadow-sm">
        <h1 class="font-display text-2xl font-semibold text-text">{{ __('notifications.feed.page_title') }}</h1>
        <p class="mt-2 text-sm text-text-muted">{{ __('notifications.feed.page_subtitle') }}</p>
        <div class="mt-4">
            <livewire:user.notifications.feed />
        </div>
    </section>
@endsection
