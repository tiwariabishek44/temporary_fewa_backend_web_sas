@extends('layouts.dashboard', [
    'title' => __('press_releases.admin.create_title'),
])

@section('content')
    <livewire:admin.cms.press-release-form />
@endsection
