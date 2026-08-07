    {{-- Associates — default variant (clean carded logo grid, one block per type) --}}
    @php $associateGroups = array_filter($home['associates']['groups'] ?? [], fn ($g) => ! empty($g['items'])); @endphp
    @if (!empty($associateGroups))
        <section data-section="associates" class="px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
            <div class="mx-auto max-w-7xl space-y-12">
                @foreach ($associateGroups as $group)
                    <div class="space-y-8">
                        <div class="flex items-center justify-between">
                            <h2 class="font-display text-xl font-bold text-text sm:text-2xl text-center">{{ $group['name'] }}</h2>
                            @if (count($group['items']) > 20)
                                <a href="{{ route('public.associates') }}" class="text-sm font-semibold text-brand-primary hover:underline">{{ __('home.actions.view_all_associates') }} &rarr;</a>
                            @endif
                        </div>

                        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6">
                            @foreach (array_slice($group['items'], 0, 20) as $associate)
                                @php $alt = $associate['logo_alt'] ?? $associate['name'] ?? $group['name']; @endphp
                                @if (!empty($associate['link_url']))
                                    <a href="{{ $associate['link_url'] }}" target="_blank" rel="noopener noreferrer"
                                       @if (!empty($associate['name'])) title="{{ $associate['name'] }}" @endif
                                       class="group flex flex-col items-center gap-3 rounded-xl border border-border bg-white p-5 shadow-sm transition duration-300 hover:-translate-y-1 hover:border-brand-primary hover:shadow-md">
                                        <div class="flex h-14 w-full items-center justify-center overflow-hidden">
                                            <img src="{{ $associate['logo_url'] }}" alt="{{ $alt }}" class="h-full max-w-full object-contain grayscale opacity-70 transition duration-300 group-hover:grayscale-0 group-hover:opacity-100" loading="lazy">
                                        </div>
                                        @if (!empty($associate['name']))
                                            <p class="line-clamp-2 text-center text-xs font-medium text-text">{{ $associate['name'] }}</p>
                                        @endif
                                    </a>
                                @else
                                    <div @if (!empty($associate['name'])) title="{{ $associate['name'] }}" @endif
                                         class="flex flex-col items-center gap-3 rounded-xl border border-border bg-white p-5 shadow-sm">
                                        <div class="flex h-14 w-full items-center justify-center overflow-hidden">
                                            <img src="{{ $associate['logo_url'] }}" alt="{{ $alt }}" class="h-full max-w-full object-contain" loading="lazy">
                                        </div>
                                        @if (!empty($associate['name']))
                                            <p class="line-clamp-2 text-center text-xs font-medium text-text">{{ $associate['name'] }}</p>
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
