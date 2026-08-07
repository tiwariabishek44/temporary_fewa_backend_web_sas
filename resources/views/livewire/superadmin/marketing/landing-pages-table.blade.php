<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-white">Marketing Pages</h1>
            <p class="mt-1 text-sm text-gray-400">CMS-managed pages on the public marketing site.</p>
        </div>
        <div class="flex gap-2">
            <button wire:click="ensureSystemPages"
                class="inline-flex items-center gap-2 rounded-lg border border-gray-700 px-4 py-2 text-sm font-medium text-gray-300 hover:bg-gray-800">
                <i class="ph ph-arrows-clockwise text-base"></i>
                Ensure system pages
            </button>
            <a href="{{ route('superadmin.marketing.pages.create') }}"
                class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary">
                <i class="ph ph-plus text-base"></i>
                Create page
            </a>
        </div>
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

    <div class="overflow-hidden rounded-lg border border-gray-800 bg-gray-900">
        <table class="w-full text-left text-sm">
            <thead class="bg-gray-800/50 text-xs uppercase tracking-wider text-gray-400">
                <tr>
                    <th class="px-4 py-3">Title</th>
                    <th class="px-4 py-3">Slug</th>
                    <th class="px-4 py-3">Sections</th>
                    <th class="px-4 py-3">System</th>
                    <th class="px-4 py-3">Published</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-800">
                @forelse($pages as $page)
                    <tr class="text-gray-300">
                        <td class="px-4 py-3 font-medium text-white">{{ $page->title }}</td>
                        <td class="px-4 py-3 font-mono text-xs">{{ $page->slug }}</td>
                        <td class="px-4 py-3">{{ $page->sections()->count() }}</td>
                        <td class="px-4 py-3">
                            @if($page->is_system)
                                <span class="rounded bg-blue-900/40 px-2 py-0.5 text-xs text-blue-300">system</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <button wire:click="togglePublished({{ $page->id }})"
                                class="rounded px-2 py-1 text-xs {{ $page->is_published ? 'bg-emerald-900/40 text-status-success' : 'bg-gray-700 text-gray-400' }}">
                                {{ $page->is_published ? 'Published' : 'Draft' }}
                            </button>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('superadmin.marketing.pages.edit', $page->id) }}"
                                class="text-brand-primary hover:text-brand-primary">Edit</a>
                            @if(! $page->is_system)
                                <button wire:click="delete({{ $page->id }})"
                                    wire:confirm="Delete '{{ $page->title }}'?"
                                    class="ml-3 text-status-danger hover:text-status-danger">Delete</button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-12 text-center text-gray-500">No pages yet. Click "Ensure system pages" to seed about/contact/terms/privacy.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
