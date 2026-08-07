@php
    $rulesArr = $node['_rules'] ?? [];
    $children = $node['_children'] ?? [];
    $required = in_array('required', $rulesArr, true);
    $typeRule = collect($rulesArr)->first(fn ($r) => in_array($r, ['string', 'integer', 'numeric', 'boolean', 'array', 'date', 'email', 'url', 'uuid', 'file', 'image'], true));
    $type = $name === '*' ? 'item' : ($typeRule ?: (empty($children) ? '—' : 'object'));
    $displayName = $name === '*' ? '[]' : $name;
    $isArrayParent = isset($children['*']);
    $otherRules = array_values(array_diff($rulesArr, ['required', $typeRule]));
@endphp

<div @class([
        'border-l pl-3',
        'border-status-danger/60' => $required,
        'border-gray-800' => ! $required,
    ])
     style="margin-left: {{ $level * 12 }}px">
    <div class="flex flex-wrap items-baseline gap-2 py-1.5">
        <code class="font-mono text-sm text-gray-100">{{ $displayName }}{{ $isArrayParent && $name !== '*' ? '[]' : '' }}</code>
        <span class="rounded bg-gray-800 px-1.5 py-0.5 font-mono text-[10px] text-gray-300">{{ $type }}</span>
        @if ($required)
            <span class="rounded bg-status-danger/15 px-1.5 py-0.5 text-[10px] font-semibold text-status-danger">required</span>
        @endif
        @foreach ($otherRules as $r)
            @if ($r)
                <span class="rounded bg-gray-800/60 px-1.5 py-0.5 font-mono text-[10px] text-gray-400">{{ $r }}</span>
            @endif
        @endforeach
    </div>
</div>

@foreach ($children as $childName => $childNode)
    @include('livewire.superadmin.system.apis._schema-node', [
        'name' => $childName,
        'node' => $childNode,
        'level' => $level + 1,
    ])
@endforeach
