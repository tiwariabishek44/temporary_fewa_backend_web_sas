<div class="space-y-6">
    {{-- Post-save confirmation. RoleCreate redirects here with `navigate: true`,
         which swaps the whole body and destroys any toast dispatched with it —
         this flash is the feedback the admin actually sees. --}}
    @if (session('status'))
        <div data-admin-flash class=" border border-status-success/30 bg-status-success/10 px-4 py-3 text-sm text-status-success">
            {{ session('status') }}
        </div>
    @endif

    @if ($hasLoadError)
        <x-admin.table-error />
    @endif

    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('access.users.search_placeholder')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count role|:count roles', $roles->total(), ['count' => $roles->total()]) }}</div>

        @if ($roles->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($roles as $mRole)
                    @php
                        $mTitle = $mRole->display_name ?? $mRole->name;
                        $mSub = trim($mRole->name.' · '.__('access.roles.table.users').': '.$mRole->admin_users_count.' · '.__('access.roles.table.permissions').': '.$mRole->permissions_count);
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.access.roles.edit', $mRole)"
                        :title="$mTitle"
                        :subtitle="$mSub" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-shield text-3xl"></i>
                    <p class="text-sm">{{ __('access.roles.empty') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    <x-admin.mobile.fab :href="route('admin.access.roles.create')" icon="plus" :label="__('access.roles.create_button')" class="md:hidden" />

    {{-- DESKTOP (md+): header, search, table --}}
    <div class="hidden md:block border border-border bg-white shadow-sm">
        {{-- Header: Title + Action Button --}}
        <div class="flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="flex items-center gap-4">
                <span class="inline-flex items-center px-1 py-1.5 text-sm font-semibold border-b-2 border-brand-primary text-brand-primary">
                    {{ __('Roles') }}
                </span>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('admin.access.roles.create') }}"
                    class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <x-icon name="plus" class="h-4 w-4" />
                    {{ __('access.roles.create_button') }}
                </a>
            </div>
        </div>

        <div class="border-t border-border"></div>

        {{-- Search --}}
        <div class="admin-toolbar flex flex-wrap items-center justify-end gap-3 px-3 py-2">
            <span wire:loading wire:target="search,gotoPage,nextPage,previousPage" class="text-xs text-text-muted">{{ __('Loading…') }}</span>
            <input type="search" wire:model.live.debounce.300ms="search"
                placeholder="{{ __('access.users.search_placeholder') }}"
                class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-64">
        </div>

        <div class="border-t border-border"></div>

        {{-- Table --}}
        <div class="overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('access.roles.table.name') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('access.roles.table.display_name') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('access.roles.table.users') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('access.roles.table.permissions') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('access.roles.table.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($roles as $role)
                        <tr class="hover:bg-surface-alt/50">
                            <td data-label="{{ __('access.roles.table.name') }}" class="px-4 py-3 align-top font-medium text-text">{{ $role->name }}</td>
                            <td data-label="{{ __('access.roles.table.display_name') }}" class="px-4 py-3 align-top text-text">{{ $role->display_name ?? '—' }}</td>
                            <td data-label="{{ __('access.roles.table.users') }}" class="px-4 py-3 align-top text-text">{{ $role->admin_users_count }}</td>
                            <td data-label="{{ __('access.roles.table.permissions') }}" class="px-4 py-3 align-top text-text">{{ $role->permissions_count }}</td>
                            <td data-actions class="px-4 py-3 align-top text-right">
                                <a href="{{ route('admin.access.roles.edit', $role) }}" class="text-brand-primary hover:underline">
                                    {{ __('access.users.manage') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <x-admin.empty-state icon="ph-shield" title="{{ __('access.roles.empty') }}" description="{{ __('No roles have been created yet.') }}" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    </div>

    <div class="border-t border-border">
        <x-pagination.summary :paginator="$roles" class="px-4 py-3" />
    </div>
</div>
