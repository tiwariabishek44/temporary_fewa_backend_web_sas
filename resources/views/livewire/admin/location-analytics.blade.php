<div class="space-y-5">
    {{-- MOBILE (md:hidden): house style header --}}
    <x-admin.mobile.header :title="__('location.analytics_title')"
                           :eyebrow="__('nav.bottom.home')"
                           :eyebrow-href="route('admin.dashboard')" />

    {{-- Header --}}
    <div class="hidden md:flex items-center justify-between">
        <div>
            <h2 class="text-lg font-bold text-text">{{ __('location.analytics_title') }}</h2>
            <p class="text-xs text-text-muted mt-0.5">{{ __('location.analytics_subtitle') }}</p>
        </div>
    </div>

    @if (! $isEnabled)
        <x-module-disabled-card
            :title="__('location.disabled_title')"
            :message="__('location.disabled_message')"
            settingsTab="membership"
        />
    @else
        {{-- Summary Cards --}}
        <section class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div class="rounded-lg border border-border bg-white p-4">
                <p class="text-[10px] font-bold uppercase tracking-wider text-text-muted">{{ __('location.total_members') }}</p>
                <p class="text-2xl font-bold text-text mt-1">{{ number_format($totalMembers) }}</p>
            </div>
            <div class="rounded-lg border border-border bg-white p-4">
                <p class="text-[10px] font-bold uppercase tracking-wider text-text-muted">{{ __('location.located_members') }}</p>
                <p class="text-2xl font-bold text-brand-primary mt-1">{{ number_format($totalLocated) }}</p>
            </div>
            <div class="rounded-lg border border-border bg-white p-4">
                <p class="text-[10px] font-bold uppercase tracking-wider text-text-muted">{{ __('location.coverage') }}</p>
                <p class="text-2xl font-bold text-status-success mt-1">
                    {{ $totalMembers > 0 ? round(($totalLocated / $totalMembers) * 100, 1) : 0 }}%
                </p>
            </div>
        </section>

        {{-- Filters --}}
        <section class="flex flex-wrap items-end gap-3 rounded-lg border border-border bg-white px-4 py-3">
            <div class="space-y-1">
                <label class="text-[10px] font-bold uppercase tracking-wider text-text-muted">{{ __('location.filter_province') }}</label>
                <x-admin.select wire:model.live="filterProvinceId"
                    class="rounded border border-border bg-white px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('location.filter_all') }}</option>
                    @foreach ($provinces as $province)
                        <option value="{{ $province->id }}">{{ $province->name_en }}</option>
                    @endforeach
                </x-admin.select>
            </div>
        </section>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
            {{-- Map --}}
            <section class="rounded-lg border border-border bg-white shadow-sm lg:col-span-2 overflow-hidden">
                <div class="border-b border-border px-4 py-3 flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-text">{{ __('location.district_breakdown') }}</h3>
                </div>
                <div id="leaflet-map"
                    class="h-[480px] w-full"
                    wire:key="leaflet-{{ $filterProvinceId ?? 'all' }}"
                    wire:ignore></div>
            </section>

            {{-- District List --}}
            <section class="rounded-lg border border-border bg-white shadow-sm overflow-hidden">
                <div class="border-b border-border px-4 py-3">
                    <h3 class="text-sm font-semibold text-text">{{ __('location.district_breakdown') }}</h3>
                    @php $activeDistricts = collect($districtData)->where('count', '>', 0); @endphp
                    <p class="text-[10px] text-text-muted mt-0.5">{{ $activeDistricts->count() }} districts with members</p>
                </div>
                <div class="max-h-[436px] overflow-y-auto divide-y divide-border/50">
                    @forelse ($activeDistricts as $district)
                        <div class="flex items-center justify-between px-4 py-2.5 hover:bg-surface/50 transition-colors">
                            <div class="min-w-0">
                                <span class="text-sm font-medium text-text">{{ $district['name'] }}</span>
                                <span class="block text-[10px] text-text-muted">{{ $district['province'] }}</span>
                            </div>
                            <div class="ml-3 flex items-center gap-2">
                                <div class="h-1.5 rounded-full bg-brand-primary/20 w-16">
                                    @php $barWidth = $activeDistricts->max('count') > 0 ? ($district['count'] / $activeDistricts->max('count')) * 100 : 0; @endphp
                                    <div class="h-full rounded-full bg-brand-primary" style="width: {{ $barWidth }}%"></div>
                                </div>
                                <span class="text-sm font-bold tabular-nums text-brand-primary w-8 text-right">{{ $district['count'] }}</span>
                            </div>
                        </div>
                    @empty
                        <div class="px-4 py-12 text-center">
                            <p class="text-xs text-text-muted">{{ __('location.no_data') }}</p>
                        </div>
                    @endforelse
                </div>
            </section>
        </div>

    @endif
</div>

@push('head')
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
        integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY="
        crossorigin="" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
        integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo="
        crossorigin=""></script>
@endpush

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        var mapEl = document.getElementById('leaflet-map');
        if (!mapEl || typeof L === 'undefined') return;

        var map = L.map('leaflet-map', { zoomControl: false }).setView([28.3949, 84.1240], 7);
        L.control.zoom({ position: 'bottomright' }).addTo(map);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OSM', maxZoom: 18
        }).addTo(map);

        // District choropleth (member counts by district code)
        var districtCounts = @json(collect($districtData)->pluck('count', 'code')->toArray());
        var maxCount = Math.max.apply(null, Object.values(districtCounts).concat([1]));

        fetch('/geojson/nepal-districts.json').then(function(r) {
            return r.ok ? r.json() : null;
        }).then(function(geojson) {
            if (!geojson) return;
            L.geoJSON(geojson, {
                style: function(f) {
                    var c = districtCounts[f.properties.district_code] || 0;
                    var intensity = c / maxCount;
                    var r = Math.round(239 - 209 * intensity);
                    var g = Math.round(246 - 182 * intensity);
                    var b = Math.round(255 - 80 * intensity);
                    return { fillColor: c ? 'rgb('+r+','+g+','+b+')' : '#f1f5f9', weight: 1, opacity: 0.7, color: '#94a3b8', fillOpacity: 0.8 };
                },
                onEachFeature: function(f, layer) {
                    var c = districtCounts[f.properties.district_code] || 0;
                    layer.bindPopup('<b>' + (f.properties.name_en || '') + '</b><br>' + c + ' members');
                    layer.on('mouseover', function() { this.setStyle({ weight: 2, color: '#1e293b', fillOpacity: 1 }); this.openPopup(); });
                    layer.on('mouseout', function() { this.setStyle({ weight: 1, color: '#94a3b8', fillOpacity: 0.8 }); this.closePopup(); });
                },
            }).addTo(map);
        }).catch(function() {});
    });
</script>
@endpush
