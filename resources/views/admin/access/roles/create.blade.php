@extends('layouts.dashboard', [
    'title' => __('Create Role'),
])

@section('content')
    <livewire:admin.access.role-create />
@endsection
