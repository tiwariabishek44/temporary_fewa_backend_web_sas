<div>
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('Search by name, email, phone…')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count user|:count users', $users->total(), ['count' => $users->total()]) }}</div>

        @if ($users->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($users as $user)
                    @php
                        $mStatus = $user->membership_application_status;
                        $mVariant = match ($mStatus) {
                            'approved' => 'success',
                            'rejected' => 'danger',
                            'pending' => 'warning',
                            default => 'muted',
                        };
                        $mLabel = match ($mStatus) {
                            'pending' => __('membership.admin.registered_users.status.pending'),
                            'rejected' => __('membership.admin.registered_users.status.rejected'),
                            'approved' => __('membership.admin.registered_users.status.approved'),
                            default => __('membership.admin.registered_users.status.never_applied'),
                        };
                    @endphp
                    <x-admin.mobile.list-row
                        :title="$user->name"
                        :subtitle="$user->email ?: $user->phone"
                        :status="$mVariant"
                        :status-label="$mLabel"
                        :chevron="false" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-users text-3xl"></i>
                    <p class="text-sm">{{ __('membership.admin.registered_users.empty') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+) --}}
    <div class="hidden md:block">
    {{-- Search + Export --}}
    <div class="admin-toolbar flex flex-wrap items-center justify-between gap-3 px-3 py-2">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Search by name, email, phone…') }}"
            class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-64">
        <button wire:click="export"
            class="inline-flex items-center gap-1 px-3 py-1.5 text-sm font-semibold text-brand-primary bg-brand-primary/5 hover:underline">
            {{ __('Export CSV') }}
        </button>
    </div>

    <div class="border-t border-border"></div>

    {{-- Filters --}}
    <div class="grid gap-3 px-3 py-2 md:grid-cols-2 lg:grid-cols-4">
        <div class="space-y-1">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.registered_users.filters.application_status') }}</label>
            <x-admin.select wire:model.live.debounce.150ms="applicationStatus"
                class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @foreach ($applicationStatusOptions as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-admin.select>
        </div>
        <div class="flex items-end">
            <button type="button" wire:click="clearFilters"
                class="text-xs font-semibold text-brand-primary hover:underline">
                {{ __('Clear filters') }}
            </button>
        </div>
    </div>

    <div class="border-t border-border"></div>

    {{-- Table --}}
    <div wire:loading.delay class="flex items-center gap-2 py-2 text-xs text-text-muted">
        <i class="ph ph-circle-notch animate-spin"></i>
        {{ __('Loading…') }}
    </div>
    <div class="overflow-x-auto">
        <table class="admin-table--cards w-full text-left text-sm">
            <thead class="border-b border-border bg-surface text-xs font-semibold uppercase tracking-wide text-text-muted">
                <tr>
                    <th class="px-3 py-2">{{ __('Name') }}</th>
                    <th class="px-3 py-2">{{ __('Email') }}</th>
                    <th class="px-3 py-2">{{ __('Phone') }}</th>
                    <th class="px-3 py-2">{{ __('membership.admin.registered_users.columns.registered_at') }}</th>
                    <th class="px-3 py-2">{{ __('membership.admin.registered_users.columns.application_status') }}</th>
                    <th class="px-3 py-2">{{ __('membership.admin.registered_users.columns.last_login') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                @forelse ($users as $user)
                    <tr class="hover:bg-surface/50 transition-colors">
                        <td data-label="{{ __('Name') }}" class="px-3 py-2.5 font-medium text-text">{{ $user->name }}</td>
                        <td data-label="{{ __('Email') }}" class="px-3 py-2.5 text-text-muted">{{ $user->email }}</td>
                        <td data-label="{{ __('Phone') }}" class="px-3 py-2.5 text-text-muted">{{ $user->phone ?? '—' }}</td>
                        <td data-label="{{ __('membership.admin.registered_users.columns.registered_at') }}" class="px-3 py-2.5 text-text-muted">
                            {{ ($user->registered_at ?? $user->created_at)?->format('Y-m-d') }}
                        </td>
                        <td data-label="{{ __('membership.admin.registered_users.columns.application_status') }}" class="px-3 py-2.5">
                            @php
                                $status = $user->membership_application_status;
                                $badge = match($status) {
                                    'pending' => 'bg-status-warning/10 text-status-warning',
                                    'rejected' => 'bg-status-danger/10 text-status-danger',
                                    'approved' => 'bg-status-success/10 text-status-success',
                                    default => 'bg-surface text-text-muted',
                                };
                                $label = match($status) {
                                    'pending' => __('membership.admin.registered_users.status.pending'),
                                    'rejected' => __('membership.admin.registered_users.status.rejected'),
                                    'approved' => __('membership.admin.registered_users.status.approved'),
                                    default => __('membership.admin.registered_users.status.never_applied'),
                                };
                            @endphp
                            <span class="inline-flex items-center px-2 py-0.5 text-xs font-semibold {{ $badge }}">
                                {{ $label }}
                            </span>
                        </td>
                        <td data-label="{{ __('membership.admin.registered_users.columns.last_login') }}" class="px-3 py-2.5 text-text-muted">
                            {{ $user->last_login_at?->format('Y-m-d H:i') ?? '—' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-3 py-8 text-center text-text-muted">
                            {{ __('membership.admin.registered_users.empty') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    </div>{{-- /desktop --}}

    {{-- Pagination --}}
    @if ($users->hasPages())
        <div class="border-t border-border px-3 py-2">
            {{ $users->links() }}
        </div>
    @endif
</div>
