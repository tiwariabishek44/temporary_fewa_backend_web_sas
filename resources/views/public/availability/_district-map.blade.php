{{--
    Nepal district choropleth for the public Availability Networks page.
    Clones the shading algorithm from
    resources/views/livewire/admin/dashboard/nepal-district-map.blade.php:
    linear-interpolate pale rgb(226,232,240) -> deep rgb(30,64,175) by
    count/maxCount. $paths = config('nepal-districts'); $counts is keyed by
    the district's (uppercase) `code`.

    Each <path> carries data-district-code + data-count so the Task-4 JS can
    wire click-to-drill-down. The hover <style> below is INLINE in the body
    (not @push('head')) because the public layout flushes the head stack
    before the body renders — see CLAUDE.md "Common Gotchas".
--}}
@php
    $max = max(array_merge([0], array_values($counts)));
@endphp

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

<svg viewBox="50 80 750 420" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="xMidYMid meet" class="w-full" style="max-height:530px;">
    @foreach ($paths as $district)
        @php
            $code = $district['code'];
            $count = $counts[$code] ?? 0;

            if ($max > 0 && $count > 0) {
                $intensity = $count / $max;
                $r = (int) (226 - (226 - 30) * $intensity);
                $g = (int) (232 - (232 - 64) * $intensity);
                $b = (int) (240 - (240 - 175) * $intensity);
                $fill = "rgb($r, $g, $b)";
            } elseif ($max > 0) {
                $fill = '#e2e8f0';
            } else {
                $fill = '#93c5fd';
            }
        @endphp
        <path
            d="{{ $district['d'] }}"
            fill="{{ $fill }}"
            stroke="#ffffff"
            stroke-width="0.8"
            stroke-linejoin="round"
            class="district-path"
            data-district-code="{{ $code }}"
            data-count="{{ $count }}"
        ><title>{{ $district['name'] }}: {{ $count }}</title></path>
    @endforeach
</svg>
