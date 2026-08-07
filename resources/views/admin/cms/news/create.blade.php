@extends('layouts.dashboard', [
    'title' => __('Create News'),
])

@section('content')
    <livewire:admin.cms.news-form />
@endsection
