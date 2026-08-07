<div class="space-y-6">
    <header class="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
        <div></div>
        <div class="flex flex-wrap items-center gap-3">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted" for="notice-report-search">{{ __('notices.admin.delivery_report.search_label') }}</label>
                <input id="notice-report-search" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('notices.admin.delivery_report.search_placeholder') }}" class="mt-1 w-64 max-w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted" for="notice-report-status">{{ __('notices.admin.delivery_report.status_filter') }}</label>
                <x-admin.select id="notice-report-status" wire:model.live.debounce.150ms="status" class="mt-1 w-40 max-w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('notices.admin.delivery_report.status_all') }}</option>
                    <option value="draft">{{ __('notices.admin.status.draft') }}</option>
                    <option value="published">{{ __('notices.admin.status.published') }}</option>
                    <option value="archived">{{ __('notices.admin.status.archived') }}</option>
                </x-admin.select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted" for="notice-report-channel">{{ __('notices.admin.delivery_report.channel_filter') }}</label>
                <x-admin.select id="notice-report-channel" wire:model.live.debounce.150ms="channel" class="mt-1 w-40 max-w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="all">{{ __('notices.admin.delivery_report.channel_all') }}</option>
                    <option value="in_app">{{ __('notices.admin.channels.in_app') }}</option>
                    <option value="push">{{ __('notices.admin.channels.push') }}</option>
                    <option value="sms">{{ __('notices.admin.channels.sms') }}</option>
                    <option value="email">{{ __('notices.admin.channels.email') }}</option>
                </x-admin.select>
            </div>
        </div>
    </header>

    <section class=" border border-border bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.delivery_report.notice') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.delivery_report.timeline') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.delivery_report.jobs') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.delivery_report.recipients') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.delivery_report.channels') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.delivery_report.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($rows as $row)
                        @php
                            /** @var \App\Models\Notice $notice */
                            $notice = $row['notice'];
                            $jobStats = $row['job_stats'];
                            $recipientStats = $row['recipient_stats'];
                        @endphp
                        <tr>
                            <td class="px-4 py-4 align-top">
                                <div class="font-semibold text-text">{{ $notice->localizedTitle(app()->getLocale()) }}</div>
                                <div class="mt-1 text-xs text-text-muted">{{ \Illuminate\Support\Str::limit(strip_tags($notice->localizedBody(app()->getLocale()) ?? ''), 120) }}</div>
                                <div class="mt-2 flex flex-wrap gap-2 text-[11px] text-text-muted">
                                    <span class="inline-flex items-center gap-1 bg-surface-2 px-2 py-1">
                                        <i class="ph ph-megaphone-simple text-xs"></i>
                                        {{ __('notices.admin.fields.priority') }}: {{ __('notices.admin.priority.' . $notice->priority) }}
                                    </span>
                                    <span class="inline-flex items-center gap-1 bg-surface-2 px-2 py-1">
                                        <i class="ph ph-broadcast text-xs"></i>
                                        {{ __('notices.admin.channels.in_app') }}
                                    </span>
                                </div>
                            </td>
                            <td class="px-4 py-4 align-top text-xs text-text-muted">
                                <div>{{ __('notices.admin.delivery_report.published_at', ['date' => optional($notice->published_at)->toDayDateTimeString() ?? '—']) }}</div>
                                <div>{{ __('notices.admin.delivery_report.scheduled_for', ['date' => optional($notice->scheduled_for)->toDayDateTimeString() ?? __('notices.admin.delivery_report.schedule_now')]) }}</div>
                                <div>{{ __('notices.admin.delivery_report.valid_window', ['from' => optional($notice->valid_from)->toDayDateTimeString() ?? '—', 'to' => optional($notice->valid_to)->toDayDateTimeString() ?? '—']) }}</div>
                            </td>
                            <td class="px-4 py-4 align-top">
                                <div class="space-y-3 text-xs text-text-muted">
                                    <dl class="space-y-1">
                                        <div class="flex items-center justify-between gap-3">
                                            <dt>{{ __('notices.admin.delivery_report.jobs_queued') }}</dt>
                                            <dd class="font-semibold text-text">{{ $jobStats['queued'] }}</dd>
                                        </div>
                                        <div class="flex items-center justify-between gap-3">
                                            <dt>{{ __('notices.admin.delivery_report.jobs_succeeded') }}</dt>
                                            <dd class="font-semibold text-status-success">{{ $jobStats['succeeded'] }}</dd>
                                        </div>
                                        <div class="flex items-center justify-between gap-3">
                                            <dt>{{ __('notices.admin.delivery_report.jobs_failed') }}</dt>
                                            <dd class="font-semibold text-status-danger">{{ $jobStats['failed'] }}</dd>
                                        </div>
                                    </dl>

                                    @if (! empty($row['environment_stats']))
                                        <div>
                                            <p class="mb-1 font-semibold uppercase tracking-wide text-[11px] text-text">{{ __('notices.admin.delivery_report.environment_summary') }}</p>
                                            <ul class="space-y-1">
                                                @foreach ($row['environment_stats'] as $env => $stats)
                                                    <li class="flex items-center justify-between gap-3 bg-surface px-2 py-1">
                                                        <span class="font-medium">{{ __('notices.admin.environments.' . $env) }}</span>
                                                        <span class="text-[11px] text-text-muted">
                                                            {{ $stats['succeeded'] }} {{ __('notices.admin.delivery_report.jobs_succeeded') }} • {{ $stats['failed'] }} {{ __('notices.admin.delivery_report.jobs_failed') }}
                                                        </span>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    @endif

                                    @if (! empty($row['job_logs']))
                                        <div>
                                            <p class="mb-1 font-semibold uppercase tracking-wide text-[11px] text-text">{{ __('notices.admin.delivery_report.log_details') }}</p>
                                            <div class="space-y-2">
                                                @foreach ($row['job_logs'] as $log)
                                                    <div class=" border border-border bg-surface px-3 py-2">
                                                        <div class="flex items-center justify-between text-[11px] font-semibold text-text">
                                                            <span>{{ \Illuminate\Support\Str::title($log['channel']) }}</span>
                                                            <span class="uppercase">{{ \Illuminate\Support\Str::upper($log['status']) }}</span>
                                                        </div>
                                                        <div class="mt-1 text-[11px] text-text-muted">
                                                            <span>{{ __('notices.admin.environments.' . $log['environment']) }}</span>
                                                            @if ($log['last_attempt_at'])
                                                                • <span>{{ \Carbon\Carbon::parse($log['last_attempt_at'])->toDayDateTimeString() }}</span>
                                                            @endif
                                                            @if (! empty($log['error_message']))
                                                                <span class="block text-status-danger">{{ $log['error_message'] }}</span>
                                                            @endif
                                                        </div>
                                                        @php
                                                            $attemptsLog = $log['log_context']['attempts_log'] ?? [];
                                                        @endphp
                                                        @if (! empty($attemptsLog))
                                                            <ul class="mt-2 space-y-1 text-[11px] text-text-muted">
                                                                @foreach ($attemptsLog as $attempt)
                                                                    <li class=" border border-dashed border-border px-2 py-1">
                                                                        <span class="font-semibold">#{{ $attempt['attempt'] }}</span>
                                                                        <span class="uppercase">{{ \Illuminate\Support\Str::upper($attempt['status']) }}</span>
                                                                        @if (! empty($attempt['timestamp']))
                                                                            • {{ \Carbon\Carbon::parse($attempt['timestamp'])->toDayDateTimeString() }}
                                                                        @endif
                                                                        @if (! empty($attempt['entries']))
                                                                            • {{ count($attempt['entries']) }} {{ __('notices.admin.delivery_report.recipients_total') }}
                                                                        @endif
                                                                    </li>
                                                                @endforeach
                                                            </ul>
                                                        @endif
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-4 align-top">
                                <dl class="space-y-1 text-xs text-text-muted">
                                    <div class="flex items-center justify-between gap-3">
                                        <dt>{{ __('notices.admin.delivery_report.recipients_total') }}</dt>
                                        <dd class="font-semibold text-text">{{ $recipientStats['total'] }}</dd>
                                    </div>
                                    <div class="flex items-center justify-between gap-3">
                                        <dt>{{ __('notices.admin.delivery_report.recipients_queued') }}</dt>
                                        <dd class="font-semibold text-status-warning">{{ $recipientStats['queued'] }}</dd>
                                    </div>
                                    <div class="flex items-center justify-between gap-3">
                                        <dt>{{ __('notices.admin.delivery_report.recipients_sent') }}</dt>
                                        <dd class="font-semibold text-status-success">{{ $recipientStats['sent'] }}</dd>
                                    </div>
                                    <div class="flex items-center justify-between gap-3">
                                        <dt>{{ __('notices.admin.delivery_report.recipients_failed') }}</dt>
                                        <dd class="font-semibold text-status-danger">{{ $recipientStats['failed'] }}</dd>
                                    </div>
                                </dl>
                            </td>
                            <td class="px-4 py-4 align-top">
                                <dl class="space-y-1 text-xs text-text-muted">
                                    <div class="flex items-center justify-between gap-3">
                                        <dt>{{ __('notices.admin.channels.in_app') }}</dt>
                                        <dd class="font-semibold text-text">{{ $row['channel_stats']['in_app'] }}</dd>
                                    </div>
                                    <div class="flex items-center justify-between gap-3">
                                        <dt>{{ __('notices.admin.channels.push') }}</dt>
                                        <dd class="font-semibold text-text">{{ $row['channel_stats']['push'] }}</dd>
                                    </div>
                                    <div class="flex items-center justify-between gap-3">
                                        <dt>{{ __('notices.admin.channels.sms') }}</dt>
                                        <dd class="font-semibold text-text">{{ $row['channel_stats']['sms'] }}</dd>
                                    </div>
                                    <div class="flex items-center justify-between gap-3">
                                        <dt>{{ __('notices.admin.channels.email') }}</dt>
                                        <dd class="font-semibold text-text">{{ $row['channel_stats']['email'] }}</dd>
                                    </div>
                                </dl>
                            </td>
                            <td class="px-4 py-4 align-top">
                                <div class="flex flex-col gap-2">
                                    <a href="{{ route('admin.cms.notices.edit', $notice) }}" class="btn-secondary text-xs">{{ __('notices.admin.actions.edit') }}</a>
                                    <a href="{{ route('admin.notices.index', ['tab' => 'notices']) }}#notice-{{ $notice->id }}" class="text-xs font-semibold text-brand-primary hover:underline">{{ __('notices.admin.delivery_report.view_source') }}</a>
                                    <button type="button" wire:click="retryDispatch({{ $notice->id }})" class="btn text-xs font-semibold text-text">{{ __('notices.admin.delivery_report.retry') }}</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-sm text-text-muted">{{ __('notices.admin.delivery_report.empty_state') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-border px-4 py-3">
            {{ $pagination->links() }}
        </div>
    </section>
</div>
