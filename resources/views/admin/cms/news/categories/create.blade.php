@extends('layouts.dashboard', [
    'title' => __('Create News Category'),
])

@section('content')
    <livewire:admin.cms.news-category-form />
@endsection
