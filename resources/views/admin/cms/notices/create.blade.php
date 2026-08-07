@extends('layouts.dashboard', [
    'title' => __('Create Notice'),
])

@section('content')
    <livewire:admin.cms.notice-form />
@endsection
