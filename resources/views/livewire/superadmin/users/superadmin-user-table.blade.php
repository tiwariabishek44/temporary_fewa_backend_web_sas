<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-white">Superadmin Users</h1>
            <p class="mt-1 text-sm text-gray-400">Manage platform administrator accounts</p>
        </div>
        <a href="{{ route('superadmin.users.create') }}"
            class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            <i class="ph ph-plus text-base"></i>
            Create User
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

    <div class="rounded-lg border border-gray-800 bg-gray-900">
        <div class="px-4 py-3">
            <input type="search" wire:model.live.debounce.300ms="search"
                placeholder="Search by name or email..."
                class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary md:w-72">
        </div>

        <div class="overflow-x-auto border-t border-gray-800">
            <table class="min-w-full divide-y divide-gray-800 text-sm">
                <thead class="bg-gray-800/50 text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">Name</th>
                        <th class="px-4 py-3 text-left">Email</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Last Login</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-800/50">
                    @forelse ($users as $user)
                        <tr class="transition hover:bg-gray-800/30">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-brand-primary/20 text-xs font-medium text-brand-primary">
                                        {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
                                    </span>
                                    <span class="font-medium text-white">{{ $user->name }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-gray-300">{{ $user->email }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-xs font-medium {{ $user->is_active ? 'bg-emerald-900/40 text-status-success border-status-success' : 'bg-red-900/40 text-status-danger border-status-danger' }}">
                                    {{ $user->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-xs text-gray-500">
                                {{ $user->last_login_at ? $user->last_login_at->diffForHumans() : 'Never' }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex items-center justify-end gap-2">
                                    <a href="{{ route('superadmin.users.edit', $user) }}"
                                        class="rounded p-1 text-gray-400 transition hover:bg-gray-800 hover:text-white" title="Edit">
                                        <i class="ph ph-pencil-simple text-base"></i>
                                    </a>
                                    @if ($user->id !== auth('superadmin')->id())
                                        <button wire:click="toggleActive({{ $user->id }})"
                                            wire:confirm="{{ $user->is_active ? 'Deactivate' : 'Activate' }} '{{ $user->name }}'?"
                                            class="rounded p-1 text-gray-400 transition hover:bg-gray-800 hover:text-white"
                                            title="{{ $user->is_active ? 'Deactivate' : 'Activate' }}">
                                            <i class="ph ph-{{ $user->is_active ? 'lock' : 'lock-open' }} text-base"></i>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-12 text-center">
                                <i class="ph ph-users-three text-4xl text-gray-700"></i>
                                <p class="mt-2 text-sm text-gray-500">No users found</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($users->hasPages())
            <div class="border-t border-gray-800 px-4 py-3">
                {{ $users->links() }}
            </div>
        @endif
    </div>
</div>
