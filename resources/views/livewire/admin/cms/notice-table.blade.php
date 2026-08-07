<div>
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('notices.admin.filters.search_placeholder')" class="mb-3" />
        <div class="am-caption">{{ trans_choice(':count notice|:count notices', $notices->total(), ['count' => $notices->total()]) }}</div>
        @if ($notices->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($notices as $mNotice)
                    @php
                        $mStatus = $mNotice->publish_status;
                        $mVariant = match ($mStatus) {
                            'published' => 'success',
                            'archived' => 'muted',
                            default => 'info',
                        };
                        $mPriority = __('notices.admin.priority.' . ($mNotice->priority ?? 'normal'));
                        $mDate = $mNotice->scheduled_for && $mNotice->scheduled_for->isFuture()
                            ? __('notices.admin.table.scheduled_for', ['date' => $mNotice->scheduled_for->format('Y-m-d H:i')])
                            : (optional($mNotice->published_at)?->format('Y-m-d') ?? null);
                        $mSub = trim($mPriority . ($mDate ? ' · ' . $mDate : ''));
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.cms.notices.edit', $mNotice)"
                        :title="$mNotice->localizedTitle(app()->getLocale())"
                        :subtitle="$mSub"
                        :status="$mVariant"
                        :status-label="__('notices.admin.status.'.$mStatus)" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-megaphone text-3xl"></i>
                    <p class="text-sm">{{ __('No notices found') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): toolbar, filters, table --}}
    <div class="hidden md:block">
    {{-- Search --}}
    <div class="admin-toolbar flex flex-wrap items-center justify-end gap-3 px-3 py-2">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('notices.admin.filters.search_placeholder') }}"
            class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-64">
    </div>

    <div class="border-t border-border"></div>

    {{-- Filters --}}
    <div class="grid gap-3 px-3 py-2 md:grid-cols-2 lg:grid-cols-4">
        <div class="space-y-1">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.filters.channel') }}</label>
            <x-admin.select wire:model.live.debounce.150ms="channel"
                class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="all">{{ __('notices.admin.filters.channel_all') }}</option>
                <option value="in_app">{{ __('notices.admin.channels.in_app') }}</option>
                <option value="push">{{ __('notices.admin.channels.push') }}</option>
                <option value="sms">{{ __('notices.admin.channels.sms') }}</option>
                <option value="email">{{ __('notices.admin.channels.email') }}</option>
            </x-admin.select>
        </div>
        <div class="space-y-1">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.filters.validity') }}</label>
            <x-admin.select wire:model.live.debounce.150ms="validity"
                class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="current">{{ __('notices.admin.filters.valid_current') }}</option>
                <option value="future">{{ __('notices.admin.filters.valid_future') }}</option>
                <option value="expired">{{ __('notices.admin.filters.valid_expired') }}</option>
                <option value="all">{{ __('notices.admin.filters.valid_all') }}</option>
            </x-admin.select>
        </div>
        <div class="space-y-1">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.filters.membership_status') }}</label>
            <x-admin.select wire:model.live.debounce.150ms="membershipStatus"
                class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="">{{ __('notices.admin.filters.membership_status_all') }}</option>
                @foreach ($membershipStatusOptions as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </x-admin.select>
        </div>
        <div class="space-y-1">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.filters.user') }}</label>
            <input type="number" min="1" wire:model.live.debounce.500ms="userId" placeholder="{{ __('notices.admin.filters.user_placeholder') }}"
                class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
        </div>
    </div>

    <div class="border-t border-border"></div>

    {{-- Table --}}
    <div class="relative overflow-x-auto">
        <div wire:loading.flex wire:target="search,channel,validity,membershipStatus,userId,gotoPage,nextPage,previousPage" class="absolute inset-0 z-10 items-center justify-center bg-white/60">
            <svg class="h-5 w-5 animate-spin text-brand-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
            </svg>
        </div>
        <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
            <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                <tr>
                    <th class="px-4 py-3 text-left">{{ __('notices.admin.table.title') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('notices.admin.table.status') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('notices.admin.table.validity') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('notices.admin.table.delivery') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('notices.admin.table.audience') }}</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                @forelse ($notices as $notice)
                    <tr class="hover:bg-surface-alt/50" id="notice-{{ $notice->id }}">
                        <td data-label="{{ __('notices.admin.table.title') }}" class="px-4 py-3 align-top">
                            <div class="font-semibold text-text">{{ $notice->localizedTitle(app()->getLocale()) }}</div>
                            <div class="text-xs text-text-muted line-clamp-2">{{ \Illuminate\Support\Str::limit(strip_tags($notice->localizedBody(app()->getLocale())), 120) }}</div>
                            <div class="mt-2 flex flex-wrap gap-2">
                                @php
                                    $channelChips = collect([
                                        'in_app' => ($notice->channel_mask & 1) === 1,
                                        'push' => ($notice->channel_mask & 2) === 2,
                                        'sms' => ($notice->channel_mask & 4) === 4,
                                        'email' => ($notice->channel_mask & 8) === 8,
                                    ])->filter();
                                @endphp
                                @foreach ($channelChips as $channel => $value)
                                    <span class="inline-flex items-center gap-1 bg-surface-2 px-2 py-1 text-[11px] text-text-muted">
                                        <i class="ph {{ [
                                            'in_app' => 'ph-megaphone-simple',
                                            'push' => 'ph-bell-ringing',
                                            'sms' => 'ph-chat-circle-text',
                                            'email' => 'ph-envelope-simple',
                                        ][$channel] ?? 'ph-broadcast' }} text-xs"></i>
                                        {{ __('notices.admin.channels.' . $channel) }}
                                    </span>
                                @endforeach
                                <span class="inline-flex items-center gap-1 bg-brand-primary/10 px-2 py-1 text-[11px] text-brand-primary">
                                    <i class="ph ph-globe-hemisphere-east text-xs"></i>
                                    {{ __('notices.admin.environments.' . ($notice->delivery_environment ?? 'production')) }}
                                </span>
                                <span class="inline-flex items-center gap-1 bg-status-warning/10 px-2 py-1 text-[11px] text-status-warning">
                                    <i class="ph ph-flag-banner text-xs"></i>
                                    {{ __('notices.admin.priority.' . ($notice->priority ?? 'normal')) }}
                                </span>
                            </div>
                        </td>
                        <td data-label="{{ __('notices.admin.table.status') }}" class="px-4 py-3 align-top">
                            <x-admin.status-badge :status="$notice->publish_status" :label="__('notices.admin.status.'.$notice->publish_status)" />
                        </td>
                        <td data-label="{{ __('notices.admin.table.validity') }}" class="px-4 py-3 align-top text-xs text-text-muted">
                            <div>{{ optional($notice->valid_from)?->format('Y-m-d H:i') ?? '—' }}</div>
                            <div>→ {{ optional($notice->valid_to)?->format('Y-m-d H:i') ?? __('notices.admin.table.valid_open') }}</div>
                        </td>
                        <td data-label="{{ __('notices.admin.table.delivery') }}" class="px-4 py-3 align-top text-xs text-text-muted">
                            <div>
                                {{ __('notices.admin.table.published_at') }}:
                                {{ optional($notice->published_at)?->format('Y-m-d H:i') ?? '—' }}
                            </div>
                            @if ($notice->scheduled_for && $notice->scheduled_for->isFuture())
                                <div class="mt-1 inline-flex items-center gap-1 bg-status-warning/10 px-2 py-1 text-[11px] font-semibold text-status-warning">
                                    <i class="ph ph-clock-countdown text-xs"></i>
                                    {{ __('notices.admin.table.scheduled_for', ['date' => $notice->scheduled_for->format('Y-m-d H:i')]) }}
                                </div>
                            @elseif ($notice->scheduled_for && $notice->scheduled_for->isPast())
                                <div class="mt-1 text-[11px] text-text-muted flex items-center gap-1">
                                    <i class="ph ph-clock text-xs"></i>
                                    {{ __('notices.admin.table.scheduled_for', ['date' => $notice->scheduled_for->format('Y-m-d H:i')]) }}
                                </div>
                            @endif
                        </td>
                        <td data-label="{{ __('notices.admin.table.audience') }}" class="px-4 py-3 align-top text-xs text-text-muted">
                            @php
                                $snapshot = $notice->audience_snapshot ?? [];
                                $isBroadcast = $snapshot['broadcast'] ?? false;
                            @endphp
                            @if ($isBroadcast || empty($snapshot))
                                <span class="inline-flex items-center gap-1 bg-surface-2 px-2 py-1 text-[11px] text-text-muted">
                                    <i class="ph ph-users-three text-xs"></i>
                                    {{ __('notices.admin.filters.audience_broadcast') }}
                                </span>
                            @else
                                <div class="flex flex-wrap gap-2">
                                    @if (!empty($snapshot['membership_status']))
                                        @foreach ((array) $snapshot['membership_status'] as $status)
                                            <span class="inline-flex items-center gap-1 bg-brand-primary/10 px-2 py-1 text-[11px] text-brand-primary">
                                                <i class="ph ph-identification-card text-xs"></i>
                                                {{ $membershipStatusOptions[$status] ?? ucfirst($status) }}
                                            </span>
                                        @endforeach
                                    @endif
                                    @if (!empty($snapshot['membership_type_ids']))
                                        @foreach ((array) $snapshot['membership_type_ids'] as $typeId)
                                            @php
                                                $label = collect($membershipTypeOptions)->firstWhere('id', (int) $typeId);
                                            @endphp
                                            <span class="inline-flex items-center gap-1 bg-status-success/10 px-2 py-1 text-[11px] text-status-success">
                                                <i class="ph ph-tag-chevron text-xs"></i>
                                                {{ $label['name'] ?? __('notices.admin.fields.unnamed_membership_type', ['id' => $typeId]) }}
                                            </span>
                                        @endforeach
                                    @endif
                                    @if (!empty($snapshot['account_source']))
                                        @foreach ((array) $snapshot['account_source'] as $source)
                                            <span class="inline-flex items-center gap-1 bg-brand-secondary/10 px-2 py-1 text-[11px] text-brand-secondary">
                                                <i class="ph ph-faders-horizontal text-xs"></i>
                                                {{ __('notices.admin.fields.account_source_options.' . $source) }}
                                            </span>
                                        @endforeach
                                    @endif
                                    @if (array_key_exists('member_is_active', $snapshot))
                                        <span class="inline-flex items-center gap-1 bg-brand-secondary/10 px-2 py-1 text-[11px] text-brand-secondary">
                                            <i class="ph ph-user-circle text-xs"></i>
                                            {{ $snapshot['member_is_active'] ? __('notices.admin.fields.audience_active_only') : __('notices.admin.fields.audience_inactive_only') }}
                                        </span>
                                    @endif
                                    @if (array_key_exists('member_is_lifetime', $snapshot))
                                        <span class="inline-flex items-center gap-1 bg-status-success/10 px-2 py-1 text-[11px] text-status-success">
                                            <i class="ph ph-infinity text-xs"></i>
                                            {{ $snapshot['member_is_lifetime'] ? __('notices.admin.fields.audience_lifetime_only') : __('notices.admin.fields.audience_non_lifetime_only') }}
                                        </span>
                                    @endif
                                    @if (!empty($snapshot['preferred_locales']))
                                        @foreach ((array) $snapshot['preferred_locales'] as $locale)
                                            <span class="inline-flex items-center gap-1 bg-surface-alt px-2 py-1 text-[11px] text-text-muted">
                                                <i class="ph ph-translate text-xs"></i>
                                                {{ __('notices.admin.fields.locale_options.' . $locale) }}
                                            </span>
                                        @endforeach
                                    @endif
                                    @if (!empty($snapshot['expiring_within_days']))
                                        <span class="inline-flex items-center gap-1 bg-status-warning/10 px-2 py-1 text-[11px] text-status-warning">
                                            <i class="ph ph-calendar-x text-xs"></i>
                                            {{ __('notices.admin.fields.audience_expiring_option', ['days' => $snapshot['expiring_within_days']]) }}
                                        </span>
                                    @endif
                                    @if (!empty($snapshot['missing_documents']))
                                        <span class="inline-flex items-center gap-1 bg-status-danger/10 px-2 py-1 text-[11px] text-status-danger">
                                            <i class="ph ph-warning-circle text-xs"></i>
                                            {{ __('notices.admin.fields.audience_missing_documents_label') }}
                                        </span>
                                    @endif
                                    @if (!empty($snapshot['include_admins']))
                                        <span class="inline-flex items-center gap-1 bg-brand-primary/10 px-2 py-1 text-[11px] text-brand-primary">
                                            <i class="ph ph-identification-badge text-xs"></i>
                                            {{ __('notices.admin.fields.audience_include_admins_label') }}
                                        </span>
                                    @endif
                                </div>
                            @endif
                        </td>
                        <td data-actions class="px-4 py-3 align-top text-right">
                            <div class="flex items-center justify-end gap-2 text-xs font-semibold">
                                <a href="{{ route('admin.cms.notices.edit', $notice) }}" class="text-brand-primary hover:underline">{{ __('notices.admin.actions.edit') }}</a>
                                @if ($notice->publish_status === 'draft')
                                    <button type="button" wire:click="publish({{ $notice->id }})" class="text-status-success hover:underline">{{ __('notices.admin.actions.publish') }}</button>
                                @elseif ($notice->publish_status === 'published')
                                    <button type="button" wire:click="archive({{ $notice->id }})" wire:confirm="{{ __('common.confirm_archive') }}" class="text-status-warning hover:underline">{{ __('notices.admin.actions.archive') }}</button>
                                @elseif ($notice->publish_status === 'archived')
                                    <button type="button" wire:click="markDraft({{ $notice->id }})" class="text-text-muted hover:underline">{{ __('notices.admin.actions.restore_draft') }}</button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            <x-admin.empty-state icon="ph-megaphone" title="No notices found" description="Try adjusting your filters." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    </div>{{-- /desktop (hidden md:block) --}}

    <div class="border-t border-border">
        <x-pagination.summary :paginator="$notices" class="px-4 py-3" />
    </div>
</div>
