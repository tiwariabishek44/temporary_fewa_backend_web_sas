@extends('layouts.dashboard')

@section('title', __('documents.title'))

@section('content')
    <livewire:user.documents.manager />
@endsection
