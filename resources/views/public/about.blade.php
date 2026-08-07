@extends('layouts.public')

@section('title', $page['banner']['title'] ?? __('nav.public.about', [], app()->getLocale()))

@section('content')
    @foreach ($sections as $section)
        <x-public.section-scope :colors="$section['colors'] ?? []">
            @include("public.about.sections.{$section['key']}.{$section['variant']}")
        </x-public.section-scope>
    @endforeach
@endsection
