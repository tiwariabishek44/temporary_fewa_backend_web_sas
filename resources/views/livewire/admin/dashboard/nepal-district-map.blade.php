<div>
    @if (! $isEnabled)
        <x-module-disabled-card
            :title="__('location.map_title')"
            :message="__('location.disabled_message')"
            settingsTab="membership"
        />
    @else
        <section class="rounded-lg border border-border bg-white shadow-sm overflow-hidden" style="min-height: 620px;">
            {{-- Header --}}
            <div class="flex h-[45px] shrink-0 items-center justify-between px-4">
                <div class="flex items-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4 text-text-muted">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 6.75V15m6-6v8.25m.503 3.498 4.875-2.437c.381-.19.622-.58.622-1.006V4.82c0-.836-.88-1.38-1.628-1.006l-3.869 1.934c-.317.159-.69.159-1.006 0L9.503 3.252a1.125 1.125 0 0 0-1.006 0L3.622 5.689C3.24 5.88 3 6.27 3 6.695V19.18c0 .836.88 1.38 1.628 1.006l3.869-1.934c.317-.159.69-.159 1.006 0l4.994 2.497c.317.158.69.158 1.006 0Z" />
                    </svg>
                    <span class="text-sm font-semibold text-text-muted">{{ __('location.map_title') }}</span>
                </div>
                <x-admin.select wire:model.live="filterProvinceId"
                    class="rounded border border-border bg-white px-2 py-1 text-xs text-text-muted focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary/40">
                    <option value="">All Provinces</option>
                    @foreach ($provinces as $province)
                        <option value="{{ $province->id }}">{{ $province->name_en }}</option>
                    @endforeach
                </x-admin.select>
            </div>
            <hr class="border-border/60">

            {{-- Map + Sidebar --}}
            <div class="flex flex-col lg:flex-row" style="min-height: 575px;">
                {{-- Left: SVG Map --}}
                <div class="flex-1 relative" x-data="nepalMap()" x-init="init()">
                    {{-- Tooltip --}}
                    <div x-show="tooltip.show" x-cloak
                        x-transition:enter="transition ease-out duration-100"
                        x-transition:enter-start="opacity-0 scale-95"
                        x-transition:enter-end="opacity-100 scale-100"
                        class="pointer-events-none absolute z-20 rounded-lg border border-border bg-white px-3 py-2 shadow-xl"
                        :style="'left:' + tooltip.x + 'px; top:' + tooltip.y + 'px; transform: translate(-50%, -120%)'">
                        <div class="text-xs font-bold text-text" x-text="tooltip.name"></div>
                        <div class="text-xs text-text-muted mt-0.5">
                            <span x-text="tooltip.count"></span> {{ __('location.members') }}
                        </div>
                        <div class="absolute left-1/2 -bottom-1 -translate-x-1/2 w-2 h-2 bg-white border-r border-b border-border rotate-45"></div>
                    </div>

                    <div class="px-4 py-4 flex justify-start items-center h-full" id="nepal-map-container">
                        @php
                            $paths = config('nepal-districts');
                            $baseColor = '#93c5fd';
                        @endphp
                        <svg viewBox="50 80 750 420" xmlns="http://www.w3.org/2000/svg"
                            style="max-height: 530px;" preserveAspectRatio="xMidYMid meet">


                            {{-- District paths --}}
                            @foreach ($paths as $district)
                                @php
                                    $code = $district['code'];
                                    $count = $districtCounts[$code] ?? 0;
                                    $isFiltered = $filteredCodes !== null && ! in_array($code, $filteredCodes);

                                    if ($isFiltered) {
                                        $fill = '#f1f5f9'; // dimmed out
                                        $strokeColor = '#e2e8f0';
                                    } elseif ($maxCount > 0 && $count > 0) {
                                        $intensity = $count / $maxCount;
                                        $r = (int) (226 - (226 - 30) * $intensity);
                                        $g = (int) (232 - (232 - 64) * $intensity);
                                        $b = (int) (240 - (240 - 175) * $intensity);
                                        $fill = "rgb($r, $g, $b)";
                                        $strokeColor = '#ffffff';
                                    } elseif ($maxCount > 0) {
                                        $fill = '#e2e8f0';
                                        $strokeColor = '#ffffff';
                                    } else {
                                        $fill = $baseColor;
                                        $strokeColor = '#ffffff';
                                    }
                                @endphp
                                <path
                                    d="{{ $district['d'] }}"
                                    fill="{{ $fill }}"
                                    stroke="{{ $strokeColor }}"
                                    stroke-width="0.8"
                                    stroke-linejoin="round"
                                    opacity="{{ $isFiltered ? '0.4' : '1' }}"
                                    class="district-path"
                                    @mouseenter="showTooltip($event, '{{ addslashes($district['name']) }}', {{ $count }})"
                                    @mouseleave="hideTooltip()"
                                />
                            @endforeach

                        </svg>
                    </div>
                </div>

                {{-- Vertical Divider --}}
                <div class="hidden lg:block w-px bg-border/60"></div>

                {{-- Right: Featured District Panel --}}
                <div class="w-full border-t border-border/60 lg:w-80 lg:border-t-0 flex flex-col">
                    @if ($featuredDistrict && $featuredPath)
                        @php
                            $fCode = $featuredDistrict->code;
                            $fCount = $districtCounts[$fCode] ?? 0;
                        @endphp

                        {{-- District SVG Shape --}}
                        <div class="flex justify-center items-center flex-1 p-4"
                            x-data="featuredDistrict()" x-init="fit()">
                            <svg x-ref="fsvg" xmlns="http://www.w3.org/2000/svg"
                                width="100%" height="100%" viewBox="0 0 840 595" preserveAspectRatio="xMidYMid meet">
                                <path x-ref="fpath" d="{{ $featuredPath['d'] }}"
                                    fill="#fef3c7"
                                    stroke="#f59e0b"
                                    stroke-width="0.8"
                                    stroke-linejoin="round" />
                            </svg>
                        </div>

                        {{-- District Name only --}}
                        <div class="text-center px-4 pb-2">
                            <p class="text-sm font-bold text-text">{{ $featuredDistrict->name_en }}</p>
                        </div>
                    @endif

                    {{-- Bottom: compact stats + scale --}}
                    <div class="border-t border-border/60 px-4 py-2.5">
                        <div class="flex items-center justify-between text-[10px]">
                            <span class="text-text-muted">{{ number_format($totalLocated) }}/{{ number_format($totalMembers) }} located</span>
                            <span class="text-text-muted">{{ $districtsWithMembers }}/{{ $totalDistricts }} districts</span>
                        </div>
                        <div class="h-1.5 rounded-full overflow-hidden mt-1.5" style="background: linear-gradient(90deg, #e2e8f0, #93c5fd, #3b82f6, #1e40af)"></div>
                        <div class="flex justify-between text-[9px] text-text-muted mt-0.5">
                            <span>0</span>
                            <span>{{ $maxCount ?: '—' }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    @endif
</div>

@push('head')
<style>
    .district-path {
        transition: fill 0.15s ease, stroke-width 0.15s ease, stroke 0.15s ease;
        cursor: pointer;
    }
    .district-path:hover {
        stroke: #1e293b !important;
        stroke-width: 1.8 !important;
        filter: brightness(0.88);
    }
</style>
@endpush

@script
<script>
    Alpine.data('featuredDistrict', () => ({
        fit() {
            const fit = () => {
                const path = this.$refs.fpath;
                const svg = this.$refs.fsvg;
                if (!path || !svg) return;
                try {
                    const bbox = path.getBBox();
                    if (bbox.width < 1 || bbox.height < 1) {
                        setTimeout(fit, 100);
                        return;
                    }
                    const pad = 8;
                    svg.setAttribute('viewBox',
                        `${bbox.x - pad} ${bbox.y - pad} ${bbox.width + pad * 2} ${bbox.height + pad * 2}`
                    );
                } catch(e) {
                    setTimeout(fit, 100);
                }
            };
            setTimeout(fit, 50);
        },
    }));

    Alpine.data('nepalMap', () => ({
        tooltip: { show: false, x: 0, y: 0, name: '', count: 0 },
        init() {},
        showTooltip(event, name, count) {
            const container = document.getElementById('nepal-map-container');
            const rect = container.getBoundingClientRect();
            this.tooltip = {
                show: true,
                x: event.clientX - rect.left,
                y: event.clientY - rect.top,
                name: name,
                count: count,
            };
        },
        hideTooltip() {
            this.tooltip.show = false;
        },
    }));
</script>
@endscript
