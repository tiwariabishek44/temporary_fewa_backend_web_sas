@php
    // 2026-05-15: lineup trimmed to 4 after early designs felt off.
    // status_stripe / timeline_strip / compact_inline removed; new
    // designs for progress_bar / stat_tiles / premium_dark with three
    // distinct visual languages (editorial, brutalist, glass).
    $variants = [
        ['key' => 'progress_bar',    'label' => 'Editorial',    'tagline' => 'Huge thin display number, hairline rule, status dot (default)'],
        ['key' => 'stat_tiles',      'label' => 'Brutalist',    'tagline' => 'Mono numerals, black rules, full-bleed CAPS bar + button'],
        ['key' => 'premium_dark',    'label' => 'Glass',        'tagline' => 'Navy gradient + radial gold glow, serif name, thin hairlines'],
        ['key' => 'document_style',  'label' => 'Certificate',  'tagline' => 'Cream paper, serif type, hexagonal stamp accent'],
    ];
@endphp

@foreach ($variants as $variant)
    <label
        @class([
            'cursor-pointer rounded-lg border p-3 transition',
            'border-brand-primary ring-2 ring-brand-primary/40 bg-gray-900' => $selected === $variant['key'],
            'border-gray-800 bg-gray-900 hover:border-gray-600' => $selected !== $variant['key'],
        ])
    >
        <input
            type="radio"
            wire:model.live="renewalCardVariant"
            value="{{ $variant['key'] }}"
            class="sr-only"
        >
        <div class="aspect-[16/10] overflow-hidden rounded bg-gray-950">
            @include('livewire.superadmin.tenants._mobile_ui_preview_svg_' . $variant['key'])
        </div>
        <div class="mt-2">
            <div class="text-sm font-semibold text-white">{{ $variant['label'] }}</div>
            <div class="text-xs text-gray-400">{{ $variant['tagline'] }}</div>
        </div>
    </label>
@endforeach
