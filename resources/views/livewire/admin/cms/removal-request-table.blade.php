@php
    $canManage = \App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'cms.removal-requests.manage');
@endphp
<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.header :title="__('cms.removal_requests.title')" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('cms.removal_requests.search_placeholder')" class="mt-3 mb-3" />

        <div class="am-caption">{{ trans_choice(':count request|:count requests', $requests->total(), ['count' => $requests->total()]) }}</div>

        @if ($requests->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($requests as $request)
                    @php
                        $mSub = trim(__('cms.removal_requests.types.' . $request->type).($request->submitted_at ? ' · '.$request->submitted_at->format('Y-m-d') : ''), ' ·');
                        $mVariant = match ($request->status) {
                            'completed' => 'success',
                            'rejected' => 'danger',
                            'in_progress' => 'info',
                            'pending' => 'warning',
                            default => 'muted',
                        };
                    @endphp
                    <x-admin.mobile.list-row
                        :title="$request->name ?: $request->email"
                        :subtitle="$mSub ?: null"
                        :status="$mVariant"
                        :status-label="__('cms.removal_requests.statuses.' . $request->status)"
                        :chevron="false" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-user-minus text-3xl"></i>
                    <p class="text-sm">{{ __('cms.removal_requests.empty') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    <div class="hidden md:block border border-border bg-white shadow-sm">
        {{-- Header --}}
        <div class="flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <span class="inline-flex items-center px-1 py-1.5 text-sm font-semibold border-b-2 border-brand-primary text-brand-primary">
                {{ __('cms.removal_requests.title') }}
            </span>
        </div>

        <div class="border-t border-border"></div>

        {{-- Filters + search --}}
        <div class="admin-toolbar flex flex-wrap items-center justify-end gap-3 px-3 py-2">
            <x-admin.select wire:model.live="filterType"
                class="border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="">{{ __('cms.removal_requests.filters.all_types') }}</option>
                <option value="account">{{ __('cms.removal_requests.types.account') }}</option>
                <option value="data">{{ __('cms.removal_requests.types.data') }}</option>
            </x-admin.select>
            <x-admin.select wire:model.live="filterStatus"
                class="border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="">{{ __('cms.removal_requests.filters.all_statuses') }}</option>
                <option value="pending">{{ __('cms.removal_requests.statuses.pending') }}</option>
                <option value="in_progress">{{ __('cms.removal_requests.statuses.in_progress') }}</option>
                <option value="completed">{{ __('cms.removal_requests.statuses.completed') }}</option>
                <option value="rejected">{{ __('cms.removal_requests.statuses.rejected') }}</option>
            </x-admin.select>
            <input type="search" wire:model.live.debounce.300ms="search"
                placeholder="{{ __('cms.removal_requests.search_placeholder') }}"
                class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-64">
        </div>

        <div class="border-t border-border"></div>

        {{-- Table --}}
        <div class="relative overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('cms.removal_requests.columns.type') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('cms.removal_requests.columns.name') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('cms.removal_requests.columns.phone') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('cms.removal_requests.columns.email') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('cms.removal_requests.columns.reason') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('cms.removal_requests.columns.matched_user') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('cms.removal_requests.columns.status') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('cms.removal_requests.columns.submitted_at') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('cms.removal_requests.columns.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($requests as $request)
                        @php $matched = $this->matchedUserFor($request); @endphp
                        <tr class="hover:bg-surface-alt/50">
                            <td data-label="{{ __('cms.removal_requests.columns.type') }}" class="px-4 py-3 align-top">
                                <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium {{ $request->type === 'account' ? 'bg-status-danger/10 text-status-danger' : 'bg-brand-primary/10 text-brand-primary' }}">
                                    {{ __('cms.removal_requests.types.' . $request->type) }}
                                </span>
                            </td>
                            <td data-label="{{ __('cms.removal_requests.columns.name') }}" class="px-4 py-3 align-top font-medium text-text">{{ $request->name }}</td>
                            <td data-label="{{ __('cms.removal_requests.columns.phone') }}" class="px-4 py-3 align-top text-text">{{ $request->phone }}</td>
                            <td data-label="{{ __('cms.removal_requests.columns.email') }}" data-fullwidth class="px-4 py-3 align-top text-text-muted">{{ $request->email ?: '—' }}</td>
                            <td data-label="{{ __('cms.removal_requests.columns.reason') }}" data-fullwidth class="px-4 py-3 align-top text-text-muted">{{ \Illuminate\Support\Str::limit($request->reason, 80) }}</td>
                            <td data-label="{{ __('cms.removal_requests.columns.matched_user') }}" class="px-4 py-3 align-top text-text-muted">
                                @if ($matched)
                                    <span class="text-text">#{{ $matched->id }} {{ $matched->name }}</span>
                                    @if ($matched->trashed())
                                        <span class="ml-1 text-xs text-status-danger">({{ __('cms.removal_requests.removed') }})</span>
                                    @endif
                                @else
                                    <span class="text-xs">{{ __('cms.removal_requests.no_match') }}</span>
                                @endif
                            </td>
                            <td data-label="{{ __('cms.removal_requests.columns.status') }}" class="px-4 py-3 align-top">
                                <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium bg-surface-alt text-text-muted">
                                    {{ __('cms.removal_requests.statuses.' . $request->status) }}
                                </span>
                            </td>
                            <td data-label="{{ __('cms.removal_requests.columns.submitted_at') }}" class="px-4 py-3 align-top text-right text-text-muted">{{ optional($request->submitted_at)->format('Y-m-d H:i') }}</td>
                            <td data-actions class="px-4 py-3 align-top text-right">
                                @if ($canManage && $request->status !== 'completed' && $request->status !== 'rejected')
                                    <div class="flex flex-col items-end gap-1">
                                        @if ($request->type === 'account' && $matched)
                                            <button type="button" wire:click="anonymize({{ $request->id }})"
                                                wire:confirm="{{ __('cms.removal_requests.confirm.anonymize') }}"
                                                class="text-xs font-medium text-status-danger hover:underline">
                                                {{ __('cms.removal_requests.actions.anonymize') }}
                                            </button>
                                        @elseif ($request->type === 'data' && $matched)
                                            <button type="button" wire:click="deactivatePublicData({{ $request->id }})"
                                                wire:confirm="{{ __('cms.removal_requests.confirm.deactivate') }}"
                                                class="text-xs font-medium text-brand-primary hover:underline">
                                                {{ __('cms.removal_requests.actions.deactivate') }}
                                            </button>
                                        @endif
                                        <button type="button" wire:click="setStatus({{ $request->id }}, 'in_progress')"
                                            class="text-xs text-text-muted hover:underline">
                                            {{ __('cms.removal_requests.actions.mark_in_progress') }}
                                        </button>
                                        <button type="button" wire:click="setStatus({{ $request->id }}, 'rejected')"
                                            wire:confirm="{{ __('cms.removal_requests.confirm.reject') }}"
                                            class="text-xs text-text-muted hover:underline">
                                            {{ __('cms.removal_requests.actions.reject') }}
                                        </button>
                                        <button type="button" wire:click="setStatus({{ $request->id }}, 'completed')"
                                            class="text-xs text-text-muted hover:underline">
                                            {{ __('cms.removal_requests.actions.mark_completed') }}
                                        </button>
                                    </div>
                                @else
                                    <span class="text-xs text-text-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9">
                                <x-admin.empty-state icon="ph-user-minus" title="{{ __('cms.removal_requests.empty') }}" description="{{ __('cms.removal_requests.empty_description') }}" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-border">
            <x-pagination.summary :paginator="$requests" class="px-4 py-3" />
        </div>
    </div>
</div>
