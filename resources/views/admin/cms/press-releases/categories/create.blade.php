@extends('layouts.dashboard', [
    'title' => __('press_releases.admin.categories.title'),
])

@section('content')
    <livewire:admin.cms.press-release-category-form />
@endsection
