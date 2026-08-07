@extends('layouts.dashboard', [
    'title' => __('Create Admin User'),
])

@section('content')
    <livewire:admin.access.user-create />
@endsection
