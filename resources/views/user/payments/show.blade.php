@extends('layouts.dashboard')

@section('title', __('Payment Detail'))

@section('content')
    <livewire:user.invoices.show :invoice="$invoice" />
@endsection
