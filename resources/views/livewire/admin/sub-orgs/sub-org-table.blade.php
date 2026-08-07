<div class="space-y-4">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('suborgs.col_name')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count sub-organization|:count sub-organizations', $subOrgs->total(), ['count' => $subOrgs->total()]) }}</div>

        @if ($subOrgs->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($subOrgs as $mSubOrg)
                    <x-admin.mobile.list-row
                        :href="route('admin.sub-orgs.edit', $mSubOrg->id)"
                        :title="$mSubOrg->name_en"
                        :subtitle="$mSubOrg->slug"
                        :status="$mSubOrg->isActive() ? 'success' : 'danger'"
                        :status-label="$mSubOrg->isActive() ? __('suborgs.active') : __('suborgs.suspended')" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-buildings text-3xl"></i>
                    <p class="text-sm">{{ __('suborgs.no_suborgs') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    <x-admin.mobile.fab :href="route('admin.sub-orgs.create')" icon="plus" :label="__('suborgs.add_suborg')" class="md:hidden" />

    {{-- DESKTOP (md+): header + search + table --}}
    <div class="hidden md:flex items-center justify-between">
        <h1 class="text-xl font-semibold text-text">{{ __('suborgs.title') }}</h1>
        <a href="{{ route('admin.sub-orgs.create') }}"
           class="bg-brand-primary px-4 py-1.5 text-sm text-white hover:bg-brand-primary/90">
            {{ __('suborgs.add_suborg') }}
        </a>
    </div>

    <div class="hidden md:block">
        <input type="search" wire:model.live.debounce.300ms="search"
            placeholder="{{ __('suborgs.col_name') }}"
            class="w-full border border-border bg-surface px-3 py-1.5 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-64">
    </div>

    <div class="hidden md:block border border-border bg-surface">
        <table class="w-full text-sm text-text">
            <thead class="border-b border-border">
                <tr class="text-left">
                    <th class="px-6 py-2">{{ __('suborgs.col_name') }}</th>
                    <th class="px-3 py-2">{{ __('suborgs.col_slug') }}</th>
                    <th class="px-3 py-2">{{ __('suborgs.col_status') }}</th>
                    <th class="px-3 py-2">{{ __('suborgs.col_admin') }}</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($subOrgs as $subOrg)
                    @php $assigned = $assignedAdminsBySubOrg->get($subOrg->id, collect()); @endphp
                    <tr class="border-b border-border align-top">
                        <td class="px-6 py-2">{{ $subOrg->name_en }}</td>
                        <td class="px-3 py-2 text-text-muted">{{ $subOrg->slug }}</td>
                        <td class="px-3 py-2">
                            <span class="{{ $subOrg->isActive() ? 'text-status-success' : 'text-status-danger' }}">
                                {{ $subOrg->isActive() ? __('suborgs.active') : __('suborgs.suspended') }}
                            </span>
                        </td>
                        <td class="px-3 py-2">
                            @forelse ($assigned as $admin)
                                <div class="flex items-center gap-2">
                                    <span>{{ $admin->name }}</span>
                                    <button wire:click="unassignAdmin({{ $admin->id }})"
                                            wire:confirm="{{ __('suborgs.unassign') }}?"
                                            class="text-xs text-status-danger">{{ __('suborgs.unassign') }}</button>
                                </div>
                            @empty
                                <div class="flex items-center gap-2">
                                    <span class="text-text-muted">{{ __('suborgs.no_admin_assigned') }}</span>
                                    <x-admin.select wire:model="appointSelection.{{ $subOrg->id }}"
                                        class="border border-border bg-surface px-2 py-1 text-xs text-text">
                                        <option value="">{{ __('suborgs.choose_admin') }}</option>
                                        @foreach ($eligibleAdmins as $eligible)
                                            <option value="{{ $eligible->id }}">{{ $eligible->name }} ({{ $eligible->email }})</option>
                                        @endforeach
                                    </x-admin.select>
                                    <button wire:click="appointAdmin({{ $subOrg->id }})"
                                            class="text-xs text-brand-primary">{{ __('suborgs.assign') }}</button>
                                </div>
                            @endforelse
                        </td>
                        <td class="px-3 py-2">
                            <div class="flex items-center gap-3">
                                <a href="{{ route('admin.sub-orgs.edit', $subOrg->id) }}"
                                   class="text-xs text-text-muted hover:text-text">{{ __('suborgs.edit') }}</a>
                                <button wire:click="toggleStatus({{ $subOrg->id }})"
                                        class="text-xs text-text-muted hover:text-text">
                                    {{ $subOrg->isActive() ? __('suborgs.suspend') : __('suborgs.activate') }}
                                </button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-6 py-8 text-center text-text-muted">
                            {{ __('suborgs.no_suborgs') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($subOrgs->hasPages())
        <div class="border-t border-border px-6 py-3">
            {{ $subOrgs->links() }}
        </div>
    @endif
</div>
