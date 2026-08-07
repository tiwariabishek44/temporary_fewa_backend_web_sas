@props([
    'message' => 'Loading...',
    'show' => false,
])

<div x-data="{ show: @js($show) }" x-show="show" x-cloak
    class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm"
    x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0"
    x-transition:enter-end="opacity-100" x-transition:leave="transition ease-in duration-200"
    x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
    {{ $attributes }}>
    <div class="bg-white rounded-lg shadow-xl p-8 max-w-sm mx-4 animate-scale-in">
        <x-loading.spinner size="lg" color="primary" :text="$message" />
    </div>
</div>
