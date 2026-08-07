<div>
    {{-- ───────────── MOBILE (md:hidden): house-style search + grouped list ───────────── --}}
    <div class="md:hidden">
        <label class="am-search mb-3">
            <i aria-hidden="true" class="ph ph-magnifying-glass text-[18px]"></i>
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('membership.admin.members.filters.search') }}">
        </label>

        <div class="am-caption">{{ trans_choice('membership.admin.members.members_count', $members->total(), ['count' => $members->total()]) }}</div>

        @if ($members->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($members as $member)
                    @php
                        $mTerm = $member->currentMembershipTerm;
                        $mStatus = $mTerm?->status ?? 'pending';
                        $mName = $member->user?->name ?? __('membership.admin.members.unknown_name');
                        $mVariant = match ($mStatus) {
                            'active' => 'success',
                            'expired' => 'danger',
                            'suspended' => 'warning',
                            default => 'info',
                        };
                        $mType = $member->membershipType?->localized('name');
                        $mSub = trim(($member->member_code ?? __('membership.admin.members.no_code')).($mType ? ' · '.$mType : ''));
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.members.show', $member)"
                        :title="$mName"
                        :subtitle="$mSub"
                        :avatar-url="$member->profilePhotoUrl() ?: null"
                        :status="$mVariant"
                        :status-label="$statusOptions[$mStatus] ?? ucfirst($mStatus)" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-users text-3xl"></i>
                    <p class="text-sm">{{ __('membership.admin.members.no_members_found_heading') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- ───────────── DESKTOP (md+): toolbar, filters, table ───────────── --}}
    <div class="hidden md:block">
    {{-- Excel actions + Search + Columns --}}
    <div class="admin-toolbar flex flex-wrap items-center justify-end gap-3 px-3 py-2">
        <button type="button" wire:click="toggleColumnPanel"
            class="inline-flex items-center gap-1.5 border border-border px-2.5 py-1.5 text-xs font-semibold text-text hover:border-brand-primary hover:text-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
            title="{{ __('membership.admin.members.configure_columns_label') }}">
            <i class="ph ph-columns text-base"></i>
            {{ __('membership.admin.members.columns_label') }}
        </button>
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('membership.admin.members.filters.search') }}"
            class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-64">
        <div class="inline-flex items-center gap-1 bg-brand-primary/5 px-2 py-1 text-sm">
            <button type="button" wire:click="openImportModal"
                class="px-2 py-0.5 font-semibold text-brand-primary hover:underline">
                {{ __('membership.admin.members.import_excel_button') }}
            </button>
            <span class="text-brand-primary/30">|</span>
            <button wire:click="export"
                class="px-2 py-0.5 font-semibold text-brand-primary hover:underline">
                {{ __('membership.admin.members.export_excel_button') }}
            </button>
        </div>
    </div>

    <div class="border-t border-border"></div>

    {{-- Filters --}}
    <div class="grid gap-3 px-3 py-2 md:grid-cols-2 lg:grid-cols-4">
        <div class="space-y-1">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.filters.status') }}</label>
            <x-admin.select wire:model.live.debounce.150ms="status">
                <option value="">{{ __('membership.admin.members.filters.status_all') }}</option>
                @foreach ($statusOptions as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-admin.select>
        </div>
        <div class="space-y-1">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.filters.type') }}</label>
            <x-admin.select wire:model.live.debounce.150ms="membershipType">
                <option value="">{{ __('membership.admin.members.filters.type_all') }}</option>
                @foreach ($membershipTypes as $type)
                    <option value="{{ $type->id }}">{{ $type->localized('name') }}</option>
                @endforeach
            </x-admin.select>
        </div>
        <div class="space-y-1">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.filters.expiring') }}</label>
            <x-admin.select wire:model.live.debounce.150ms="expiringIn">
                <option value="">{{ __('membership.admin.members.filters.expiring_all') }}</option>
                @foreach ($expiringOptions as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-admin.select>
        </div>
        <div class="space-y-1">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.filters.account') }}</label>
            <x-admin.select wire:model.live.debounce.150ms="accountStatus">
                @foreach ($accountStatusOptions as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </x-admin.select>
        </div>
    </div>

    <div class="flex items-center justify-end px-3 py-2">
        <button type="button" wire:click="clearFilters"
            class="text-xs font-semibold text-brand-primary hover:underline">
            {{ __('membership.admin.members.clear_filters_button') }}
        </button>
    </div>

    <div class="border-t border-border"></div>

    {{-- Table --}}
    <div class="overflow-x-auto">
        <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
            <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                <tr>
                    @if ($visibleColumns['member'] ?? true)
                        <th class="px-4 py-3 text-left">{{ __('membership.admin.members.table.member') }}</th>
                    @endif
                    @if ($visibleColumns['type'] ?? true)
                        <th class="px-4 py-3 text-left">{{ __('membership.admin.members.table.type') }}</th>
                    @endif
                    @if ($visibleColumns['status'] ?? true)
                        <th class="px-4 py-3 text-left">{{ __('membership.admin.members.table.status') }}</th>
                    @endif
                    @if ($visibleColumns['term'] ?? true)
                        <th class="px-4 py-3 text-left">{{ __('membership.admin.members.table.term') }}</th>
                    @endif
                    @if ($visibleColumns['documents'] ?? true)
                        <th class="px-4 py-3 text-left">{{ __('membership.admin.members.table.documents') }}</th>
                    @endif
                    @foreach ($registrationFields as $field)
                        @if ($visibleDynamicColumns[$field->id] ?? false)
                            <th class="px-4 py-3 text-left">{{ $field->localized('label') }}</th>
                        @endif
                    @endforeach
                    <th class="px-4 py-3 text-right">{{ __('membership.admin.members.table.actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                @forelse ($members as $member)
                    @php
                        $term = $member->currentMembershipTerm;
                        $status = $term?->status ?? 'pending';
                        $missing = $member->hasMissingDocuments();
                        $memberName = $member->user?->name ?? __('membership.admin.members.unknown_name');
                        $profileAlt = $member->user?->name
                            ? __('membership.admin.members.profile_photo_alt', ['name' => $member->user->name])
                            : __('membership.admin.members.profile_photo_placeholder_alt');
                        $statusBadgeClass = match ($status) {
                            'active' => 'bg-status-success/10 text-status-success',
                            'expired' => 'bg-status-danger/10 text-status-danger',
                            'suspended' => 'bg-status-warning/10 text-status-warning',
                            default => 'bg-brand-primary/10 text-brand-primary',
                        };
                        $accountBadgeClass = $member->is_active
                            ? 'bg-status-success/10 text-status-success'
                            : 'bg-surface-alt text-text-muted';
                    @endphp
                    <tr class="hover:bg-surface-alt/50">
                        @if ($visibleColumns['member'] ?? true)
                            <td data-label="{{ __('membership.admin.members.table.member') }}" class="px-4 py-3 align-top">
                                <div class="flex items-start gap-3">
                                    <div class="relative h-12 w-12 shrink-0 overflow-hidden bg-surface">
                                        @if ($rowPhotoUrl = $member->profilePhotoUrl())
                                            <img src="{{ $rowPhotoUrl }}" alt="{{ $profileAlt }}"
                                                class="h-full w-full object-cover" loading="lazy">
                                        @else
                                            <span class="flex h-full w-full items-center justify-center text-base font-semibold text-text">
                                                {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($memberName ?? '?', 0, 1)) }}
                                            </span>
                                        @endif
                                    </div>
                                    <div class="min-w-0 space-y-1">
                                        <div class="truncate font-semibold text-text">
                                            {{ $memberName }}
                                        </div>
                                        <div class="text-xs text-text-muted">
                                            {{ $member->member_code ?? __('membership.admin.members.no_code') }}
                                        </div>
                                        <div class="truncate text-xs text-text-muted">
                                            {{ $member->user?->email }}
                                        </div>
                                    </div>
                                </div>
                            </td>
                        @endif
                        @if ($visibleColumns['type'] ?? true)
                            <td data-label="{{ __('membership.admin.members.table.type') }}" class="px-4 py-3 align-top text-text">
                                <div>{{ $member->membershipType?->localized('name') ?? '—' }}</div>
                                <div class="text-xs text-text-muted">
                                    {{ __('membership.admin.members.plan_not_set') }}
                                </div>
                            </td>
                        @endif
                        @if ($visibleColumns['status'] ?? true)
                            <td data-label="{{ __('membership.admin.members.table.status') }}" class="px-4 py-3 align-top">
                                <span @class([
                                    'inline-flex items-center px-2 py-1 text-xs font-semibold',
                                    $statusBadgeClass,
                                ])>
                                    {{ $statusOptions[$status] ?? ucfirst($status) }}
                                </span>
                                <span @class([
                                    'mt-2 inline-flex items-center px-2 py-1 text-xs font-semibold',
                                    $accountBadgeClass,
                                ])>
                                    {{ $member->is_active ? __('membership.admin.members.flags.active') : __('membership.admin.members.flags.inactive') }}
                                </span>
                            </td>
                        @endif
                        @if ($visibleColumns['term'] ?? true)
                            <td data-label="{{ __('membership.admin.members.table.term') }}" class="px-4 py-3 align-top text-sm text-text">
                                <div>{{ optional($term?->term_start)?->translatedFormat('Y-m-d') ?? '—' }}</div>
                                <div class="text-xs text-text-muted">
                                    {{ optional($term?->term_end)?->translatedFormat('Y-m-d') ?? __('membership.admin.members.term_no_end') }}
                                </div>
                                <div class="text-xs text-text-muted">
                                    {{ __('membership.admin.members.invoices_count', ['count' => $term?->invoices?->count() ?? 0]) }}
                                </div>
                            </td>
                        @endif
                        @if ($visibleColumns['documents'] ?? true)
                            <td data-label="{{ __('membership.admin.members.table.documents') }}" class="px-4 py-3 align-top">
                                @if ($member->documents_pending)
                                    <span class="inline-flex items-center bg-status-warning/10 px-2 py-1 text-xs font-semibold text-status-warning">
                                        {{ __('membership.admin.members.pending_import_label') }}
                                    </span>
                                @elseif ($missing)
                                    <span class="inline-flex items-center bg-status-danger/10 px-2 py-1 text-xs font-semibold text-status-danger">
                                        {{ __('membership.admin.members.documents_missing') }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center bg-status-success/10 px-2 py-1 text-xs font-semibold text-status-success">
                                        {{ __('membership.admin.members.documents_complete') }}
                                    </span>
                                @endif
                            </td>
                        @endif
                        @foreach ($registrationFields as $field)
                            @if ($visibleDynamicColumns[$field->id] ?? false)
                                <td data-label="{{ $field->localized('label') }}" class="px-4 py-3 align-top text-sm text-text">
                                    {{ $member->latestMembershipRequest?->fieldValues?->firstWhere('registration_field_id', $field->id)?->value ?? '—' }}
                                </td>
                            @endif
                        @endforeach
                        <td data-actions class="px-4 py-3 text-right">
                            <a href="{{ route('admin.members.show', $member) }}"
                                class="inline-flex items-center gap-1 text-brand-primary hover:underline">
                                <i class="ph ph-gear-six text-sm"></i>
                                {{ __('membership.admin.members.manage_link') }}
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ collect($visibleColumns)->filter()->count() + collect($visibleDynamicColumns)->filter()->count() + 1 }}">
                            <x-admin.empty-state icon="ph-users" :title="__('membership.admin.members.no_members_found_heading')" :description="__('membership.admin.members.no_members_found_hint')" />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    </div>{{-- /desktop (hidden md:block) --}}

    <div wire:loading.flex
        wire:target="search,status,membershipType,expiringIn,accountStatus"
        class="border-t border-dashed border-brand-primary/40 bg-brand-primary/5 px-4 py-2 text-sm text-brand-primary">
        {{ __('membership.admin.members.loading_members') }}
    </div>

    <div class="border-t border-border">
        <x-pagination.summary :paginator="$members" class="px-4 py-3" />
    </div>

    {{-- Column Configuration Slide-over --}}
    @if ($showColumnPanel)
        <div class="fixed inset-0 z-50 flex justify-end" role="dialog" aria-modal="true" aria-labelledby="member-table-column-panel-title" wire:keydown.escape.window="closeColumnPanel">
            <div class="absolute inset-0 bg-black/40" wire:click="closeColumnPanel"></div>
            <div class="relative z-10 flex h-full w-full max-w-sm flex-col bg-white shadow-xl">
                <div class="flex items-center justify-between border-b border-border px-4 py-3">
                    <h2 id="member-table-column-panel-title" class="font-display text-lg font-semibold text-text">{{ __('membership.admin.members.configure_columns_label') }}</h2>
                    <button type="button" wire:click="closeColumnPanel"
                        class="border border-border px-2 py-1 text-sm font-semibold text-text hover:border-brand-primary hover:text-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        &times;
                    </button>
                </div>
                <div class="flex-1 overflow-y-auto px-4 py-4">
                    {{-- Basic Columns --}}
                    <div class="mb-5">
                        <h3 class="mb-3 text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.basic_columns_label') }}</h3>
                        <div class="space-y-2.5">
                            @foreach ([
                                'member' => __('membership.admin.members.table.member'),
                                'type' => __('membership.admin.members.table.type'),
                                'status' => __('membership.admin.members.table.status'),
                                'term' => __('membership.admin.members.table.term'),
                                'documents' => __('membership.admin.members.table.documents'),
                            ] as $key => $label)
                                <label class="flex items-center gap-2.5 text-sm text-text">
                                    <input type="checkbox" wire:model.live="visibleColumns.{{ $key }}"
                                        class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                                    {{ $label }}
                                </label>
                            @endforeach
                        </div>
                    </div>

                    {{-- Dynamic Registration Fields --}}
                    @if ($registrationFields->isNotEmpty())
                        <div class="border-t border-border pt-4">
                            <h3 class="mb-3 text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.registration_fields_heading') }}</h3>
                            <div class="space-y-2.5">
                                @foreach ($registrationFields as $field)
                                    <label class="flex items-center gap-2.5 text-sm text-text">
                                        <input type="checkbox" wire:model.live="visibleDynamicColumns.{{ $field->id }}"
                                            class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                                        {{ $field->localized('label') }}
                                        <span class="text-xs text-text-muted">({{ $field->field_type }})</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif

    @if ($showImportModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center px-4 py-6" role="dialog" aria-modal="true" aria-labelledby="member-table-import-modal-title" wire:keydown.escape.window="closeImportModal">
            <div class="absolute inset-0 bg-black/40" wire:click="closeImportModal"></div>
            <div class="relative z-10 w-full max-w-2xl bg-white p-6 shadow-xl" x-data x-trap.noscroll="true">
                <div class="flex items-center justify-between pb-4">
                    <h2 id="member-table-import-modal-title" class="font-display text-xl font-semibold text-text">{{ __('membership.admin.members.import.title') }}</h2>
                    <button type="button" wire:click="closeImportModal"
                        class="border border-border px-2 py-1 text-sm font-semibold text-text hover:border-brand-primary hover:text-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        ×
                    </button>
                </div>
                @livewire('admin.membership.member-import')
            </div>
        </div>
    @endif
</div>
