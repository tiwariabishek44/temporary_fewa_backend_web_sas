@props([
    'id',
    'data' => ['labels' => [], 'series' => [], 'colors' => []],
    'height' => 280,
    'ariaLabel' => null,
])

@php
    $chartId = (string) $id;
    $domId = 'chart-donut-' . preg_replace('/[^A-Za-z0-9_-]/', '-', $chartId);
    $labels = $data['labels'] ?? [];
    $series = $data['series'] ?? [];
    $colors = $data['colors'] ?? [];
    $label = $ariaLabel ?? __('Breakdown by category');

    $total = 0;
    foreach ($series as $value) {
        $total += is_numeric($value) ? (float) $value : 0;
    }
@endphp

{{-- wire:ignore.self protects the ApexCharts SVG from Livewire's morphdom.
     The inner table is the screen-reader / no-JS fallback. --}}
<div
    wire:ignore.self
    {{ $attributes->merge(['class' => 'w-full']) }}
    data-chart="donut"
    data-chart-id="{{ $domId }}"
>
    <div
        id="{{ $domId }}"
        role="img"
        aria-label="{{ $label }}"
        style="min-height: {{ (int) $height }}px;"
        class="w-full"
    ></div>

    <table class="sr-only" aria-label="{{ $label }}">
        <caption class="sr-only">{{ $label }}</caption>
        <thead>
            <tr>
                <th scope="col">{{ __('Category') }}</th>
                <th scope="col">{{ __('Amount') }}</th>
                <th scope="col">{{ __('Share') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($labels as $index => $name)
                @php
                    $value = $series[$index] ?? 0;
                    $share = $total > 0 ? round(((float) $value / $total) * 100, 1) : 0;
                @endphp
                <tr>
                    <th scope="row">{{ $name }}</th>
                    <td>{{ $value }}</td>
                    <td>{{ $share }}%</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @once
        @php
            $manifestPath = public_path('build/manifest.json');
            $hasChartChunk = false;
            if (is_file($manifestPath)) {
                $manifestJson = @json_decode(@file_get_contents($manifestPath), true);
                $hasChartChunk = is_array($manifestJson)
                    && array_key_exists('resources/js/accounting-charts.js', $manifestJson);
            }
        @endphp
        @if ($hasChartChunk)
            @vite('resources/js/accounting-charts.js')
        @endif
    @endonce

    <script>
        (function () {
            var chartId = @js($domId);
            var chartData = @js([
                'labels' => array_values($labels ?? []),
                'series' => array_values($series ?? []),
                'colors' => array_values($colors ?? []),
            ]);
            var chartHeight = @js((int) $height);

            function renderChart() {
                if (!window.AccountingCharts || typeof window.AccountingCharts.mountDonut !== 'function') {
                    return false;
                }
                var el = document.getElementById(chartId);
                if (!el) {
                    return false;
                }
                window.AccountingCharts.mountDonut(chartId, chartData, { height: chartHeight });
                return true;
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', renderChart, { once: true });
            } else {
                if (!renderChart()) {
                    window.requestAnimationFrame(renderChart);
                }
            }

            document.addEventListener('livewire:morph.added', function (event) {
                var el = event && event.detail && event.detail.el;
                if (!el) {
                    return;
                }
                if (el.id === chartId || (el.querySelector && el.querySelector('#' + chartId))) {
                    renderChart();
                }
            });
        })();
    </script>
</div>
