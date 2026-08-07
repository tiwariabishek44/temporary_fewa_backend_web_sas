<div class="space-y-6">
    <div class="flex flex-col gap-2 md:flex-row md:items-start md:justify-between">
        <div>
            <h2 class="text-2xl font-semibold text-text">{{ __('access.roles.edit_title') }}</h2>
            <p class="text-sm text-text-muted">{{ __('access.roles.subtitle') }}</p>
        </div>
        <a href="{{ route('admin.access.roles.index') }}" class="text-sm font-semibold text-brand-primary hover:underline">
            {{ __('access.roles.back_to_list') }}
        </a>
    </div>

    @if (session('status'))
        <div class=" border border-status-success/30 bg-status-success/10 px-4 py-3 text-sm text-status-success">
            {{ session('status') }}
        </div>
    @endif

    <form wire:submit.prevent="save" class="space-y-6">
        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <label for="name" class="text-sm font-medium text-text">{{ __('access.roles.fields.name') }} <span class="text-status-danger">*</span></label>
                <input id="name" type="text" wire:model.defer="name"
                    class="mt-1 w-full border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <p class="mt-1 text-xs text-text-muted">{{ __('access.roles.name_hint') }}</p>
                @error('name')
                    <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label for="display_name" class="text-sm font-medium text-text">{{ __('access.roles.fields.display_name') }} <span class="text-text-muted">({{ __('access.users.optional') }})</span></label>
                <input id="display_name" type="text" wire:model.defer="display_name"
                    class="mt-1 w-full border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('display_name')
                    <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="space-y-3">
            <h3 class="text-sm font-semibold text-text">{{ __('access.roles.fields.permissions') }}</h3>
            <div class="space-y-4">
                @foreach ($permissions as $group => $permissionGroup)
                    <div class=" border border-border p-4">
                        <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('access.roles.permission_group', ['group' => ucfirst(str_replace('_', ' ', $group))]) }}</p>
                        <div class="mt-3 grid gap-3 md:grid-cols-2">
                            @foreach ($permissionGroup as $permission)
                                <label class="flex items-start gap-3">
                                    <input type="checkbox" wire:model="selectedPermissions" value="{{ $permission->id }}"
                                        class="mt-1 h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/60">
                                    <span>
                                        <span class="block text-sm font-medium text-text">{{ $permission->display_name ?? $permission->name }}</span>
                                        <span class="block text-xs text-text-muted">{{ $permission->name }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
            @error('selectedPermissions')
                <p class="text-xs text-status-danger">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('admin.access.roles.index') }}" class="btn-outline text-sm">{{ __('access.users.cancel') }}</a>
            <button type="submit" class="btn-primary text-sm" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">{{ __('access.roles.save') }}</button>
        </div>
    </form>

    <div class=" border border-border bg-white p-6 shadow-sm">
        <h3 class="text-sm font-semibold text-text">{{ __('access.roles.table.users') }}</h3>
        <p class="text-xs text-text-muted">{{ __('access.roles.assigned_hint') }}</p>
        <div class="mt-4 space-y-2">
            @forelse ($assignedUsers as $user)
                <div class="flex items-center justify-between border border-border px-4 py-3 text-sm">
                    <div>
                        <p class="font-medium text-text">{{ $user->name }}</p>
                        <p class="text-xs text-text-muted">{{ $user->email ?? $user->username }}</p>
                    </div>
                    <a href="{{ route('admin.access.users.edit', $user) }}" class="text-sm font-semibold text-brand-primary hover:underline">
                        {{ __('access.users.manage') }}
                    </a>
                </div>
            @empty
                <p class="text-sm text-text-muted">{{ __('access.roles.no_assigned_users') }}</p>
            @endforelse
        </div>
    </div>
</div>
