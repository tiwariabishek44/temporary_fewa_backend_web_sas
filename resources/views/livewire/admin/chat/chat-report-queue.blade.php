@php
    $canManage = \App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'chats.manage');
@endphp
<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <div class="am-caption">{{ trans_choice(':count report|:count reports', $reports->total(), ['count' => $reports->total()]) }}</div>

        @if ($reports->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($reports as $report)
                    @php
                        $mVariant = match ($report->status) {
                            'pending' => 'warning',
                            'reviewed' => 'info',
                            'actioned' => 'danger',
                            'dismissed' => 'muted',
                            default => 'muted',
                        };
                        $mReporter = optional($report->reporter)->name ?? __('chat.reports.unknown_user');
                        if ($report->chat_message_id) {
                            $mTarget = optional($report->message)->body ?? __('chat.reports.message_deleted');
                        } else {
                            $mTarget = optional($report->reportedUser)->name ?? __('chat.reports.unknown_user');
                        }
                        $mDate = optional($report->created_at)->format('Y-m-d H:i');
                        $mSub = trim($report->reason.' · '.$mDate);
                    @endphp
                    <x-admin.mobile.list-row
                        :title="$mReporter"
                        :subtitle="$mSub"
                        :status="$mVariant"
                        :status-label="__('chat.reports.statuses.' . $report->status)"
                        :chevron="false" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-flag text-3xl"></i>
                    <p class="text-sm">{{ __('chat.reports.empty') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+) --}}
    <div class="hidden md:block border border-border bg-white shadow-sm">
        {{-- Header --}}
        <div class="flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <span class="inline-flex items-center px-1 py-1.5 text-sm font-semibold border-b-2 border-brand-primary text-brand-primary">
                {{ __('chat.reports.title') }}
            </span>
        </div>

        <div class="border-t border-border"></div>

        {{-- Status filter --}}
        <div class="admin-toolbar flex flex-wrap items-center justify-end gap-3 px-3 py-2">
            <x-admin.select wire:model.live="filterStatus"
                class="border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="">{{ __('chat.reports.filters.all_statuses') }}</option>
                <option value="pending">{{ __('chat.reports.statuses.pending') }}</option>
                <option value="reviewed">{{ __('chat.reports.statuses.reviewed') }}</option>
                <option value="actioned">{{ __('chat.reports.statuses.actioned') }}</option>
                <option value="dismissed">{{ __('chat.reports.statuses.dismissed') }}</option>
            </x-admin.select>
        </div>

        <div class="border-t border-border"></div>

        {{-- Table --}}
        <div class="relative overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('chat.reports.columns.target') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('chat.reports.columns.reporter') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('chat.reports.columns.reason') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('chat.reports.columns.status') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('chat.reports.columns.created_at') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('chat.reports.columns.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($reports as $report)
                        <tr class="hover:bg-surface-alt/50">
                            {{-- Target: reported message body OR reported user --}}
                            <td data-label="{{ __('chat.reports.columns.target') }}" class="px-4 py-3 align-top">
                                @if ($report->chat_message_id)
                                    <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium bg-brand-primary/10 text-brand-primary">
                                        {{ __('chat.reports.target.message') }}
                                    </span>
                                    <div class="mt-1 max-w-xs truncate text-text" title="{{ optional($report->message)->body }}">
                                        {{ optional($report->message)->body ?? __('chat.reports.message_deleted') }}
                                    </div>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium bg-status-danger/10 text-status-danger">
                                        {{ __('chat.reports.target.user') }}
                                    </span>
                                    <div class="mt-1 text-text">
                                        {{ optional($report->reportedUser)->name ?? __('chat.reports.unknown_user') }}
                                    </div>
                                @endif
                            </td>

                            <td data-label="{{ __('chat.reports.columns.reporter') }}" class="px-4 py-3 align-top text-text">
                                {{ optional($report->reporter)->name ?? __('chat.reports.unknown_user') }}
                            </td>

                            <td data-label="{{ __('chat.reports.columns.reason') }}" class="px-4 py-3 align-top text-text-muted">
                                <div class="max-w-xs whitespace-pre-line">{{ $report->reason }}</div>
                            </td>

                            <td data-label="{{ __('chat.reports.columns.status') }}" class="px-4 py-3 align-top">
                                <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium
                                    @switch($report->status)
                                        @case('pending') bg-status-warning/10 text-status-warning @break
                                        @case('reviewed') bg-brand-primary/10 text-brand-primary @break
                                        @case('actioned') bg-status-danger/10 text-status-danger @break
                                        @default bg-surface text-text-muted
                                    @endswitch">
                                    {{ __('chat.reports.statuses.' . $report->status) }}
                                </span>
                            </td>

                            <td data-label="{{ __('chat.reports.columns.created_at') }}" class="px-4 py-3 align-top text-right text-text-muted">
                                {{ optional($report->created_at)->format('Y-m-d H:i') }}
                            </td>

                            <td data-label="{{ __('chat.reports.columns.actions') }}" class="px-4 py-3 align-top text-right">
                                @if ($canManage && $report->status === 'pending')
                                    <div class="flex flex-wrap justify-end gap-2">
                                        {{-- AC-UGC-6: remove the reported message (message-level reports only). --}}
                                        @if ($report->chat_message_id)
                                            <button type="button" wire:click="deleteReportedMessage({{ $report->id }})"
                                                wire:confirm="{{ __('chat.reports.actions.remove_message') }}?"
                                                class="border border-status-danger/40 px-2 py-1 text-xs text-status-danger hover:bg-status-danger/10">
                                                {{ __('chat.reports.actions.remove_message') }}
                                            </button>
                                        @endif
                                        {{-- AC-UGC-6: ban the offending user from chat. --}}
                                        <button type="button" wire:click="banReportedUser({{ $report->id }})"
                                            wire:confirm="{{ __('chat.reports.actions.ban_user') }}?"
                                            class="border border-status-danger/40 px-2 py-1 text-xs text-status-danger hover:bg-status-danger/10">
                                            {{ __('chat.reports.actions.ban_user') }}
                                        </button>
                                        <button type="button" wire:click="markReviewed({{ $report->id }})"
                                            class="border border-border px-2 py-1 text-xs text-text hover:bg-surface-alt">
                                            {{ __('chat.reports.actions.mark_reviewed') }}
                                        </button>
                                        <button type="button" wire:click="dismiss({{ $report->id }})"
                                            class="border border-border px-2 py-1 text-xs text-text-muted hover:bg-surface-alt">
                                            {{ __('chat.reports.actions.dismiss') }}
                                        </button>
                                    </div>
                                @else
                                    <span class="text-xs text-text-muted">
                                        @if ($report->reviewer)
                                            {{ __('chat.reports.reviewed_by', ['name' => $report->reviewer->name]) }}
                                        @else
                                            &mdash;
                                        @endif
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-text-muted">
                                {{ __('chat.reports.empty') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    </div>

    <div class="border-t border-border px-3 py-2">
        {{ $reports->links() }}
    </div>
</div>
