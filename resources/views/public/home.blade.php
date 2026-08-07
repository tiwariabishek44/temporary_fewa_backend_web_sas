@extends('layouts.public')

@section('title', __('nav.public.home'))

@section('content')
    {{-- Guest-only, mobile-only "join us" CTA. Rendered ABOVE the banner (the
         banner is one of the sections below), self-guards on the admin setting
         + guest state, and no-ops for signed-in users. --}}
    @include('public.home.guest-cta')

    @foreach ($sections as $section)
        <x-public.section-scope :colors="$section['colors'] ?? []">
            @include("public.home.sections.{$section['key']}.{$section['variant']}")
        </x-public.section-scope>
    @endforeach

    {{-- Auto-opening recall-notice modal (homepage only). No-op when there is
         no active recall — the partial self-guards on $activeRecall. --}}
    @include('public.home.recall-modal')
@endsection
