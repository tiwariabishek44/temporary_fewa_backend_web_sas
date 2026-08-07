@extends('layouts.dashboard', [
    'title' => __('events.admin.categories.create_title'),
])

@section('content')
    <livewire:admin.cms.event-category-form />
@endsection
