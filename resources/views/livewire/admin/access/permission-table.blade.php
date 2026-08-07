<div class="relative space-y-6">
    {{-- Loading overlay shown while the table refreshes (search / filter / paginate) --}}
    <div wire:loading.flex class="absolute inset-0 z-10 items-center justify-center bg-white/60">
        <svg class="h-5 w-5 animate-spin text-brand-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
        </svg>
    </div>

    <div></div>

    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden space-y-5">
        @forelse ($permissions as $mGroup => $mPermissionGroup)
            <div>
                <div class="am-caption">{{ ucfirst(str_replace('_', ' ', $mGroup)) }}</div>
                <x-admin.mobile.list>
                    @foreach ($mPermissionGroup as $mPermission)
                        <x-admin.mobile.list-row
                            :title="$mPermission->display_name ?? $mPermission->name"
                            :subtitle="$mPermission->name"
                            :chevron="false" />
                    @endforeach
                </x-admin.mobile.list>
            </div>
        @empty
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-key text-3xl"></i>
                    <p class="text-sm">{{ __('access.permissions.empty') }}</p>
                </div>
            </x-admin.mobile.list>
        @endforelse
    </div>

    {{-- DESKTOP (md+): grouped tables --}}
    <div class="hidden md:block space-y-4">
        @forelse ($permissions as $group => $permissionGroup)
            <div class=" border border-border bg-white p-6 shadow-sm">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">{{ ucfirst(str_replace('_', ' ', $group)) }}</h3>
                <div class="mt-4 overflow-x-auto">
                    <table class="admin-table--cards min-w-full divide-y divide-border">
                        <thead>
                            <tr class="text-left text-xs font-semibold uppercase tracking-wide text-text-muted">
                                <th class="px-4 py-3">{{ __('access.permissions.table.name') }}</th>
                                <th class="px-4 py-3">{{ __('access.permissions.table.display_name') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @foreach ($permissionGroup as $permission)
                                <tr class="text-sm text-text">
                                    <td data-label="{{ __('access.permissions.table.name') }}" class="px-4 py-3 font-medium">{{ $permission->name }}</td>
                                    <td data-label="{{ __('access.permissions.table.display_name') }}" class="px-4 py-3">{{ $permission->display_name ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @empty
            <div class=" border border-border bg-white p-6 text-center text-sm text-text-muted">
                {{ __('access.permissions.empty') }}
            </div>
        @endforelse
    </div>
</div>
