<div class="space-y-8 text-gray-200">
    {{-- Existing fixtures --}}
    <section>
        <h3 class="flex items-center gap-2 text-sm font-semibold text-gray-100">
            <i class="ph ph-bookmark-simple text-base text-gray-400"></i>
            Existing fixtures
            <span class="ml-2 text-xs font-normal text-gray-500">({{ $fixtures->count() }})</span>
        </h3>

        <ul class="mt-2 divide-y divide-gray-800 overflow-hidden rounded-md border border-gray-800">
            @forelse ($fixtures as $fx)
                <li class="flex items-start gap-3 p-3 text-sm" wire:key="fx-{{ $fx->id }}">
                    <span @class([
                        'mt-0.5 inline-flex shrink-0 rounded px-1.5 py-0.5 text-[10px] font-bold',
                        'bg-status-success/15 text-status-success' => $fx->response_status >= 200 && $fx->response_status < 300,
                        'bg-brand-primary/15 text-blue-300' => $fx->response_status >= 300 && $fx->response_status < 400,
                        'bg-status-warning/15 text-status-warning' => $fx->response_status >= 400 && $fx->response_status < 500,
                        'bg-status-danger/15 text-status-danger' => $fx->response_status >= 500,
                    ])>{{ $fx->response_status }}</span>

                    <div class="flex-1">
                        <p class="font-mono text-sm font-medium text-gray-100">{{ $fx->name }}</p>
                        @if ($fx->notes)
                            <p class="mt-0.5 text-xs text-gray-400">{{ $fx->notes }}</p>
                        @endif
                        @if ($fx->pinned_from_run_id)
                            <p class="mt-0.5 inline-flex items-center gap-1 text-[10px] text-gray-500">
                                <i class="ph ph-link text-xs"></i>
                                Pinned from run #{{ $fx->pinned_from_run_id }}
                            </p>
                        @endif
                        <details class="mt-2">
                            <summary class="inline-flex cursor-pointer items-center gap-1 text-xs text-brand-primary transition hover:text-brand-primary">
                                <i class="ph ph-caret-right text-xs"></i>
                                Show body
                            </summary>
                            <pre class="scrollbar-thin mt-2 max-h-72 overflow-auto rounded-md border border-gray-800 bg-gray-950 p-3 text-[11px] text-gray-100">{{ json_encode(json_decode($fx->response_body), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: $fx->response_body }}</pre>
                        </details>
                    </div>

                    <button
                        type="button"
                        wire:click="delete({{ $fx->id }})"
                        wire:confirm="Delete fixture '{{ $fx->name }}'?"
                        class="inline-flex items-center gap-1 rounded p-1 text-gray-500 transition hover:bg-status-danger/10 hover:text-status-danger"
                        aria-label="Delete fixture"
                    >
                        <i class="ph ph-trash text-sm"></i>
                    </button>
                </li>
            @empty
                <li class="flex flex-col items-center justify-center py-10 text-center">
                    <i class="ph ph-bookmark-simple text-3xl text-gray-700"></i>
                    <p class="mt-2 text-sm text-gray-400">No fixtures pinned yet.</p>
                    <p class="mt-1 text-xs text-gray-500">
                        Add one below or save a successful run from the Try It tab.
                    </p>
                </li>
            @endforelse
        </ul>
    </section>

    {{-- Add fixture --}}
    <section>
        <h3 class="flex items-center gap-2 text-sm font-semibold text-gray-100">
            <i class="ph ph-plus-circle text-base text-gray-400"></i>
            Add fixture
        </h3>

        <div class="mt-2 grid gap-3 sm:grid-cols-[1fr_140px]">
            <div>
                <label class="text-[10px] uppercase tracking-wider text-gray-500">Name</label>
                <input
                    type="text"
                    wire:model="newName"
                    placeholder="e.g. lapsed_membership"
                    class="mt-1 w-full rounded-md border border-gray-800 bg-gray-950 px-2 py-1.5 font-mono text-sm text-gray-100 placeholder-gray-600 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                />
                @error('newName') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="text-[10px] uppercase tracking-wider text-gray-500">Status code</label>
                <input
                    type="number"
                    wire:model="newStatus"
                    min="100"
                    max="599"
                    class="mt-1 w-full rounded-md border border-gray-800 bg-gray-950 px-2 py-1.5 font-mono text-sm text-gray-100 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                />
                @error('newStatus') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="mt-3">
            <label class="text-[10px] uppercase tracking-wider text-gray-500">Response body (JSON)</label>
            <textarea
                wire:model="newBody"
                rows="6"
                placeholder='{"data":[]}'
                class="mt-1 w-full rounded-md border border-gray-800 bg-gray-950 p-3 font-mono text-xs text-gray-100 placeholder-gray-600 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
            ></textarea>
            @error('newBody') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
        </div>

        <div class="mt-3">
            <label class="text-[10px] uppercase tracking-wider text-gray-500">Notes (optional)</label>
            <input
                type="text"
                wire:model="newNotes"
                placeholder="e.g. returned when membership has lapsed"
                class="mt-1 w-full rounded-md border border-gray-800 bg-gray-950 px-2 py-1.5 text-sm text-gray-100 placeholder-gray-600 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
            />
        </div>

        <button
            type="button"
            wire:click="create"
            class="mt-3 inline-flex items-center gap-1.5 rounded-md bg-brand-primary px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-brand-primary"
        >
            <i class="ph ph-floppy-disk text-sm"></i>
            Save fixture
        </button>
    </section>
</div>
