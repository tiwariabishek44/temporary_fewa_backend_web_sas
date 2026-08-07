{{-- Associates — marquee variant (horizontally scrolling logo strip per type, CSS-only) --}}
@php $associateGroups = array_filter($home['associates']['groups'] ?? [], fn ($g) => ! empty($g['items'])); @endphp
@if (!empty($associateGroups))
    <section data-section="associates" class="px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-12">
            @foreach ($associateGroups as $group)
                @php
                    $associates = array_slice($group['items'], 0, 20);
                    // Unique class so the keyframes/styles never collide across groups/sections.
                    $marqueeId = 'assoc-marquee-' . substr(md5($group['id'] . '|' . implode('|', array_column($associates, 'id'))), 0, 8);
                @endphp

                <div class="space-y-8">
                    <div class="flex items-center justify-between">
                        <h2 class="font-display text-2xl font-bold text-text sm:text-3xl">{{ $group['name'] }}</h2>
                        @if (count($group['items']) > 20)
                            <a href="{{ route('public.associates') }}" class="text-sm font-semibold text-brand-primary hover:underline">{{ __('home.actions.view_all_associates') }} &rarr;</a>
                        @endif
                    </div>

                    <div class="{{ $marqueeId }} group relative overflow-hidden rounded-2xl border border-border bg-surface py-6">
                        {{-- Edge fades for a polished, seamless feel --}}
                        <div class="pointer-events-none absolute inset-y-0 left-0 z-10 w-16 bg-gradient-to-r from-surface to-transparent sm:w-24"></div>
                        <div class="pointer-events-none absolute inset-y-0 right-0 z-10 w-16 bg-gradient-to-l from-surface to-transparent sm:w-24"></div>

                        <div class="{{ $marqueeId }}-track flex w-max items-center" aria-hidden="false">
                            {{-- Two identical sequences create the seamless -50% loop --}}
                            @for ($copy = 0; $copy < 2; $copy++)
                                @foreach ($associates as $associate)
                                    <div class="{{ $marqueeId }}-item flex shrink-0 flex-col items-center gap-2 px-8" @if ($copy === 1) aria-hidden="true" @endif>
                                        @php $alt = $associate['logo_alt'] ?? $associate['name'] ?? $group['name']; @endphp
                                        @if (!empty($associate['link_url']))
                                            <a href="{{ $associate['link_url'] }}" target="_blank" rel="noopener noreferrer" class="flex flex-col items-center gap-2 transition-opacity hover:opacity-80">
                                                <div class="flex h-16 w-28 items-center justify-center overflow-hidden">
                                                    <img src="{{ $associate['logo_url'] }}" alt="{{ $alt }}" class="h-full w-full object-contain" loading="lazy">
                                                </div>
                                                @if (!empty($associate['name']))
                                                    <p class="text-center text-xs font-medium text-text-muted">{{ $associate['name'] }}</p>
                                                @endif
                                            </a>
                                        @else
                                            <div class="flex h-16 w-28 items-center justify-center overflow-hidden">
                                                <img src="{{ $associate['logo_url'] }}" alt="{{ $alt }}" class="h-full w-full object-contain" loading="lazy">
                                            </div>
                                            @if (!empty($associate['name']))
                                                <p class="text-center text-xs font-medium text-text-muted">{{ $associate['name'] }}</p>
                                            @endif
                                        @endif
                                    </div>
                                @endforeach
                            @endfor
                        </div>
                    </div>
                </div>

                <style>
                    .{{ $marqueeId }}-track {
                        animation: {{ $marqueeId }}-scroll 40s linear infinite;
                        will-change: transform;
                    }
                    /* Pause on hover for readability */
                    .{{ $marqueeId }}:hover .{{ $marqueeId }}-track {
                        animation-play-state: paused;
                    }
                    @keyframes {{ $marqueeId }}-scroll {
                        from { transform: translateX(0); }
                        to   { transform: translateX(-50%); }
                    }
                    @media (prefers-reduced-motion: reduce) {
                        .{{ $marqueeId }}-track {
                            animation: none;
                            /* Center the single visible sequence; hide the duplicate */
                            flex-wrap: wrap;
                            justify-content: center;
                            gap: 1rem 0;
                        }
                        .{{ $marqueeId }} {
                            overflow-x: auto;
                        }
                        .{{ $marqueeId }}-track > [aria-hidden="true"] {
                            display: none;
                        }
                    }
                </style>
            @endforeach
        </div>
    </section>
@endif
