@extends('layouts.public')

@section('title', __('Fundraising Campaigns'))

@section('content')
    {{-- Hero Section --}}
    <section class="bg-brand-primary px-3 py-12 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl text-center">
            <h1 class="text-3xl font-bold text-white sm:text-4xl">{{ __('Support Our Campaigns') }}</h1>
            <p class="mt-3 text-lg text-white/80">{{ __('Your contribution makes a difference. Browse our active campaigns and donate today.') }}</p>
        </div>
    </section>

    {{-- Campaign Grid --}}
    <section class="bg-surface px-3 py-8 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl">
            @if ($campaigns->isEmpty())
                <div class="py-16 text-center">
                    <p class="text-lg text-text-muted">{{ __('No active campaigns at the moment. Please check back later.') }}</p>
                </div>
            @else
                <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($campaigns as $campaign)
                        <a href="{{ route('public.fundraiser.show', $campaign->slug) }}" class="group block border border-border bg-white shadow-sm transition hover:shadow-md">
                            {{-- Hero Image --}}
                            <div class="relative aspect-video overflow-hidden bg-gray-100">
                                @if ($campaign->heroMedia)
                                    <img src="{{ Storage::disk($campaign->heroMedia->disk)->url($campaign->heroMedia->path) }}" alt="{{ $campaign->localizedTitle($locale) }}" class="h-full w-full object-cover transition group-hover:scale-105" loading="lazy">
                                @else
                                    <div class="flex h-full w-full items-center justify-center bg-brand-primary/10">
                                        <svg class="h-16 w-16 text-brand-primary/30" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"></path></svg>
                                    </div>
                                @endif
                                @if ($campaign->is_featured)
                                    <span class="absolute left-3 top-3 bg-amber-500 px-2 py-0.5 text-[10px] font-bold uppercase text-white">{{ __('Featured') }}</span>
                                @endif
                                @if ($campaign->status === 'completed')
                                    <span class="absolute right-3 top-3 bg-purple-600 px-2 py-0.5 text-[10px] font-bold uppercase text-white">{{ __('Completed') }}</span>
                                @endif
                            </div>

                            {{-- Content --}}
                            <div class="p-4">
                                <h3 class="text-lg font-bold text-text group-hover:text-brand-primary">{{ $campaign->localizedTitle($locale) }}</h3>
                                @if ($campaign->localizedSummary($locale))
                                    <p class="mt-1 line-clamp-2 text-sm text-text-muted">{{ $campaign->localizedSummary($locale) }}</p>
                                @endif

                                {{-- Progress Bar --}}
                                @if ($campaign->show_progress_bar && $campaign->goal_amount_npr)
                                    @php
                                        $raised = $campaign->totalConfirmedNpr();
                                        $percent = $campaign->progressPercent() ?? 0;
                                    @endphp
                                    <div class="mt-4">
                                        <div class="h-2 w-full overflow-hidden bg-gray-200">
                                            <div class="h-full bg-brand-primary transition-all" style="width: {{ min($percent, 100) }}%"></div>
                                        </div>
                                        <div class="mt-2 flex items-center justify-between text-xs text-text-muted">
                                            <span>{{ __('NPR') }} {{ number_format($raised, 0) }} {{ __('raised') }}</span>
                                            <span>{{ $percent }}%</span>
                                        </div>
                                    </div>
                                @endif

                                {{-- Stats --}}
                                <div class="mt-3 flex items-center gap-4 text-xs text-text-muted">
                                    <span>{{ $campaign->donorCount() }} {{ __('donors') }}</span>
                                    @if ($campaign->goal_amount_npr)
                                        <span>{{ __('Goal:') }} {{ __('NPR') }} {{ number_format((float)$campaign->goal_amount_npr, 0) }}</span>
                                    @endif
                                </div>
                            </div>
                        </a>
                    @endforeach
                </div>

                <div class="mt-8">
                    {{ $campaigns->links() }}
                </div>
            @endif
        </div>
    </section>
@endsection
