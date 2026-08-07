{{--
    An action is `{type, target}`, and the manifest constrains both. `switch_tab`
    may only target a nav keyword the app can render; `route` takes a router path.
    Hand-typing this shape into a JSON textarea was how it worked before.

    Expects: $path (dot path to the action object), $actionTypes.
--}}
<div class="grid grid-cols-2 gap-1.5">
    <select wire:model="{{ $path }}.type"
        class="rounded border border-gray-700 bg-gray-950 px-2 py-1.5 text-xs text-white">
        <option value="">— no action —</option>
        @foreach ($actionTypes as $action)
            <option value="{{ $action['type'] }}">{{ $action['type'] }}</option>
        @endforeach
    </select>

    @php
        $switchTab = collect($actionTypes)->firstWhere('type', 'switch_tab');
        $targets = $switchTab['targets'] ?? [];
        $currentType = data_get($this, str_replace('.', '.', $path).'.type');
    @endphp

    @if ($currentType === 'switch_tab')
        <select wire:model="{{ $path }}.target"
            class="rounded border border-gray-700 bg-gray-950 px-2 py-1.5 text-xs text-white">
            <option value="">— tab —</option>
            @foreach ($targets as $target)
                <option value="{{ $target }}">{{ $target }}</option>
            @endforeach
        </select>
    @else
        <input type="text" wire:model="{{ $path }}.target" placeholder="/news/slug"
            class="rounded border border-gray-700 bg-gray-950 px-2 py-1.5 font-mono text-xs text-white" />
    @endif
</div>
