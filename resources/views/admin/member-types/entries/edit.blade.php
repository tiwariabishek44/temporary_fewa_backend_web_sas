@extends('layouts.dashboard', [
    'title' => __('member-types.entries.edit_title', [
        'type' => app()->getLocale() === 'ne' && filled($memberType->name_ne) ? $memberType->name_ne : $memberType->name_en,
    ]),
])

@section('content')
    <livewire:admin.member-types.entry-form :member-type="$memberType" :entry="$entry" />
@endsection
