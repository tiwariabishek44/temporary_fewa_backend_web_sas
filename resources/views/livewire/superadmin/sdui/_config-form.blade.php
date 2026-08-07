{{--
    Schema-driven widget config.

    Every input here is generated from the manifest, and the manifest is generated
    from the app. Nothing is hand-listed. Fields whose `filled_by` is not `admin`
    never reach this partial — `content_rail.items` comes from the composer,
    `membership_card.member_name` from the authenticated member. Both are
    `required: true`, and asking a human to type them is exactly the bug that kept
    this a raw JSON textarea.

    Expects: $i (section index), $schema (adminSchema for the widget), $iconIds.
--}}

@php
    $base = "sections.$i.config";
@endphp

@if (empty($schema))
    <p class="text-xs text-gray-600">
        This widget has no settings. The app owns its content — a layout just places it.
    </p>
@endif

@foreach ($schema as $field)
    @php
        $name = $field['name'];
        $type = $field['type'];
        $path = "$base.$name";
        $required = $field['required'] ?? false;
    @endphp

    <div class="mb-3">
        <label class="mb-1 block text-xs font-medium text-gray-400" for="{{ $path }}">
            {{ $name }}@if ($required)<span class="text-red-400"> *</span>@endif
        </label>

        @if (!empty($field['description']))
            <p class="mb-1 text-xs text-gray-600">{{ $field['description'] }}</p>
        @endif

        @switch($type)
            {{-- enum → a select. `source` on the feed widgets is the one that matters:
                 the composer reads it, and the rail self-hides when it is absent. --}}
            @case('enum')
                <select id="{{ $path }}" wire:model="{{ $path }}"
                    class="w-full rounded border border-gray-700 bg-gray-950 px-2 py-1.5 text-sm text-white">
                    <option value="">— choose —</option>
                    @foreach ($field['values'] ?? [] as $value)
                        <option value="{{ $value }}">{{ $value }}</option>
                    @endforeach
                </select>
                @break

            @case('int')
            @case('double')
                <input id="{{ $path }}" type="number" wire:model="{{ $path }}"
                    placeholder="{{ $field['default'] ?? '' }}"
                    class="w-full rounded border border-gray-700 bg-gray-950 px-2 py-1.5 text-sm text-white" />
                @break

            @case('bool')
                <label class="flex items-center gap-2 text-sm text-gray-300">
                    <input type="checkbox" wire:model="{{ $path }}" />
                    {{ $name }}
                </label>
                @break

            @case('hex_color')
                <div class="flex items-center gap-2">
                    <input type="color" wire:model="{{ $path }}"
                        class="h-8 w-10 rounded border border-gray-700 bg-gray-950" />
                    <input id="{{ $path }}" type="text" wire:model="{{ $path }}"
                        placeholder="{{ $field['default'] ?? '#RRGGBB' }}"
                        class="flex-1 rounded border border-gray-700 bg-gray-950 px-2 py-1.5 font-mono text-sm text-white" />
                </div>
                @break

            {{-- Icons are app-owned. Offer exactly the ids the app can render. --}}
            @case('icon_id')
                <select id="{{ $path }}" wire:model="{{ $path }}"
                    class="w-full rounded border border-gray-700 bg-gray-950 px-2 py-1.5 text-sm text-white">
                    <option value="">— none —</option>
                    @foreach ($iconIds as $icon)
                        <option value="{{ $icon }}">{{ $icon }}</option>
                    @endforeach
                </select>
                @break

            @case('action')
                @include('livewire.superadmin.sdui._action-field', ['path' => $path])
                @break

            @case('image_url')
                <input id="{{ $path }}" type="url" wire:model="{{ $path }}" placeholder="https://…"
                    class="w-full rounded border border-gray-700 bg-gray-950 px-2 py-1.5 text-sm text-white" />
                @break

            {{-- list<object> → a repeater. This is what made hand-typed JSON
                 unavoidable before: shortcuts.tiles and marquee.items are nested. --}}
            @case('list')
                @php $rows = data_get($this->sections, "$i.config.$name", []); @endphp

                <div class="space-y-2 rounded border border-gray-800 bg-gray-950/60 p-2">
                    @forelse ($rows as $r => $row)
                        <div class="rounded border border-gray-800 bg-gray-900 p-2">
                            <div class="mb-1 flex items-center justify-between">
                                <span class="text-xs text-gray-500">#{{ $r + 1 }}</span>
                                <div class="flex gap-1">
                                    <button type="button" wire:click="moveListItem({{ $i }}, '{{ $name }}', {{ $r }}, -1)"
                                        class="rounded border border-gray-700 px-1.5 text-xs text-gray-400 hover:text-white">↑</button>
                                    <button type="button" wire:click="moveListItem({{ $i }}, '{{ $name }}', {{ $r }}, 1)"
                                        class="rounded border border-gray-700 px-1.5 text-xs text-gray-400 hover:text-white">↓</button>
                                    <button type="button" wire:click="removeListItem({{ $i }}, '{{ $name }}', {{ $r }})"
                                        class="rounded border border-gray-700 px-1.5 text-xs text-gray-400 hover:border-red-800 hover:text-red-300">✕</button>
                                </div>
                            </div>

                            @foreach ($field['item']['fields'] ?? [] as $sub)
                                @php $subPath = "$base.$name.$r.{$sub['name']}"; @endphp
                                <label class="mb-0.5 block text-xs text-gray-500">
                                    {{ $sub['name'] }}@if ($sub['required'] ?? false)<span class="text-red-400"> *</span>@endif
                                </label>

                                @if ($sub['type'] === 'icon_id')
                                    <select wire:model="{{ $subPath }}"
                                        class="mb-2 w-full rounded border border-gray-700 bg-gray-950 px-2 py-1 text-xs text-white">
                                        <option value="">— none —</option>
                                        @foreach ($iconIds as $icon)
                                            <option value="{{ $icon }}">{{ $icon }}</option>
                                        @endforeach
                                    </select>
                                @elseif ($sub['type'] === 'action')
                                    <div class="mb-2">
                                        @include('livewire.superadmin.sdui._action-field', ['path' => $subPath])
                                    </div>
                                @elseif ($sub['type'] === 'hex_color')
                                    <input type="text" wire:model="{{ $subPath }}" placeholder="#RRGGBB"
                                        class="mb-2 w-full rounded border border-gray-700 bg-gray-950 px-2 py-1 font-mono text-xs text-white" />
                                @else
                                    <input type="text" wire:model="{{ $subPath }}"
                                        class="mb-2 w-full rounded border border-gray-700 bg-gray-950 px-2 py-1 text-xs text-white" />
                                @endif
                            @endforeach
                        </div>
                    @empty
                        <p class="px-1 py-2 text-xs text-gray-600">No rows yet.</p>
                    @endforelse

                    <button type="button" wire:click="addListItem({{ $i }}, '{{ $name }}')"
                        class="w-full rounded border border-dashed border-gray-700 px-2 py-1.5 text-xs text-gray-400 hover:text-white">
                        + Add {{ Str::singular($name) }}
                    </button>
                </div>
                @break

            @default
                <input id="{{ $path }}" type="text" wire:model="{{ $path }}"
                    placeholder="{{ $field['default'] ?? '' }}"
                    class="w-full rounded border border-gray-700 bg-gray-950 px-2 py-1.5 text-sm text-white" />
        @endswitch
    </div>
@endforeach
