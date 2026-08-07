@extends('layouts.dashboard')

@section('title', __('downloads.admin.create_title'))

@section('content')
    <livewire:admin.downloads.download-form />
@endsection
