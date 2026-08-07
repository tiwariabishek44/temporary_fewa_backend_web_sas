@props(['model' => 'icon', 'icons' => [], 'selected' => null])

<div>
    <span class="text-xs font-medium uppercase tracking-wide text-gray-500">Icon</span>
    <div class="mt-2 flex flex-wrap gap-2">
        @foreach ($icons as $name)
            <button type="button"
                wire:click="$set('{{ $model }}', '{{ $name }}')"
                @class([
                    'flex h-10 w-10 items-center justify-center rounded-md border text-lg transition',
                    'border-brand-primary bg-indigo-900/40 text-indigo-200' => $selected === $name,
                    'border-gray-700 bg-gray-950 text-gray-400 hover:border-brand-primary hover:text-brand-primary' => $selected !== $name,
                ])
                title="{{ $name }}">
                <i class="ph ph-{{ $name }}"></i>
            </button>
        @endforeach
    </div>
    @if ($selected)
        <p class="mt-2 text-xs text-gray-500">
            Selected: <code class="font-mono text-gray-400">{{ $selected }}</code>
        </p>
    @endif
</div>
