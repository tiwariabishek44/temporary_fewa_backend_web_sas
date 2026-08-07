@extends('layouts.dashboard', [
    'title' => __('events.admin.create_title'),
])

@section('content')
    <livewire:admin.cms.event-form />
@endsection
