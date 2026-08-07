@extends('layouts.dashboard', [
    'title' => __('media.admin.albums.edit_title', ['title' => $mediaAlbum->title_en]),
])

@section('content')
    <livewire:admin.media.album-form :media-album="$mediaAlbum" />
@endsection
