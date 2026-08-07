@extends('layouts.public')

@section('title', __('Member Sign In'))

@section('content')
    <section class="px-6 py-16">
        <div class="mx-auto flex min-h-[50vh] w-full max-w-5xl items-center justify-center">
            @include('auth.partials.login-card')
        </div>
    </section>
@endsection
