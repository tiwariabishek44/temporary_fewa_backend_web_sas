<div class="space-y-6">
    {{-- Post-save confirmation. UserCreate redirects here with `navigate: true`,
         which swaps the whole body and destroys any toast dispatched with it —
         this flash is the feedback the admin actually sees. --}}
    @if (session('status'))
        <div data-admin-flash class=" border border-status-success/30 bg-status-success/10 px-4 py-3 text-sm text-status-success">
            {{ session('status') }}
        </div>
    @endif

    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('access.users.search_placeholder')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count user|:count users', $users->total(), ['count' => $users->total()]) }}</div>

        @if ($users->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($users as $mUser)
                    @php
                        $mRoles = $mUser->roles->map(fn ($role) => $role->display_name ?? ucfirst(str_replace('_', ' ', $role->name)))->implode(', ') ?: __('access.users.no_roles');
                        $mSub = trim(($mUser->email ?? __('access.users.no_email')).' · '.$mRoles);
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.access.users.edit', $mUser)"
                        :title="$mUser->name"
                        :subtitle="$mSub"
                        :status="$mUser->is_active ? 'success' : 'danger'"
                        :status-label="$mUser->is_active ? __('access.users.active') : __('access.users.inactive')" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-users text-3xl"></i>
                    <p class="text-sm">{{ __('access.users.empty') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    <x-admin.mobile.fab :href="route('admin.access.users.create')" icon="plus" :label="__('access.users.create_button')" class="md:hidden" />

    {{-- DESKTOP (md+): header, search, filters, table --}}
    <div class="hidden md:block border border-border bg-white shadow-sm">
        {{-- Header: Title + Action Button --}}
        <div class="flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="flex items-center gap-4">
                <span class="inline-flex items-center px-1 py-1.5 text-sm font-semibold border-b-2 border-brand-primary text-brand-primary">
                    {{ __('Admin Users') }}
                </span>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('admin.access.users.create') }}"
                    class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <x-icon name="plus" class="h-4 w-4" />
                    {{ __('access.users.create_button') }}
                </a>
            </div>
        </div>

        <div class="border-t border-border"></div>

        {{-- Search --}}
        <div class="admin-toolbar flex flex-wrap items-center justify-end gap-3 px-3 py-2">
            <span wire:loading wire:target="search,role,gotoPage,nextPage,previousPage" class="text-xs text-text-muted">{{ __('Loading…') }}</span>
            <input type="search" wire:model.live.debounce.300ms="search"
                placeholder="{{ __('access.users.search_placeholder') }}"
                class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-64">
        </div>

        <div class="border-t border-border"></div>

        {{-- Filters --}}
        <div class="grid gap-3 px-3 py-2 md:grid-cols-2">
            <div class="space-y-1">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('access.users.role_filter') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="role"
                    class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('access.users.role_all') }}</option>
                    @foreach ($roles as $roleOption)
                        <option value="{{ $roleOption->id }}">{{ $roleOption->display_name ?? ucfirst(str_replace('_', ' ', $roleOption->name)) }}</option>
                    @endforeach
                </x-admin.select>
            </div>
        </div>

        <div class="border-t border-border"></div>

        {{-- Table --}}
        <div class="overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('access.users.table.name') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('access.users.table.username') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('access.users.table.roles') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('access.users.table.last_login') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('access.users.table.status') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('access.users.table.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($users as $user)
                        <tr class="hover:bg-surface-alt/50">
                            <td data-label="{{ __('access.users.table.name') }}" class="px-4 py-3 align-top">
                                <div class="font-medium text-text">{{ $user->name }}</div>
                                <div class="text-xs text-text-muted">{{ $user->email ?? __('access.users.no_email') }}</div>
                            </td>
                            <td data-label="{{ __('access.users.table.username') }}" class="px-4 py-3 align-top text-text">{{ $user->username }}</td>
                            <td data-label="{{ __('access.users.table.roles') }}" class="px-4 py-3 align-top text-text">
                                {{ $user->roles->map(fn ($role) => $role->display_name ?? ucfirst(str_replace('_', ' ', $role->name)))->implode(', ') ?: __('access.users.no_roles') }}
                            </td>
                            <td data-label="{{ __('access.users.table.last_login') }}" class="px-4 py-3 align-top text-xs text-text-muted">
                                {{ $user->last_login_at ? $user->last_login_at->diffForHumans() : __('access.users.never_logged_in') }}
                            </td>
                            <td data-label="{{ __('access.users.table.status') }}" class="px-4 py-3 align-top">
                                <span class="inline-flex items-center px-2 py-1 text-xs font-semibold {{ $user->is_active ? 'bg-status-success/10 text-status-success' : 'bg-status-danger/10 text-status-danger' }}">
                                    {{ $user->is_active ? __('access.users.active') : __('access.users.inactive') }}
                                </span>
                            </td>
                            <td data-actions class="px-4 py-3 align-top text-right">
                                <a href="{{ route('admin.access.users.edit', $user) }}" class="text-brand-primary hover:underline">
                                    {{ __('access.users.manage') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-admin.empty-state icon="ph-users" title="{{ __('access.users.empty') }}" description="{{ __('No admin users found.') }}" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    </div>

    <div class="border-t border-border">
        <x-pagination.summary :paginator="$users" class="px-4 py-3" />
    </div>
</div>
