{{--
    GPS map view / picker.

    Renders the business GPS coordinate on a Leaflet map instead of leaving the
    admin to read two raw floats. Reuses the SAME map stack already shipped in
    resources/views/livewire/admin/location-analytics.blade.php — Leaflet 1.9.4
    + OpenStreetMap raster tiles — so there is exactly one map stack in the app.

    Modes:
      - editable: click the map (or drag the pin) to set the coordinate; the two
        Livewire-bound inputs named by :latInputId/:lngInputId are kept in sync
        both ways. Used on the admin "create listing" form.
      - read-only (default): displays the pin only. Used on the admin detail page.

    Null coordinates are a first-class case: the map still renders, centred on
    Nepal at country zoom, with NO marker and no JS error.

    Deliberate implementation notes (each guards a known trap in this repo):
      - Leaflet's CSS/JS are injected at runtime from the 'scripts' stack, NOT
        pushed onto the 'head' stack. The head stack is flushed before body
        content renders, which silently drops pushes made from a nested body
        component. The 'scripts' stack flushes at the end of body, so it always
        works no matter how deeply this component is nested.
      - The map container carries wire:ignore. Leaflet writes its own DOM inside
        it, and the create form re-renders on every province/district change —
        without wire:ignore, Livewire's morph would tear the map out.
      - If the CDN is unreachable, the raw coordinates stay visible and the map
        box degrades to a muted message. It never throws.
--}}

@props([
    'lat' => null,
    'lng' => null,
    'editable' => false,
    'latInputId' => 'gps_lat',
    'lngInputId' => 'gps_lng',
    'height' => 'h-72',
])

@php
    // DETERMINISTIC id — must survive a Livewire morph unchanged. A random id would
    // be regenerated on every render, so the wire:ignore'd map div would keep its
    // old id while the sibling "Clear pin" button got a fresh one, silently breaking
    // the data-gps-map-clear lookup between them.
    $gpsMapId = 'gps-map-' . \Illuminate\Support\Str::slug($latInputId . '-' . $lngInputId)
        . ($editable ? '-edit' : '-view');

    $gpsLat = is_numeric($lat) ? (float) $lat : null;
    $gpsLng = is_numeric($lng) ? (float) $lng : null;

    // 0/0 is the Atlantic off West Africa — no Nepali business is there. Treat a
    // literal 0/0 as "no coordinate" rather than dropping a pin in the ocean.
    $gpsHasCoords = $gpsLat !== null && $gpsLng !== null
        && $gpsLat >= -90 && $gpsLat <= 90
        && $gpsLng >= -180 && $gpsLng <= 180
        && ! ($gpsLat === 0.0 && $gpsLng === 0.0);
@endphp

<div class="space-y-1.5" data-gps-map-wrapper>
    <div wire:ignore
        id="{{ $gpsMapId }}"
        class="{{ $height }} w-full border border-border bg-surface"
        data-gps-map
        data-editable="{{ $editable ? '1' : '0' }}"
        data-lat="{{ $gpsHasCoords ? $gpsLat : '' }}"
        data-lng="{{ $gpsHasCoords ? $gpsLng : '' }}"
        {{-- Emitted even when read-only: a read-only FORM (an unlisted member
             listing) passes no :lat/:lng, so the pin is still seeded from the
             bound inputs. Interactivity is gated on data-editable, not on these. --}}
        data-lat-input="{{ $latInputId }}"
        data-lng-input="{{ $lngInputId }}"></div>

    @if ($editable)
        <div class="flex items-center justify-between gap-3">
            <p class="text-xs text-text-muted">{{ __('location.map_pick_hint') }}</p>
            <button type="button"
                class="shrink-0 text-xs font-semibold text-text-muted underline hover:text-text"
                data-gps-map-clear="{{ $gpsMapId }}">
                {{ __('location.map_clear') }}
            </button>
        </div>
    @elseif (! $gpsHasCoords)
        <p class="text-xs text-text-muted">{{ __('location.map_no_coords') }}</p>
    @endif
</div>

