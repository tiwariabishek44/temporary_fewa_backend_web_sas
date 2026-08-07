<div class="space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-semibold text-white">Seed Templates</h1>
            <p class="text-sm text-gray-400">Pick which seeders run when a new tenant is provisioned. The default template is used when none is selected.</p>
        </div>
        <a href="{{ route('superadmin.templates.create') }}"
            class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-medium text-white transition hover:bg-brand-primary">
            <i class="ph ph-plus text-base"></i> New template
        </a>
    </div>

    @if (session()->has('message'))
        <div class="rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-3 text-sm text-status-success">
            {{ session('message') }}
        </div>
    @endif
    @if (session()->has('error'))
        <div class="rounded-lg border border-red-800 bg-red-900/30 px-4 py-3 text-sm text-status-danger">
            {{ session('error') }}
        </div>
    @endif

    <div class="rounded-lg border border-gray-800 bg-gray-900 p-3">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search by name…"
            class="w-full rounded border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-100 focus:border-brand-primary focus:outline-none" />
    </div>

    <div class="overflow-x-auto rounded-lg border border-gray-800 bg-gray-900">
        <table class="min-w-full divide-y divide-gray-800 text-sm">
            <thead class="bg-gray-950 text-xs uppercase tracking-wide text-gray-400">
                <tr>
                    <th class="px-4 py-2 text-left">Name</th>
                    <th class="px-4 py-2 text-left">Description</th>
                    <th class="px-4 py-2 text-left">Seeders</th>
                    <th class="px-4 py-2 text-left">Default</th>
                    <th class="px-4 py-2 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-800 text-gray-300">
                @forelse ($templates as $template)
                    <tr>
                        <td class="px-4 py-2">
                            <a href="{{ route('superadmin.templates.edit', $template) }}" class="font-medium text-white hover:text-brand-primary">{{ $template->name }}</a>
                        </td>
                        <td class="px-4 py-2 text-xs text-gray-400">{{ $template->description ?? '—' }}</td>
                        <td class="px-4 py-2 text-xs text-gray-400">{{ count($template->seeders()) }} seeder(s)</td>
                        <td class="px-4 py-2">
                            @if ($template->is_default)
                                <span class="inline-flex items-center rounded-full border border-status-success bg-emerald-900/40 px-2 py-0.5 text-xs text-status-success">Default</span>
                            @else
                                <button wire:click="makeDefault({{ $template->id }})" class="text-xs text-brand-primary hover:text-brand-primary">Make default</button>
                            @endif
                        </td>
                        <td class="px-4 py-2 text-right">
                            <a href="{{ route('superadmin.templates.edit', $template) }}" class="text-xs text-gray-400 hover:text-white">Edit</a>
                            <button wire:click="delete({{ $template->id }})" wire:confirm="Delete template '{{ $template->name }}'?"
                                class="ml-3 text-xs text-status-danger hover:text-status-danger">Delete</button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-6 text-center text-xs text-gray-500">No templates yet. The platform falls back to a built-in seeder list.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $templates->links() }}</div>
</div>
