@extends('layouts.dashboard')

@section('title', __('Invoices & Payments'))

@section('content')
    <livewire:user.invoices.index />
@endsection
