@extends('layouts.public')

@section('title', __('Donation Status'))

@section('content')
    <section class="bg-surface px-3 py-12 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-2xl">
            <div class="border border-border bg-white p-8 shadow-sm text-center">
                @if (session('success'))
                    <div class="mb-6 inline-flex items-center justify-center rounded-full bg-green-100 p-4">
                        <svg class="h-10 w-10 text-green-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                    </div>
                    <h1 class="text-2xl font-bold text-text">{{ __('Thank You!') }}</h1>
                    <p class="mt-2 text-text-muted">{{ session('success') }}</p>
                @else
                    <h1 class="text-2xl font-bold text-text">{{ __('Donation Status') }}</h1>
                @endif

                <div class="mt-8 border border-border p-6 text-left">
                    <dl class="space-y-4 text-sm">
                        <div class="flex justify-between">
                            <dt class="text-text-muted">{{ __('Reference No') }}</dt>
                            <dd class="font-bold text-text">{{ $donation->reference_no }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-text-muted">{{ __('Campaign') }}</dt>
                            <dd class="font-semibold text-text">
                                <a href="{{ route('public.fundraiser.show', $donation->campaign?->slug ?? '#') }}" class="text-brand-primary hover:underline">
                                    {{ $donation->campaign?->localizedTitle($locale) ?? '—' }}
                                </a>
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-text-muted">{{ __('Amount') }}</dt>
                            <dd class="font-bold text-text">{{ __('NPR') }} {{ number_format((float)$donation->amount_npr, 2) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-text-muted">{{ __('Donor') }}</dt>
                            <dd class="text-text">{{ $donation->displayDonorName() }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-text-muted">{{ __('Date') }}</dt>
                            <dd class="text-text">{{ $donation->created_at->format('M d, Y H:i') }}</dd>
                        </div>
                        <div class="flex justify-between items-center">
                            <dt class="text-text-muted">{{ __('Status') }}</dt>
                            <dd>
                                @php
                                    $statusConfig = [
                                        'pending_payment' => ['label' => __('Awaiting Payment'), 'class' => 'bg-gray-100 text-gray-700'],
                                        'pending_review' => ['label' => __('Payment Under Review'), 'class' => 'bg-amber-100 text-amber-700'],
                                        'confirmed' => ['label' => __('Confirmed'), 'class' => 'bg-green-100 text-green-700'],
                                        'failed' => ['label' => __('Failed'), 'class' => 'bg-red-100 text-red-700'],
                                        'refunded' => ['label' => __('Refunded'), 'class' => 'bg-purple-100 text-purple-700'],
                                    ];
                                    $cfg = $statusConfig[$donation->status] ?? ['label' => $donation->status, 'class' => 'bg-gray-100 text-gray-700'];
                                @endphp
                                <span class="inline-flex items-center px-3 py-1 text-xs font-semibold {{ $cfg['class'] }}">{{ $cfg['label'] }}</span>
                            </dd>
                        </div>
                    </dl>
                </div>

                {{-- If pending payment, show payment info again --}}
                @if ($donation->status === 'pending_payment' && $donation->campaign)
                    <div class="mt-6 border border-amber-200 bg-amber-50 p-4 text-left text-sm">
                        <p class="font-semibold text-amber-800">{{ __('Please complete your payment and upload the slip.') }}</p>
                        <p class="mt-2 text-amber-700">
                            <a href="{{ route('public.fundraiser.show', $donation->campaign->slug) }}#donate" class="font-semibold underline">{{ __('Go to campaign page to upload payment slip') }}</a>
                        </p>
                    </div>
                @endif

                <div class="mt-8">
                    <a href="{{ route('public.fundraiser') }}" class="text-sm text-brand-primary hover:underline">&larr; {{ __('Browse more campaigns') }}</a>
                </div>
            </div>
        </div>
    </section>
@endsection
