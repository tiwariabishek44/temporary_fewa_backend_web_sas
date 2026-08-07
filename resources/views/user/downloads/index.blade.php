@extends('layouts.dashboard')

@section('title', __('downloads.title'))

@section('content')
    <livewire:user.downloads.certificate-list />
@endsection
