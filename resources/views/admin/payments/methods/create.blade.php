@extends('layouts.dashboard', [
    'title' => __('Create Payment Method'),
])

@section('content')
    <livewire:admin.payments.payment-method-form />
@endsection
