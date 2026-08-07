@props([
    'id',
    'data' => ['categories' => [], 'income' => [], 'expense' => []],
    'height' => 280,
    'ariaLabel' => null,
])

@php
    $chartId = (string) $id;
    $domId = 'chart-line-' . preg_replace('/[^A-Za-z0-9_-]/', '-', $chartId);
    $categories = $data['categories'] ?? [];
    $income = $data['income'] ?? [];
    $expense = $data['expense'] ?? [];
    $label = $ariaLabel ?? __('Income vs expense over time');
@endphp

{{-- Outer wire:ignore.self prevents Livewire morphdom from clobbering the
     ApexCharts SVG when the parent component re-renders. The inner table is
     the screen-reader / no-JS fallback (see feedback_vite_lazy_assets_brittle.md). --}}
<div
    wire:ignore.self
    {{ $attributes->merge(['class' => 'w-full']) }}
    data-chart="line"
    data-chart-id="{{ $domId }}"
>
    <div
        id="{{ $domId }}"
        role="img"
        aria-label="{{ $label }}"
        style="min-height: {{ (int) $height }}px;"
        class="w-full"
    ></div>

    {{-- Accessible data table — hidden visually when the chart renders, but
         remains in the DOM for screen readers and no-JS users. --}}
    <table class="sr-only" aria-label="{{ $label }}">
        <caption class="sr-only">{{ $label }}</caption>
        <thead>
            <tr>
                <th scope="col">{{ __('Period') }}</th>
                <th scope="col">{{ __('Income') }}</th>
                <th scope="col">{{ __('Expense') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($categories as $index => $period)
                <tr>
                    <th scope="row">{{ $period }}</th>
                    <td>{{ $income[$index] ?? 0 }}</td>
                    <td>{{ $expense[$index] ?? 0 }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @once
        {{-- Vite chunk is wired only when the entry is built. In tests
             (or before npm build) we silently skip — chart falls back to
             the accessible <table> below. --}}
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
                'categories' => array_values($categories ?? []),
                'income' => array_values($income ?? []),
                'expense' => array_values($expense ?? []),
            ]);
            var chartHeight = @js((int) $height);

            function renderChart() {
                if (!window.AccountingCharts || typeof window.AccountingCharts.mountLine !== 'function') {
                    return false;
                }
                var el = document.getElementById(chartId);
                if (!el) {
                    return false;
                }
                window.AccountingCharts.mountLine(chartId, chartData, { height: chartHeight });
                return true;
            }

            // Initial mount — try immediately, then on DOMContentLoaded, then
            // schedule a microtask retry in case the Vite chunk is still
            // streaming when the inline script runs.
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', renderChart, { once: true });
            } else {
                if (!renderChart()) {
                    window.requestAnimationFrame(renderChart);
                }
            }

            // Re-mount when Livewire morphs nodes back in. `livewire:morph.added`
            // fires per added node — only react when our specific chart node
            // re-appears (otherwise every Livewire update re-paints every chart).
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
