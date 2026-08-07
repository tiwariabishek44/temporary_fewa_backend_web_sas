<div class="space-y-6">
    <div class="flex flex-col gap-2 md:flex-row md:items-start md:justify-between">
        <div>
            <h2 class="text-2xl font-semibold text-text">{{ __('access.users.edit_title', ['name' => $adminUser->name]) }}</h2>
            <p class="text-sm text-text-muted">{{ __('access.users.edit_subtitle') }}</p>
        </div>
        <a href="{{ route('admin.access.users.index') }}" class="text-sm font-semibold text-brand-primary hover:underline">
            {{ __('access.users.back_to_list') }}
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
                <label for="name" class="text-sm font-medium text-text">{{ __('access.users.fields.name') }} <span class="text-status-danger">*</span></label>
                <input id="name" type="text" wire:model.defer="name"
                    class="mt-1 w-full border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('name')
                    <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label for="username" class="text-sm font-medium text-text">{{ __('access.users.fields.username') }} <span class="text-status-danger">*</span></label>
                {{-- data-skip-autosave: half of a tenant-admin LOGIN credential pair;
                     same gap as user-create.blade.php (type="text", key not on any
                     denylist). --}}
                <input id="username" type="text" wire:model.defer="username" data-skip-autosave
                    class="mt-1 w-full border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('username')
                    <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label for="email" class="text-sm font-medium text-text">{{ __('access.users.fields.email') }} <span class="text-status-danger">*</span></label>
                <input id="email" type="email" wire:model.defer="email"
                    class="mt-1 w-full border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('email')
                    <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="flex items-center gap-3">
                <input id="is_active" type="checkbox" wire:model="is_active"
                    class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/60">
                <label for="is_active" class="text-sm text-text">{{ __('access.users.fields.is_active') }}</label>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <label for="password" class="text-sm font-medium text-text">{{ __('access.users.fields.password') }} <span class="text-text-muted">({{ __('access.users.optional') }})</span></label>
                <input id="password" type="password" wire:model.defer="password"
                    class="mt-1 w-full border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('password')
                    <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label for="password_confirmation" class="text-sm font-medium text-text">{{ __('access.users.fields.password_confirmation') }}</label>
                <input id="password_confirmation" type="password" wire:model.defer="password_confirmation"
                    class="mt-1 w-full border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            </div>
        </div>

        <div>
            <label for="role" class="text-sm font-medium text-text">{{ __('access.users.role_select_label') }}</label>
            <x-admin.select id="role" wire:model="selectedRole"
                class="mt-1 w-full border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="">{{ __('access.users.role_placeholder') }}</option>
                @foreach ($roles as $roleOption)
                    <option value="{{ $roleOption->id }}">{{ $roleOption->display_name ?? ucfirst(str_replace('_', ' ', $roleOption->name)) }}</option>
                @endforeach
            </x-admin.select>
            <p class="mt-1 text-xs text-text-muted">
                @if ($selectedRole)
                    {{ __('access.users.role_hint', ['name' => optional($roles->firstWhere('id', $selectedRole))->name]) }}
                @endif
            </p>
            @error('selectedRole')
                <p class="text-xs text-status-danger">{{ $message }}</p>
            @enderror
            @if($roles->isEmpty())
                <p class="mt-2 text-sm text-text-muted">{{ __('access.users.no_roles_defined') }}</p>
            @endif
        </div>

        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('admin.access.users.index') }}" class="btn-outline text-sm">{{ __('access.users.cancel') }}</a>
            <button type="submit" class="btn-primary text-sm" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">{{ __('access.users.save') }}</button>
        </div>
    </form>
</div>
