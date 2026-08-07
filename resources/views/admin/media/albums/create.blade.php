@extends('layouts.dashboard', [
    'title' => __('media.admin.albums.create_title'),
])

@section('content')
    <livewire:admin.media.album-form />
@endsection
