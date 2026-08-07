@props([
    'href' => null,
    'icon' => 'plus',     // phosphor icon name without the ph- prefix
    'label' => 'Add',
])
@php $tag = $href ? 'a' : 'button'; @endphp
<{{ $tag }} @if ($href) href="{{ $href }}" @else type="button" @endif
    {{ $attributes->merge(['class' => 'am-fab']) }} aria-label="{{ $label }}">
    <i aria-hidden="true" class="ph ph-{{ $icon }} text-[26px]"></i>
</{{ $tag }}>
