@extends('layouts.dashboard', [
    'title' => __('membership.admin.members.create_title'),
])

@section('content')
    <livewire:admin.membership.member-create />
@endsection
