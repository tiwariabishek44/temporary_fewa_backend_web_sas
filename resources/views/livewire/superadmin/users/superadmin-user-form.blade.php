<div class="space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('superadmin.users.index') }}"
            class="rounded-lg p-2 text-gray-400 transition hover:bg-gray-800 hover:text-white">
            <i class="ph ph-arrow-left text-lg"></i>
        </a>
        <div>
            <h1 class="text-2xl font-bold text-white">{{ $editing ? 'Edit User' : 'Create User' }}</h1>
            <p class="mt-1 text-sm text-gray-400">
                {{ $editing ? "Update account for {$name}" : 'Create a new superadmin account' }}
            </p>
        </div>
    </div>

    <form wire:submit="save" class="space-y-6">
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h2 class="mb-4 text-lg font-semibold text-white">Account Details</h2>

            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-1">
                    <label for="name" class="text-sm font-medium text-gray-300">Full Name *</label>
                    <input type="text" id="name" wire:model="name"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                        placeholder="John Doe">
                    @error('name') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-1">
                    <label for="email" class="text-sm font-medium text-gray-300">Email *</label>
                    <input type="email" id="email" wire:model="email"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                        placeholder="admin@fewaoms.com">
                    @error('email') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-1">
                    <label for="password" class="text-sm font-medium text-gray-300">
                        Password {{ $editing ? '(leave blank to keep current)' : '*' }}
                    </label>
                    <input type="password" id="password" wire:model="password"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                        placeholder="{{ $editing ? '••••••••' : 'Min 8 characters' }}">
                    @error('password') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-1">
                    <label for="password_confirmation" class="text-sm font-medium text-gray-300">Confirm Password</label>
                    <input type="password" id="password_confirmation" wire:model="password_confirmation"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                        placeholder="Repeat password">
                </div>
            </div>

            <div class="mt-4">
                <label class="flex items-center gap-3 cursor-pointer">
                    <input type="checkbox" wire:model="is_active"
                        class="h-4 w-4 rounded border-gray-600 bg-gray-700 text-brand-primary focus:ring-brand-primary focus:ring-offset-0">
                    <span class="text-sm text-gray-300">Account is active</span>
                </label>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('superadmin.users.index') }}"
                class="rounded-lg border border-gray-700 px-4 py-2 text-sm font-medium text-gray-300 transition hover:bg-gray-800">
                Cancel
            </a>
            <button type="submit"
                class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-6 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <i class="ph ph-floppy-disk text-base"></i>
                {{ $editing ? 'Update User' : 'Create User' }}
            </button>
        </div>
    </form>
</div>
