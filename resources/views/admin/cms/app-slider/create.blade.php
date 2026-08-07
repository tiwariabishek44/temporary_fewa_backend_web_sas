@extends('layouts.dashboard', [
    'title' => __('Create App Slider'),
])

@section('content')
    <livewire:admin.cms.app-slider-form />
@endsection
