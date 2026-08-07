{{-- Associates — compact-grid variant (dense carded logo grid per type) --}}
@php $associateGroups = array_filter($home['associates']['groups'] ?? [], fn ($g) => ! empty($g['items'])); @endphp
@if (!empty($associateGroups))
    <section data-section="associates" class="px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-12">
            @foreach ($associateGroups as $group)
                <div class="space-y-8">
                    <div class="flex items-center justify-between">
                        <h2 class="font-display text-2xl font-bold text-text sm:text-3xl">{{ $group['name'] }}</h2>
                        @if (count($group['items']) > 20)
                            <a href="{{ route('public.associates') }}" class="text-sm font-semibold text-brand-primary hover:underline">{{ __('home.actions.view_all_associates') }} &rarr;</a>
                        @endif
                    </div>

                    <div class="grid grid-cols-3 gap-3 sm:grid-cols-4 md:grid-cols-6 lg:grid-cols-8 xl:grid-cols-10">
                        @foreach (array_slice($group['items'], 0, 20) as $associate)
                            @php $alt = $associate['logo_alt'] ?? $associate['name'] ?? $group['name']; @endphp
                            @if (!empty($associate['link_url']))
                                <a href="{{ $associate['link_url'] }}" target="_blank" rel="noopener noreferrer"
                                   @if (!empty($associate['name'])) title="{{ $associate['name'] }}" @endif
                                   class="group flex aspect-square flex-col items-center justify-center gap-1 rounded-lg border border-border bg-white p-2 shadow-sm transition hover:-translate-y-0.5 hover:border-brand-primary hover:shadow-md">
                                    <div class="flex h-10 w-full items-center justify-center overflow-hidden">
                                        <img src="{{ $associate['logo_url'] }}" alt="{{ $alt }}" class="h-full w-full object-contain transition group-hover:scale-105" loading="lazy">
                                    </div>
                                    @if (!empty($associate['name']))
                                        <p class="line-clamp-1 w-full text-center text-[10px] font-medium leading-tight text-text-muted">{{ $associate['name'] }}</p>
                                    @endif
                                </a>
                            @else
                                <div @if (!empty($associate['name'])) title="{{ $associate['name'] }}" @endif
                                     class="flex aspect-square flex-col items-center justify-center gap-1 rounded-lg border border-border bg-white p-2 shadow-sm">
                                    <div class="flex h-10 w-full items-center justify-center overflow-hidden">
                                        <img src="{{ $associate['logo_url'] }}" alt="{{ $alt }}" class="h-full w-full object-contain" loading="lazy">
                                    </div>
                                    @if (!empty($associate['name']))
                                        <p class="line-clamp-1 w-full text-center text-[10px] font-medium leading-tight text-text-muted">{{ $associate['name'] }}</p>
                                    @endif
                                </div>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </section>
@endif
