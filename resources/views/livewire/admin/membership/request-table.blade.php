<div>
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('Search')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count request|:count requests', $requests->total(), ['count' => $requests->total()]) }}</div>

        @if ($requests->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($requests as $request)
                    @php
                        $mSub = trim(($request->membershipType?->name_en ?? '').($request->submitted_at ? ' · '.$request->submitted_at->format('Y-m-d') : ''), ' ·');
                        $mVariant = match ($request->status) {
                            'approved' => 'success',
                            'rejected' => 'danger',
                            'pending', 'review' => 'info',
                            default => 'muted',
                        };
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.members.requests.show', $request)"
                        :title="$request->name"
                        :subtitle="$mSub ?: null"
                        :status="$mVariant"
                        :status-label="__('membership.status.'.$request->status)" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-clipboard-text text-3xl"></i>
                    <p class="text-sm">{{ __('No membership requests') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+) --}}
    <div class="hidden md:block">
    {{-- Search --}}
    <div class="admin-toolbar flex flex-wrap items-center justify-between gap-3 px-3 py-2">
        <div></div>
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Search') }}"
            class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-64">
    </div>

    <div class="border-t border-border"></div>

    {{-- Filters --}}
    <div class="grid gap-3 px-3 py-2 md:grid-cols-2">
        <div class="space-y-1">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.filter_status') }}</label>
            <x-admin.select wire:model.live.debounce.150ms="status">
                <option value="">{{ __('membership.admin.filter_status') }}</option>
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-admin.select>
        </div>
        <div class="space-y-1">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.filter_type') }}</label>
            <x-admin.select wire:model.live.debounce.150ms="membershipType">
                <option value="">{{ __('membership.admin.filter_type') }}</option>
                @foreach ($membershipTypes as $type)
                    <option value="{{ $type->id }}">{{ $type->name_en }}</option>
                @endforeach
            </x-admin.select>
        </div>
    </div>

    <div class="border-t border-border"></div>

    {{-- Table --}}
    <div wire:loading.delay class="flex items-center gap-2 py-2 text-xs text-text-muted">
        <i class="ph ph-circle-notch animate-spin"></i>
        {{ __('Loading…') }}
    </div>
    <div class="overflow-x-auto">
        <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
            <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                <tr>
                    <th class="px-4 py-3 text-left">{{ __('membership.admin.table.contact') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('membership.admin.table.type') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('membership.admin.table.status') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('membership.admin.table.submitted') }}</th>
                    <th class="px-4 py-3 text-right">{{ __('membership.admin.table.actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                @forelse ($requests as $request)
                    <tr class="hover:bg-surface-alt/60">
                        <td data-label="{{ __('membership.admin.table.contact') }}" class="px-4 py-3">
                            <div class="text-text">{{ $request->name }}</div>
                            <div class="text-xs text-text-muted">{{ $request->phone }} • {{ $request->email }}</div>
                        </td>
                        <td data-label="{{ __('membership.admin.table.type') }}" class="px-4 py-3 text-text">
                            {{ $request->membershipType?->name_en }}
                        </td>
                        <td data-label="{{ __('membership.admin.table.status') }}" class="px-4 py-3">
                            <span class="inline-flex items-center bg-surface px-2 py-1 text-xs font-semibold text-brand-primary">
                                {{ __('membership.status.'.$request->status) }}
                            </span>
                        </td>
                        <td data-label="{{ __('membership.admin.table.submitted') }}" class="px-4 py-3 text-text-muted">
                            {{ optional($request->submitted_at)->format('Y-m-d H:i') }}
                        </td>
                        <td data-actions class="px-4 py-3 text-right">
                            <a href="{{ route('admin.members.requests.show', $request) }}" class="text-brand-primary hover:underline">
                                {{ __('membership.admin.table.view') }}
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            <x-admin.empty-state icon="ph-clipboard-text" title="No membership requests" description="No requests match your current filters." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    </div>{{-- /desktop --}}

    <div class="border-t border-border">
        <x-pagination.summary :paginator="$requests" class="px-4 py-3" />
    </div>
</div>
