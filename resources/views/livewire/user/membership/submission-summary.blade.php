<div class="space-y-6">
    @if ($request)
        {{-- Submission status --}}
        <section class="rounded-2xl border border-border bg-white p-6 shadow-sm">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-lg font-semibold text-text">
                        {{ __('membership.submission_summary.status_heading') }}
                    </h2>
                    @if ($membershipTypeName)
                        <p class="mt-1 text-sm text-text-muted">
                            {{ __('membership.submission_summary.type_label') }}: {{ $membershipTypeName }}
                        </p>
                    @endif
                </div>
                <span class="inline-flex w-fit items-center rounded-full px-4 py-1 text-xs font-semibold uppercase tracking-wide {{ $statusBadgeClass }}">
                    {{ __('membership.status.' . $request->status) }}
                </span>
            </div>

            <dl class="mt-5 grid gap-4 sm:grid-cols-2">
                <div class="flex items-center justify-between gap-4">
                    <dt class="text-sm text-text-muted">{{ __('membership.submission_summary.payment_status_label') }}</dt>
                    <dd class="text-sm font-medium text-text">{{ __('membership.payment_status.' . $request->payment_status) }}</dd>
                </div>
                @if ($request->submitted_at)
                    <div class="flex items-center justify-between gap-4">
                        <dt class="text-sm text-text-muted">{{ __('membership.submission_summary.submitted_at_label') }}</dt>
                        <dd class="text-sm font-medium text-text">{{ $request->submitted_at->format('Y-m-d') }}</dd>
                    </div>
                @endif
            </dl>

            @if ($request->status === 'needs_more_info' && filled($request->needs_more_info_reason))
                <div class="mt-5 rounded-xl border border-status-warning/30 bg-status-warning/10 p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-status-warning">
                        {{ __('membership.submission_summary.needs_more_info_label') }}
                    </p>
                    <p class="mt-1 text-sm text-text">{{ $request->needs_more_info_reason }}</p>
                </div>
            @endif

            @if (filled($request->review_notes))
                <div class="mt-3 rounded-xl border border-border bg-surface p-4">
                    <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('membership.submission_summary.review_notes_label') }}
                    </p>
                    <p class="mt-1 text-sm text-text">{{ $request->review_notes }}</p>
                </div>
            @endif

            @if ($request->status === 'approved')
                <div class="mt-5 rounded-xl border border-status-success/30 bg-status-success/10 p-4 text-sm text-status-success">
                    {{ __('membership.submission_summary.approved_note') }}
                </div>
            @endif
        </section>

        {{-- Submitted custom registration field values --}}
        @if (! empty($fields))
            <section class="rounded-2xl border border-border bg-white p-6 shadow-sm">
                <h2 class="text-lg font-semibold text-text">
                    {{ __('membership.submission_summary.details_heading') }}
                </h2>
                <p class="mt-1 text-sm text-text-muted">
                    {{ __('membership.submission_summary.details_subtitle') }}
                </p>
                <dl class="mt-4 grid gap-4 sm:grid-cols-2">
                    @foreach ($fields as $field)
                        <div class="rounded-xl border border-border bg-surface p-4">
                            <dt class="text-xs uppercase tracking-wide text-text-muted">
                                {{ $field['label_en'] }}
                                @if (! empty($field['label_ne']))
                                    <span class="normal-case">/ {{ $field['label_ne'] }}</span>
                                @endif
                            </dt>
                            @if (! empty($field['links']))
                                <dd class="mt-2 space-y-2">
                                    @foreach ($field['links'] as $link)
                                        <div class="flex items-center gap-3">
                                            @if ($link['kind'] === 'image')
                                                <a href="{{ $link['preview_url'] }}" target="_blank" rel="noopener" class="inline-block shrink-0">
                                                    <img src="{{ $link['preview_url'] }}" alt="{{ $link['name'] }}"
                                                        class="h-14 w-14 border border-border bg-white object-cover" />
                                                </a>
                                            @endif
                                            <a href="{{ $link['download_url'] }}"
                                                class="inline-flex items-center gap-2 text-sm font-medium text-brand-primary hover:underline">
                                                {{ $link['name'] }}
                                            </a>
                                        </div>
                                    @endforeach
                                </dd>
                            @else
                                <dd class="mt-1 text-sm font-medium text-text">{{ $field['value'] }}</dd>
                            @endif
                        </div>
                    @endforeach
                </dl>
            </section>
        @endif
    @else
        {{-- Graceful empty state --}}
        <section class="rounded-2xl border border-dashed border-border bg-white/60 p-6 text-center shadow-sm">
            <p class="text-sm text-text-muted">
                {{ __('membership.submission_summary.empty') }}
            </p>
        </section>
    @endif
</div>
