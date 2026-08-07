<div class="space-y-6">
    <div class="border border-border bg-white shadow-sm">
        {{-- Header: Title + Quick Toggles --}}
        <div class="flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="flex items-center gap-4">
                <span class="inline-flex items-center px-1 py-1.5 text-sm font-semibold border-b-2 border-brand-primary text-brand-primary">
                    {{ __('Bulk SMS') }}
                </span>
            </div>
            <div class="flex items-center gap-3">
                <label class="inline-flex items-center gap-2 text-sm text-text">
                    <input wire:model="withPhoneOnly" type="checkbox" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                    {{ __('messaging.sms.filters.with_phone_only') }}
                </label>
                <label class="inline-flex items-center gap-2 text-sm text-text">
                    <input wire:model="activeOnly" type="checkbox" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                    {{ __('messaging.sms.filters.active_only') }}
                </label>
                <button type="button"
                    wire:click="$toggle('showAdvancedFilters')"
                    class="inline-flex items-center gap-1.5 border border-border px-2.5 py-1.5 text-xs font-semibold text-text hover:border-brand-primary hover:text-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    {{ $showAdvancedFilters ? __('messaging.sms.filters.hide_advanced') : __('messaging.sms.filters.show_advanced') }}
                </button>
            </div>
        </div>

        <div class="border-t border-border"></div>

        @if (! $smsEnabled)
            <div class="border-b border-status-warning/30 bg-status-warning/10 px-4 py-3 text-sm text-status-warning">
                {{ __('messaging.sms.alerts.sms_disabled') }}
            </div>
        @endif

        {{-- Search --}}
        <div class="flex flex-wrap items-center justify-end gap-3 px-3 py-2">
            <input type="search" wire:model.debounce.400ms="search"
                placeholder="{{ __('messaging.sms.filters.search_placeholder') }}"
                class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-64">
        </div>

        <div class="border-t border-border"></div>

        {{-- Filters --}}
        <div class="grid gap-3 px-3 py-2 md:grid-cols-2">
            <div class="space-y-1">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('messaging.sms.filters.types') }}</label>
                <x-admin.multiselect wire:model="selectedTypes"
                    class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @foreach ($membershipTypes as $type)
                        <option value="{{ $type->id }}">
                            {{ app()->getLocale() === 'ne' && $type->name_ne ? $type->name_ne : $type->name_en }}
                        </option>
                    @endforeach
                </x-admin.multiselect>
                <p class="text-xs text-text-muted">{{ __('messaging.sms.filters.types_help') }}</p>
            </div>
            <div class="space-y-1">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('messaging.sms.filters.states') }}</label>
                <div class="mt-1 flex flex-wrap gap-2">
                    @foreach ($stateOptions as $stateKey => $label)
                        <label class="inline-flex items-center gap-2 border border-border px-3 py-1 text-xs text-text">
                            <input wire:model="selectedStates" type="checkbox" value="{{ $stateKey }}" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </div>
        </div>

        @if ($showAdvancedFilters)
            <div class="border-t border-dashed border-border/70 bg-surface px-3 py-3 text-xs text-text-muted">
                {{ __('messaging.sms.filters.advanced_help') }}
            </div>
        @endif

        <div class="border-t border-border"></div>

        {{-- Recipients Table --}}
        <div class="flex items-center justify-between border-b border-border px-4 py-3">
            <div>
                <h2 class="text-sm font-semibold text-text">{{ __('messaging.sms.recipient_table.title') }}</h2>
                <p class="text-xs text-text-muted">
                    {{ trans_choice('messaging.sms.recipient_table.count', $members->total(), ['count' => $members->total()]) }}
                </p>
            </div>
            <div class="flex items-center gap-3 text-xs text-text-muted">
                <button type="button"
                    wire:click="selectVisible({{ $members->pluck('user.id')->filter()->values()->toJson() }})"
                    class="text-brand-primary hover:underline disabled:text-text-muted disabled:no-underline"
                    @disabled($members->isEmpty())>
                    {{ __('messaging.sms.recipient_table.actions.select_page') }}
                </button>
                <button type="button"
                    wire:click="clearSelection"
                    class="hover:underline">
                    {{ __('messaging.sms.recipient_table.actions.clear_selection') }}
                </button>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('messaging.sms.recipient_table.columns.select') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('messaging.sms.recipient_table.columns.member') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('messaging.sms.recipient_table.columns.type') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('messaging.sms.recipient_table.columns.state') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('messaging.sms.recipient_table.columns.phone') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('messaging.sms.recipient_table.columns.email') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($members as $member)
                        @php
                            $user = $member->user;
                            $userId = $user?->id;
                            $isSelected = $userId ? in_array($userId, $selectedUserIds, true) : false;
                            $typeName = $member->membershipType
                                ? (app()->getLocale() === 'ne' && $member->membershipType->name_ne
                                    ? $member->membershipType->name_ne
                                    : $member->membershipType->name_en)
                                : '—';
                            $term = $member->currentMembershipTerm;
                            $statusKey = $term?->status ?? 'pending';
                            $statusLabel = $stateOptions[$statusKey] ?? $statusKey;
                        @endphp
                        <tr class="hover:bg-surface-alt/50">
                            <td class="px-4 py-3 align-top">
                                @if ($userId)
                                    <input type="checkbox"
                                        wire:click="toggleSelection({{ $userId }})"
                                        @checked($isSelected)
                                        class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                                @endif
                            </td>
                            <td class="px-4 py-3 align-top">
                                <div class="font-semibold text-text">{{ $user?->name ?? __('messaging.sms.recipient_table.anonymous') }}</div>
                                <div class="text-xs text-text-muted">{{ $member->member_code ?? '—' }}</div>
                            </td>
                            <td class="px-4 py-3 align-top text-text">{{ $typeName }}</td>
                            <td class="px-4 py-3 align-top">
                                <span class="inline-flex items-center px-2 py-1 text-xs font-semibold bg-surface-2 text-text-muted">
                                    {{ $statusLabel }}
                                </span>
                            </td>
                            <td class="px-4 py-3 align-top text-text">{{ $user?->phone ?? '—' }}</td>
                            <td class="px-4 py-3 align-top text-text">{{ $user?->email ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-admin.empty-state icon="ph-users" title="{{ __('messaging.sms.recipient_table.empty') }}" description="{{ __('Try adjusting your filters.') }}" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-border">
            <x-pagination.summary :paginator="$members" class="px-4 py-3" />
        </div>
    </div>

    {{-- Composer Section --}}
    <div class="grid gap-6 lg:grid-cols-[2fr_1fr]">
        <div class="border border-border bg-white p-4 shadow-sm space-y-4">
            <h2 class="text-sm font-semibold text-text">{{ __('messaging.sms.composer.title') }}</h2>
            <div class="border border-border/70 bg-surface px-3 py-2 text-xs text-text-muted">
                {{ trans_choice('messaging.sms.composer.selected_count', count($selectedUserIds), ['count' => count($selectedUserIds)]) }}
                <span class="mx-2 text-text-muted">•</span>
                {{ __('messaging.sms.composer.filtered_total', ['count' => $members->total()]) }}
            </div>
            <div class="grid gap-3 md:grid-cols-2">
                <label class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-text-muted">
                    <input type="radio" value="selected" wire:model="deliveryScope" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                    {{ __('messaging.sms.composer.scope_selected') }}
                </label>
                <label class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-text-muted">
                    <input type="radio" value="all" wire:model="deliveryScope" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                    {{ __('messaging.sms.composer.scope_all') }}
                </label>
            </div>
            <div>
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('messaging.sms.composer.message') }}</label>
                <textarea wire:model.defer="message"
                    rows="5"
                    class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                    placeholder="{{ __('messaging.sms.composer.placeholder') }}"></textarea>
                <p class="mt-1 text-xs text-text-muted">{{ __('messaging.sms.composer.placeholder_help') }}</p>
                @error('message')
                    <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="flex items-center justify-end gap-3">
                <button type="button"
                    wire:click="queueBatch"
                    @disabled(!$smsEnabled)
                    class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40 disabled:cursor-not-allowed disabled:opacity-60">
                    {{ __('messaging.sms.composer.queue_button') }}
                </button>
            </div>
        </div>

        <div class="space-y-4">
            <div class="border border-border bg-white p-4 shadow-sm">
                <h3 class="text-sm font-semibold text-text">{{ __('messaging.sms.preview.title') }}</h3>
                @php
                    $firstMember = $members->first();
                    $previewUser = $firstMember?->user;
                    $previewName = $previewUser?->name ?? __('messaging.sms.defaults.name');
                    $previewBody = str_replace('{{name}}', $previewName, $message ?: __('messaging.sms.preview.placeholder_preview'));
                @endphp
                <p class="mt-2 whitespace-pre-wrap border border-border/60 bg-surface px-3 py-3 text-sm text-text">
                    {{ $previewBody }}
                </p>
            </div>

            <div class="border border-border bg-white p-4 shadow-sm">
                <h3 class="text-sm font-semibold text-text">{{ __('messaging.sms.history.title') }}</h3>
                <ul class="mt-2 space-y-2 text-sm text-text">
                    @forelse ($recentBatches as $batch)
                        <li class="border border-border/60 px-3 py-2">
                            <div class="flex items-center justify-between">
                                <span class="font-semibold">#{{ $batch->id }}</span>
                                <span class="text-xs uppercase tracking-[0.2em] text-text-muted">{{ __('messaging.sms.history.status_'.$batch->status) }}</span>
                            </div>
                            <p class="mt-1 text-xs text-text-muted">
                                {{ __('messaging.sms.history.summary', [
                                    'total' => $batch->total_recipients,
                                    'sent' => $batch->sent_count,
                                    'failed' => $batch->failed_count,
                                    'skipped' => $batch->skipped_count,
                                ]) }}
                            </p>
                            <p class="mt-1 text-xs text-text-muted">
                                {{ __('messaging.sms.history.created_by', [
                                    'name' => $batch->creator?->name ?? __('messaging.sms.history.unknown_actor'),
                                    'date' => optional($batch->created_at)?->format('Y-m-d H:i'),
                                ]) }}
                            </p>
                        </li>
                    @empty
                        <li class="text-xs text-text-muted">{{ __('messaging.sms.history.empty') }}</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</div>
