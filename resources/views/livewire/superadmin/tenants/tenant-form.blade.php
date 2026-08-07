<div class="space-y-6">
    {{-- Page header --}}
    <div class="flex items-center gap-4">
        <a href="{{ route('superadmin.tenants.index') }}"
            class="rounded-lg p-2 text-gray-400 transition hover:bg-gray-800 hover:text-white">
            <i class="ph ph-arrow-left text-lg"></i>
        </a>
        <div>
            <h1 class="text-2xl font-bold text-white">{{ $editing ? 'Edit Tenant' : 'Create Tenant' }}</h1>
            <p class="mt-1 text-sm text-gray-400">
                {{ $editing ? "Update settings for {$name}" : 'Provision a new organization on the platform' }}
            </p>
        </div>
    </div>

    {{-- Flash message --}}
    @if (session()->has('message'))
        <div class="rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-3 text-sm text-status-success">
            {{ session('message') }}
        </div>
    @endif

    <form wire:submit="save" class="space-y-6">
        {{-- Organization Details --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h2 class="mb-4 text-lg font-semibold text-white">Organization Details</h2>

            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-1">
                    <label for="name" class="text-sm font-medium text-gray-300">Organization Name *</label>
                    <input type="text" id="name" wire:model.live.debounce.300ms="name"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                        placeholder="e.g. Nepal Engineers Association">
                    @error('name') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-1">
                    <label for="slug" class="text-sm font-medium text-gray-300">Slug (Subdomain) *</label>
                    <div class="flex items-center gap-1">
                        <input type="text" id="slug" wire:model.blur="slug"
                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                            placeholder="nepal-engineers" {{ $editing ? 'disabled' : '' }}>
                    </div>
                    <p class="text-xs text-gray-500">{{ $slug ?: 'slug' }}.{{ config('app.domain', 'fewaoms.com') }}</p>
                    @error('slug') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>

            @if ($editing)
                <div class="mt-4 space-y-1">
                    <label for="status" class="text-sm font-medium text-gray-300">Status</label>
                    <select id="status" wire:model="status"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary md:w-64">
                        <option value="active">Active</option>
                        <option value="trial">Trial</option>
                        <option value="suspended">Suspended</option>
                        <option value="pending_deletion">Pending Deletion</option>
                    </select>
                    @error('status') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            @endif
        </div>

        {{-- Admin Account --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h2 class="mb-4 text-lg font-semibold text-white">Primary Admin Account</h2>
            <p class="mb-4 text-sm text-gray-400">
                @if ($editing)
                    Contact info for the organization's primary administrator.
                @else
                    The username will be <code class="rounded bg-gray-800 px-1 text-xs text-gray-200">admin</code>. Leave the password blank to auto-generate one (logged once to the application log).
                @endif
            </p>

            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-1">
                    <label for="admin_name" class="text-sm font-medium text-gray-300">Admin Name *</label>
                    <input type="text" id="admin_name" wire:model="admin_name"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                        placeholder="Full name">
                    @error('admin_name') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-1">
                    <label for="admin_email" class="text-sm font-medium text-gray-300">Admin Email *</label>
                    <input type="email" id="admin_email" wire:model="admin_email"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                        placeholder="admin@organization.com">
                    @error('admin_email') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>

            @unless ($editing)
                <div class="mt-4 grid gap-4 md:grid-cols-2">
                    <div class="space-y-1">
                        <label for="admin_username" class="text-sm font-medium text-gray-300">Admin Username</label>
                        <input type="text" id="admin_username" wire:model="admin_username" autocomplete="off"
                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                            placeholder="admin">
                        <p class="text-xs text-gray-500">Letters, numbers, dashes, underscores. Defaults to <code class="rounded bg-gray-800 px-1 text-gray-300">admin</code>.</p>
                        @error('admin_username') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>

                    <div class="space-y-1">
                        <label for="admin_password" class="text-sm font-medium text-gray-300">Admin Password</label>
                        <input type="password" id="admin_password" wire:model="admin_password" autocomplete="new-password"
                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                            placeholder="Leave blank to auto-generate (min 8 chars if set)">
                        <p class="text-xs text-gray-500">Hashed before being queued. A welcome email is sent to the admin email above.</p>
                        @error('admin_password') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                </div>
            @endunless
        </div>

        {{-- Sector + Plan --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h2 class="mb-4 text-lg font-semibold text-white">Sector & Plan</h2>
            <p class="mb-4 text-sm text-gray-400">
                The sector decides which modules are visible by default; the plan decides which are locked.
            </p>

            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-1">
                    <label for="sector_id" class="text-sm font-medium text-gray-300">Sector *</label>
                    <select id="sector_id" wire:model.live="sector_id"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                        <option value="">— pick a sector —</option>
                        @foreach ($sectors as $sector)
                            <option value="{{ $sector->id }}">{{ $sector->name }}</option>
                        @endforeach
                    </select>
                    @error('sector_id') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                {{-- The app layout, chosen here rather than guessed from the sector.
                     Only published layouts appear: a draft cannot reach an app. --}}
                @unless ($editing)
                    <div class="space-y-1">
                        <label for="sdui_layout_key" class="text-sm font-medium text-gray-300">App layout</label>
                        <select id="sdui_layout_key" wire:model="sdui_layout_key"
                            class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                            <option value="">— use the sector default —</option>
                            @foreach ($sduiLayouts as $layout)
                                <option value="{{ $layout->key }}">{{ $layout->name }}</option>
                            @endforeach
                        </select>
                        @error('sdui_layout_key') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                        <p class="text-xs text-gray-500">
                            Decides the bottom nav and home widgets this tenant's app renders.
                            Leave blank to derive it from the sector.
                        </p>
                    </div>
                @endunless

                <div class="space-y-1">
                    <label for="plan_id" class="text-sm font-medium text-gray-300">Plan</label>
                    <select id="plan_id" wire:model.live="plan_id"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                        <option value="">— no plan (trial default) —</option>
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}">{{ $plan->name }}</option>
                        @endforeach
                    </select>
                    @error('plan_id') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>

            @if (! empty($preview))
                <div class="mt-5 rounded-lg border border-gray-800 bg-gray-950 p-4 text-sm">
                    <p class="text-gray-300">
                        <span class="font-semibold text-status-success">{{ count($preview['installed']) }}</span>
                        module(s) will be pre-installed,
                        <span class="font-semibold text-status-warning">{{ count($preview['locked']) }}</span>
                        locked by plan.
                    </p>
                    @if (! empty($preview['installed']))
                        <p class="mt-2 text-xs text-gray-500">
                            <span class="font-medium text-gray-400">Pre-installed:</span>
                            {{ implode(', ', $preview['installed']) }}
                        </p>
                    @endif
                    @if (! empty($preview['locked']))
                        <p class="mt-1 text-xs text-gray-500">
                            <span class="font-medium text-gray-400">Locked:</span>
                            {{ implode(', ', $preview['locked']) }}
                        </p>
                    @endif
                </div>
            @endif
        </div>

        @unless ($editing)
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                <h2 class="mb-4 text-lg font-semibold text-white">Seed Template</h2>
                <p class="mb-4 text-sm text-gray-400">
                    Pick which seeders run when this tenant is provisioned. Leave blank to use the platform default.
                </p>
                <select wire:model="seed_template_id"
                    class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-100 focus:border-brand-primary focus:outline-none">
                    <option value="">Default (built-in)</option>
                    @foreach ($availableTemplates as $tpl)
                        <option value="{{ $tpl->id }}">{{ $tpl->name }}{{ $tpl->is_default ? ' (default)' : '' }}</option>
                    @endforeach
                </select>
                @error('seed_template_id') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
        @endunless

        {{-- Submit --}}
        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('superadmin.tenants.index') }}"
                class="rounded-lg border border-gray-700 px-4 py-2 text-sm font-medium text-gray-300 transition hover:bg-gray-800">
                Cancel
            </a>
            <button type="submit"
                class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-6 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                wire:loading.attr="disabled"
                wire:loading.class="opacity-50 cursor-not-allowed">
                <span wire:loading.remove wire:target="save">
                    <i class="ph ph-floppy-disk text-base"></i>
                </span>
                <span wire:loading wire:target="save">
                    <i class="ph ph-spinner-gap animate-spin text-base"></i>
                </span>
                {{ $editing ? 'Update Tenant' : 'Create Tenant' }}
            </button>
        </div>
    </form>
</div>
