<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-white">Testimonials</h1>
        <p class="mt-1 text-sm text-gray-400">Quotes shown on the home page and within marketing sections.</p>
    </div>

    @if (session()->has('message'))
        <div class="rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-3 text-sm text-status-success">
            {{ session('message') }}
        </div>
    @endif

    <form wire:submit="save" class="rounded-lg border border-gray-800 bg-gray-900 p-6 space-y-4">
        <h2 class="text-lg font-semibold text-white">{{ $editingId ? 'Edit testimonial' : 'Add testimonial' }}</h2>
        <div class="grid gap-4 md:grid-cols-2">
            <div class="space-y-1">
                <label class="text-sm font-medium text-gray-300">Name *</label>
                <input type="text" wire:model="name"
                    class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200">
                @error('name') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            <div class="space-y-1">
                <label class="text-sm font-medium text-gray-300">Organization</label>
                <input type="text" wire:model="organization"
                    class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200">
            </div>
            <div class="space-y-1">
                <label class="text-sm font-medium text-gray-300">Role</label>
                <input type="text" wire:model="role"
                    class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200">
            </div>
            <div class="space-y-1">
                <label class="text-sm font-medium text-gray-300">Sort order</label>
                <input type="number" min="0" wire:model="sort_order"
                    class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200">
            </div>
            <div class="space-y-1 md:col-span-2">
                <label class="text-sm font-medium text-gray-300">Quote *</label>
                <textarea wire:model="quote" rows="3"
                    class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200"></textarea>
                @error('quote') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            <label class="flex items-center gap-3 rounded-lg border border-gray-700 bg-gray-800/50 p-3 cursor-pointer">
                <input type="checkbox" wire:model="is_active" class="h-4 w-4 rounded border-gray-600 bg-gray-700 text-brand-primary focus:ring-brand-primary">
                <span class="text-sm text-gray-200">Active</span>
            </label>
        </div>
        <div class="flex justify-end gap-3">
            @if($editingId)
                <button type="button" wire:click="cancelEdit"
                    class="rounded-lg border border-gray-700 px-4 py-2 text-sm font-medium text-gray-300 hover:bg-gray-800">
                    Cancel
                </button>
            @endif
            <button type="submit"
                class="rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary">
                {{ $editingId ? 'Update' : 'Add' }}
            </button>
        </div>
    </form>

    <div class="overflow-hidden rounded-lg border border-gray-800 bg-gray-900">
        <table class="w-full text-left text-sm">
            <thead class="bg-gray-800/50 text-xs uppercase tracking-wider text-gray-400">
                <tr>
                    <th class="px-4 py-3">Order</th>
                    <th class="px-4 py-3">Name</th>
                    <th class="px-4 py-3">Quote</th>
                    <th class="px-4 py-3">Active</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-800">
                @forelse($testimonials as $t)
                    <tr class="text-gray-300">
                        <td class="px-4 py-3">{{ $t->sort_order }}</td>
                        <td class="px-4 py-3 text-white">
                            <div class="font-medium">{{ $t->name }}</div>
                            @if($t->organization)<div class="text-xs text-gray-500">{{ $t->organization }}</div>@endif
                        </td>
                        <td class="px-4 py-3 text-gray-400">{{ \Illuminate\Support\Str::limit($t->quote, 100) }}</td>
                        <td class="px-4 py-3">
                            <button wire:click="toggle({{ $t->id }})" class="rounded px-2 py-1 text-xs {{ $t->is_active ? 'bg-emerald-900/40 text-status-success' : 'bg-gray-700 text-gray-400' }}">
                                {{ $t->is_active ? 'Active' : 'Hidden' }}
                            </button>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <button wire:click="startEdit({{ $t->id }})" class="text-brand-primary hover:text-brand-primary">Edit</button>
                            <button wire:click="delete({{ $t->id }})" wire:confirm="Delete?" class="ml-3 text-status-danger hover:text-status-danger">Delete</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-12 text-center text-gray-500">No testimonials yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
