{{-- NCDA Network — showcases published availability networks (Medicine
     Availability module). Hidden entirely when there are no published networks. --}}
@if (!empty($networks))
    <section data-section="network" class="px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
        <div class="mx-auto max-w-7xl">
            {{-- Header --}}
            <div class="mb-10 text-center">
                <h2 class="font-display text-2xl font-bold leading-tight text-text sm:text-3xl lg:text-4xl">
                    {{ __('home.network.title') }}
                </h2>
                <div class="mt-3 h-1.5 w-32 rounded-full mx-auto" style="background: linear-gradient(to right, var(--color-brand-primary), var(--color-brand-secondary));"></div>
                <p class="mx-auto mt-4 max-w-2xl text-sm text-text-muted sm:text-base">
                    {{ __('home.network.subtitle') }}
                </p>
            </div>

            {{-- Card grid --}}
            <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($networks as $network)
                    <a href="{{ $network['web_url'] }}"
                       class="group flex flex-col overflow-hidden rounded-2xl border border-border bg-white shadow-sm transition duration-300 hover:-translate-y-1 hover:border-brand-primary hover:shadow-md">
                        {{-- Banner or branded placeholder --}}
                        @if (!empty($network['banner_url']))
                            <img src="{{ $network['banner_url'] }}" alt="{{ $network['title'] }}"
                                 class="h-40 w-full object-cover" loading="lazy">
                        @else
                            <div class="flex h-40 w-full items-center justify-center"
                                 style="background: linear-gradient(135deg, var(--color-brand-primary), var(--color-brand-secondary));">
                                <span class="font-display text-5xl font-black uppercase leading-none text-white/90">
                                    {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($network['title'], 0, 1)) }}
                                </span>
                            </div>
                        @endif

                        {{-- Body --}}
                        <div class="flex flex-1 flex-col p-5">
                            <h3 class="font-display text-base font-bold leading-snug text-text line-clamp-2 group-hover:text-brand-primary">
                                {{ $network['title'] }}
                            </h3>
                            @if (!empty($network['description']))
                                <p class="mt-2 text-sm text-text-muted line-clamp-2">
                                    {{ $network['description'] }}
                                </p>
                            @endif
                        </div>
                    </a>
                @endforeach
            </div>

            {{-- CTA --}}
            <div class="mt-10 text-center">
                <a href="{{ route('public.availability.index') }}"
                   class="inline-flex items-center gap-2 rounded-full bg-brand-primary px-6 py-2.5 text-sm font-bold text-white shadow-sm transition-all hover:shadow-md hover:brightness-110">
                    {{ __('home.network.cta') }}
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                </a>
            </div>
        </div>
    </section>
@endif
