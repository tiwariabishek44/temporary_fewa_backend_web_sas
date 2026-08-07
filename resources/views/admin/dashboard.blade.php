@extends('layouts.dashboard')

@section('title', __('dashboard.title'))

@section('content')
    {{-- Desktop (md+): always the stats/charts dashboard, unchanged from before. --}}
    <div class="hidden md:block">
        @include('admin.partials.dashboard-stats')
    </div>

    {{-- Mobile (<md): the app-launcher icon grid is the landing page.
         The grid's Dashboard tile links to ?view=stats, which shows the stats here. --}}
    <div class="md:hidden">
        @if (request('view') === 'stats')
            @include('admin.partials.dashboard-stats')
        @else
            @include('layouts.partials.admin-home-grid')
        @endif
    </div>
@endsection
