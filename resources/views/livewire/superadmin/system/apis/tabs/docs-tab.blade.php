@php
    $card = 'rounded-lg border border-gray-800 bg-gray-950/50';
    $cardHead = 'flex items-center justify-between border-b border-gray-800 px-4 py-2.5 text-sm font-semibold text-gray-100';
    $cardBody = 'px-4 py-3';
@endphp

<div class="space-y-4 text-gray-200">
    {{-- Endpoint title --}}
    <div class="flex flex-wrap items-center gap-3 px-1">
        <span @class([
            'rounded px-2 py-1 text-xs font-bold',
            'bg-brand-primary/15 text-blue-300' => $endpoint->method === 'GET',
            'bg-status-success/15 text-status-success' => $endpoint->method === 'POST',
            'bg-status-warning/15 text-status-warning' => in_array($endpoint->method, ['PUT', 'PATCH'], true),
            'bg-status-danger/15 text-status-danger' => $endpoint->method === 'DELETE',
            'bg-gray-700/40 text-gray-300' => ! in_array($endpoint->method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true),
        ])>{{ $endpoint->method }}</span>
        <code class="font-mono text-base text-gray-100">{{ $endpoint->uri }}</code>
        @if ($endpoint->auth_required)
            <span class="inline-flex items-center gap-1 rounded bg-brand-primary/15 px-2 py-0.5 text-[10px] font-semibold text-brand-primary">
                <i class="ph ph-lock-key text-[10px]"></i>
                Auth required
            </span>
        @else
            <span class="inline-flex items-center gap-1 rounded bg-status-success/15 px-2 py-0.5 text-[10px] font-semibold text-status-success">
                <i class="ph ph-lock-open text-[10px]"></i>
                Public
            </span>
        @endif
        @if ($endpoint->tag)
            <span class="rounded bg-gray-800 px-2 py-0.5 font-mono text-[10px] text-gray-400">{{ $endpoint->tag }}</span>
        @endif
    </div>

    {{-- Description --}}
    <details class="{{ $card }}" open>
        <summary class="{{ $cardHead }} cursor-pointer">
            <span class="flex items-center gap-2">
                <i class="ph ph-text-align-left text-base text-gray-400"></i>
                Description
            </span>
            <button type="button"
                    wire:click.stop="toggleEdit"
                    class="inline-flex items-center gap-1 rounded border border-gray-700 px-2 py-1 text-xs text-gray-300 transition hover:border-brand-primary hover:text-brand-primary">
                <i @class(['ph text-sm', 'ph-x' => $editing, 'ph-pencil-simple' => ! $editing])></i>
                {{ $editing ? 'Cancel' : 'Edit' }}
            </button>
        </summary>
        <div class="{{ $cardBody }}">
            @if ($editing)
                <textarea wire:model="draft"
                          rows="10"
                          class="w-full rounded-md border border-gray-800 bg-gray-950 p-3 font-mono text-sm text-gray-100 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                          placeholder="Markdown describing what this endpoint does..."></textarea>
                <div class="mt-2 flex items-center gap-2">
                    <button type="button"
                            wire:click="save"
                            class="inline-flex items-center gap-1.5 rounded-md bg-brand-primary px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-brand-primary">
                        <i class="ph ph-floppy-disk text-sm"></i>
                        Save
                    </button>
                    <span class="text-[10px] text-gray-500">Markdown supported</span>
                </div>
            @else
                <div class="prose prose-sm prose-invert max-w-3xl text-gray-300 prose-headings:text-gray-100 prose-headings:font-semibold prose-p:text-gray-300 prose-p:leading-relaxed prose-code:bg-gray-900 prose-code:text-gray-200 prose-code:rounded prose-code:px-1 prose-code:py-0.5 prose-code:font-mono prose-code:text-xs prose-code:before:hidden prose-code:after:hidden prose-pre:bg-gray-950 prose-pre:border prose-pre:border-gray-800 prose-a:text-brand-primary">
                    {!! \Illuminate\Support\Str::markdown($endpoint->description ?: '_No description yet. Click Edit to author one._', ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}
                </div>
            @endif
        </div>
    </details>

    {{-- Parameters --}}
    @if (! empty($endpoint->path_params))
        <details class="{{ $card }}" open>
            <summary class="{{ $cardHead }} cursor-pointer">
                <span class="flex items-center gap-2">
                    <i class="ph ph-link-simple text-base text-gray-400"></i>
                    Path parameters
                </span>
                <span class="text-[10px] text-gray-500">{{ count($endpoint->path_params) }}</span>
            </summary>
            <div class="{{ $cardBody }}">
                <div class="overflow-hidden rounded-md border border-gray-800">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-900/50 text-left text-[10px] uppercase tracking-wider text-gray-500">
                            <tr>
                                <th class="px-3 py-2">Name</th>
                                <th class="px-3 py-2">Type</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-800">
                            @foreach ($endpoint->path_params as $p)
                                <tr>
                                    <td class="px-3 py-2 font-mono text-gray-100">{{ $p['name'] ?? '' }}</td>
                                    <td class="px-3 py-2 text-gray-400">{{ $p['type'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </details>
    @endif

    {{-- Request body schema --}}
    @if (! empty($schemaTree))
        <details class="{{ $card }}" open>
            <summary class="{{ $cardHead }} cursor-pointer">
                <span class="flex items-center gap-2">
                    <i class="ph ph-brackets-curly text-base text-gray-400"></i>
                    Request body
                </span>
                <span class="text-[10px] text-gray-500">{{ count($schemaTree) }} top-level fields</span>
            </summary>
            <div class="{{ $cardBody }}">
                @foreach ($schemaTree as $name => $node)
                    @include('livewire.superadmin.system.apis._schema-node', [
                        'name' => $name,
                        'node' => $node,
                        'level' => 0,
                    ])
                @endforeach
            </div>
        </details>
    @endif

    {{-- Responses --}}
    @if ($fixturesByStatus->isNotEmpty())
        <section class="{{ $card }}">
            <div class="{{ $cardHead }}">
                <span class="flex items-center gap-2">
                    <i class="ph ph-arrow-bend-down-right text-base text-gray-400"></i>
                    Responses
                </span>
                <span class="text-[10px] text-gray-500">{{ $fixturesByStatus->count() }} status code{{ $fixturesByStatus->count() === 1 ? '' : 's' }}</span>
            </div>
            <div class="{{ $cardBody }} space-y-2">
                @foreach ($fixturesByStatus as $status => $fixtures)
                    @php($isSuccess = $status >= 200 && $status < 300)
                    <details @if ($isSuccess) open @endif class="overflow-hidden rounded-md border border-gray-800">
                        <summary class="flex cursor-pointer items-center gap-2 bg-gray-900/40 px-3 py-2 text-sm hover:bg-gray-900">
                            <span @class([
                                'rounded px-1.5 py-0.5 text-[10px] font-bold',
                                'bg-status-success/15 text-status-success' => $isSuccess,
                                'bg-brand-primary/15 text-blue-300' => $status >= 300 && $status < 400,
                                'bg-status-warning/15 text-status-warning' => $status >= 400 && $status < 500,
                                'bg-status-danger/15 text-status-danger' => $status >= 500,
                            ])>{{ $status }}</span>
                            <span class="font-mono text-xs text-gray-300">{{ $fixtures->first()->name }}</span>
                            @if ($fixtures->count() > 1)
                                <span class="text-[10px] text-gray-500">+{{ $fixtures->count() - 1 }} more</span>
                            @endif
                        </summary>
                        @foreach ($fixtures as $fx)
                            <div class="border-t border-gray-800">
                                <div class="flex items-center justify-between bg-gray-950 px-3 py-1.5 text-[10px] text-gray-500">
                                    <span class="font-mono">{{ $fx->name }}</span>
                                    <x-copy-button :text="$fx->response_body" label="Copy" variant="ghost" />
                                </div>
                                <pre class="scrollbar-thin max-h-96 overflow-auto bg-gray-950 p-3 text-xs text-gray-100"><code>{{ json_encode(json_decode($fx->response_body), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: $fx->response_body }}</code></pre>
                            </div>
                        @endforeach
                    </details>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Switch-to-Try-It footer --}}
    <div class="flex justify-end">
        <button type="button"
                wire:click="$parent.setTab('try')"
                class="inline-flex items-center gap-2 rounded-md border border-brand-primary bg-brand-primary/10 px-3 py-1.5 text-sm text-brand-primary transition hover:bg-brand-primary/20">
            <i class="ph ph-paper-plane-tilt"></i>
            Try it
        </button>
    </div>
</div>
