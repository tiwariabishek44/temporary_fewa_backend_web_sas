<div class="space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('superadmin.marketing.pages.index') }}"
            class="rounded-lg p-2 text-gray-400 hover:bg-gray-800 hover:text-white">
            <i class="ph ph-arrow-left text-lg"></i>
        </a>
        <div>
            <h1 class="text-2xl font-bold text-white">{{ $editing ? 'Edit Page' : 'Create Page' }}</h1>
            <p class="mt-1 text-sm text-gray-400">Bilingual content goes inside each section's JSON: <code class="rounded bg-gray-800 px-1.5 text-xs">{"key":{"en":"...","ne":"..."}}</code>.</p>
        </div>
    </div>

    @if (session()->has('message'))
        <div class="rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-3 text-sm text-status-success">
            {{ session('message') }}
        </div>
    @endif

    <form wire:submit="save" class="space-y-6">
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6 space-y-4">
            <h2 class="text-lg font-semibold text-white">Page metadata</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-1">
                    <label class="text-sm font-medium text-gray-300">Title *</label>
                    <input type="text" wire:model="title"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    @error('title') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-sm font-medium text-gray-300">Slug *</label>
                    <input type="text" wire:model="slug" {{ $is_system ? 'disabled' : '' }}
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary disabled:opacity-50">
                    @error('slug') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1 md:col-span-2">
                    <label class="text-sm font-medium text-gray-300">Meta title</label>
                    <input type="text" wire:model="meta_title"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200">
                </div>
                <div class="space-y-1 md:col-span-2">
                    <label class="text-sm font-medium text-gray-300">Meta description</label>
                    <textarea wire:model="meta_description" rows="2"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200"></textarea>
                </div>
                <div class="space-y-1">
                    <label class="text-sm font-medium text-gray-300">Sort order</label>
                    <input type="number" min="0" wire:model="sort_order"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200">
                </div>
                <label class="flex items-center gap-3 rounded-lg border border-gray-700 bg-gray-800/50 p-3 cursor-pointer">
                    <input type="checkbox" wire:model="is_published" class="h-4 w-4 rounded border-gray-600 bg-gray-700 text-brand-primary focus:ring-brand-primary">
                    <span class="text-sm text-gray-200">Published</span>
                </label>
            </div>
        </div>

        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-lg font-semibold text-white">Sections</h2>
                <div class="flex gap-2">
                    @foreach($sectionTypes as $type => $label)
                        <button type="button" wire:click="addSection('{{ $type }}')"
                            class="rounded-lg border border-gray-700 px-3 py-1.5 text-xs text-gray-300 hover:bg-gray-800">
                            + {{ $label }}
                        </button>
                    @endforeach
                </div>
            </div>

            @if(empty($sections))
                <p class="py-8 text-center text-sm text-gray-500">No sections yet. Add one above.</p>
            @endif

            <div class="space-y-4">
                @foreach($sections as $i => $section)
                    <div class="rounded-lg border border-gray-700 bg-gray-800/50 p-4 space-y-3">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2 text-sm">
                                <span class="rounded bg-indigo-900/40 px-2 py-0.5 text-xs text-brand-primary">{{ $sectionTypes[$section['type']] ?? $section['type'] }}</span>
                                <input type="number" min="0" wire:model="sections.{{ $i }}.sort_order"
                                    class="w-16 rounded border border-gray-700 bg-gray-900 px-2 py-1 text-xs text-gray-200">
                                <label class="flex items-center gap-1.5 text-xs text-gray-400">
                                    <input type="checkbox" wire:model="sections.{{ $i }}.is_visible" class="h-3 w-3">
                                    Visible
                                </label>
                            </div>
                            <button type="button" wire:click="removeSection({{ $i }})"
                                class="text-xs text-status-danger hover:text-status-danger">Remove</button>
                        </div>

                        <div class="grid gap-3 md:grid-cols-2">
                            <input type="text" wire:model="sections.{{ $i }}.title" placeholder="Title (admin-only)"
                                class="rounded border border-gray-700 bg-gray-900 px-2 py-1.5 text-sm text-gray-200">
                            <input type="text" wire:model="sections.{{ $i }}.subtitle" placeholder="Subtitle (admin-only)"
                                class="rounded border border-gray-700 bg-gray-900 px-2 py-1.5 text-sm text-gray-200">
                        </div>

                        <div>
                            <label class="text-xs text-gray-400">Content (JSON)</label>
                            <textarea wire:model="sections.{{ $i }}.content_json" rows="6"
                                class="w-full rounded border border-gray-700 bg-gray-950 px-2 py-1.5 font-mono text-xs text-gray-200"></textarea>
                            @error("sections.{$i}.content_json") <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="flex justify-end gap-3">
            <a href="{{ route('superadmin.marketing.pages.index') }}"
                class="rounded-lg border border-gray-700 px-4 py-2 text-sm font-medium text-gray-300 hover:bg-gray-800">
                Cancel
            </a>
            <button type="submit"
                class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-6 py-2 text-sm font-semibold text-white hover:bg-brand-primary">
                <i class="ph ph-floppy-disk text-base"></i>
                {{ $editing ? 'Update page' : 'Create page' }}
            </button>
        </div>
    </form>
</div>
