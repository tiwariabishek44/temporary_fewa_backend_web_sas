{{-- Grouped inset list container (mobile admin house style). Render rows inside,
     e.g. <x-admin.mobile.list-row> … </x-admin.mobile.list-row>. See app.css .am-list. --}}
<div {{ $attributes->merge(['class' => 'am-list']) }}>
    {{ $slot }}
</div>
