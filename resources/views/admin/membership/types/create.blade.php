@extends('layouts.dashboard', [
    'title' => __('membership.admin.types.add'),
])

@section('content')
    <livewire:admin.membership-types.type-form />
@endsection
