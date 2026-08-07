@props(['placeholder' => null])
{{-- Mobile search pill. `class` (layout, e.g. mb-3) lands on the wrapper label;
     wire:model / other attributes are forwarded to the <input>:
     <x-admin.mobile.search wire:model.live.debounce.300ms="search" class="mb-3" :placeholder="__('Search')" /> --}}
<label class="am-search {{ $attributes->get('class') }}">
    <i aria-hidden="true" class="ph ph-magnifying-glass text-[18px]"></i>
    <input type="search" placeholder="{{ $placeholder ?? __('Search') }}" {{ $attributes->except('class') }}>
</label>