@once
@push('scripts')
<script>
    // Leaflet 1.9.4 + OSM tiles — same stack as the location-analytics choropleth.
    (function () {
        'use strict';

        var LEAFLET_CSS = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
        var LEAFLET_JS = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
        var CSS_SRI = 'sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=';
        var JS_SRI = 'sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=';
        var TILE_URL = 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
        var NEPAL_CENTER = [28.3949, 84.1240];
        var COUNTRY_ZOOM = 7;
        var PIN_ZOOM = 16;
        var MAP_UNAVAILABLE = @json(__('location.map_unavailable'));

        var pending = [];
        var loading = false;
        var failed = false;

        // A coordinate is only pinnable if it is numeric, in range, and not a literal
        // 0/0 — which is the Atlantic off West Africa and always means "unset" here,
        // not a real location. Mirrors the same guard on the PHP side.
        function validCoords(a, b) {
            return !isNaN(a) && !isNaN(b)
                && a >= -90 && a <= 90
                && b >= -180 && b <= 180
                && !(a === 0 && b === 0);
        }

        // Ensure Leaflet is present, then run cb(). Injects the CDN assets on first
        // call. Never throws: on network failure every waiting map degrades to text.
        function ensureLeaflet(cb) {
            if (window.L && window.L.map) { cb(); return; }
            if (failed) { return; }

            pending.push(cb);
            if (loading) { return; }
            loading = true;

            if (!document.querySelector('link[data-fewa-leaflet]')) {
                var css = document.createElement('link');
                css.rel = 'stylesheet';
                css.href = LEAFLET_CSS;
                css.integrity = CSS_SRI;
                css.crossOrigin = 'anonymous';
                css.setAttribute('data-fewa-leaflet', '');
                document.head.appendChild(css);
            }

            var js = document.createElement('script');
            js.src = LEAFLET_JS;
            js.integrity = JS_SRI;
            js.crossOrigin = 'anonymous';
            js.onload = function () {
                loading = false;
                var queue = pending.splice(0, pending.length);
                queue.forEach(function (fn) {
                    try { fn(); } catch (e) { /* one bad map must not kill the rest */ }
                });
            };
            js.onerror = function () {
                loading = false;
                failed = true;
                pending.splice(0, pending.length);
                // Degrade gracefully — the raw lat/lng text stays on screen.
                document.querySelectorAll('[data-gps-map]').forEach(function (el) {
                    el.classList.add('flex', 'items-center', 'justify-center');
                    el.textContent = MAP_UNAVAILABLE;
                    el.classList.add('text-xs', 'text-text-muted');
                });
            };
            document.head.appendChild(js);
        }

        function initMap(el) {
            if (el.dataset.gpsMapReady === '1') { return; }
            el.dataset.gpsMapReady = '1';

            var editable = el.dataset.editable === '1';
            var latInput = el.dataset.latInput ? document.getElementById(el.dataset.latInput) : null;
            var lngInput = el.dataset.lngInput ? document.getElementById(el.dataset.lngInput) : null;

            var lat = parseFloat(el.dataset.lat);
            var lng = parseFloat(el.dataset.lng);

            // On an edit form the current coordinate is already rendered into the
            // Livewire-bound inputs, so read it from there when the component was
            // not handed an explicit one. Keeps the parent views prop-free.
            if ((isNaN(lat) || isNaN(lng)) && latInput && lngInput) {
                lat = parseFloat(latInput.value);
                lng = parseFloat(lngInput.value);
            }

            var hasCoords = validCoords(lat, lng);

            var map = L.map(el, { zoomControl: false, scrollWheelZoom: false })
                .setView(hasCoords ? [lat, lng] : NEPAL_CENTER, hasCoords ? PIN_ZOOM : COUNTRY_ZOOM);

            L.control.zoom({ position: 'bottomright' }).addTo(map);
            L.tileLayer(TILE_URL, {
                attribution: '&copy; OpenStreetMap contributors',
                maxZoom: 19,
            }).addTo(map);

            // Leaflet mis-measures a container that was hidden/resizing at init.
            setTimeout(function () { map.invalidateSize(); }, 120);

            var marker = null;
            var writingInputs = false;

            function pushToInputs(a, b) {
                if (!latInput || !lngInput) { return; }
                writingInputs = true;
                latInput.value = a === null ? '' : a.toFixed(6);
                lngInput.value = b === null ? '' : b.toFixed(6);
                // Livewire reads the DOM value off the input event; this keeps the
                // wire:model state in sync without an extra server round-trip.
                latInput.dispatchEvent(new Event('input', { bubbles: true }));
                lngInput.dispatchEvent(new Event('input', { bubbles: true }));
                writingInputs = false;
            }

            function placeMarker(a, b) {
                if (marker) {
                    marker.setLatLng([a, b]);
                    return;
                }
                marker = L.marker([a, b], { draggable: editable }).addTo(map);
                if (editable) {
                    marker.on('dragend', function () {
                        var p = marker.getLatLng();
                        pushToInputs(p.lat, p.lng);
                    });
                }
            }

            function clearMarker() {
                if (marker) {
                    map.removeLayer(marker);
                    marker = null;
                }
            }

            if (hasCoords) { placeMarker(lat, lng); }

            if (!editable) { return; }

            map.on('click', function (e) {
                placeMarker(e.latlng.lat, e.latlng.lng);
                pushToInputs(e.latlng.lat, e.latlng.lng);
            });

            // Typing a coordinate by hand moves the pin.
            function syncFromInputs() {
                if (writingInputs || !latInput || !lngInput) { return; }
                var a = parseFloat(latInput.value);
                var b = parseFloat(lngInput.value);
                if (!validCoords(a, b)) {
                    clearMarker();
                    return;
                }
                placeMarker(a, b);
                map.setView([a, b], Math.max(map.getZoom(), PIN_ZOOM));
            }

            if (latInput) { latInput.addEventListener('change', syncFromInputs); }
            if (lngInput) { lngInput.addEventListener('change', syncFromInputs); }

            var clearBtn = document.querySelector('[data-gps-map-clear="' + el.id + '"]');
            if (clearBtn) {
                clearBtn.addEventListener('click', function () {
                    clearMarker();
                    pushToInputs(null, null);
                    map.setView(NEPAL_CENTER, COUNTRY_ZOOM);
                });
            }
        }

        function boot() {
            var nodes = document.querySelectorAll('[data-gps-map]:not([data-gps-map-ready="1"])');
            if (!nodes.length) { return; }
            ensureLeaflet(function () {
                nodes.forEach(function (el) {
                    try { initMap(el); } catch (e) { /* never break the page */ }
                });
            });
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', boot);
        } else {
            boot();
        }
        // Livewire SPA navigation swaps the body without firing DOMContentLoaded.
        document.addEventListener('livewire:navigated', boot);
    })();
</script>
@endpush
@endonce
