<div class="space-y-6">
    {{-- Header --}}
    <div class="border border-border bg-white shadow-sm">
        <div class="flex items-center gap-3 px-4 py-3">
            <a href="{{ route('admin.voting.index') }}" class="text-text-muted hover:text-brand-primary">
                <i class="ph ph-arrow-left text-lg"></i>
            </a>
            <div>
                <h1 class="text-base font-semibold text-text">{{ $poll->title }}</h1>
                <p class="text-xs text-text-muted">{{ __('voting.results_heading') }}</p>
            </div>
        </div>
    </div>

    {{-- Summary cards --}}
    <div class="grid gap-4 sm:grid-cols-3">
        <div class="border border-border bg-white p-4 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-text-muted">{{ __('voting.total_votes') }}</p>
            <p class="mt-1 text-2xl font-semibold text-text">{{ number_format($totalVotes) }}</p>
        </div>
        <div class="border border-border bg-white p-4 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-text-muted">{{ __('voting.eligible_voters') }}</p>
            <p class="mt-1 text-2xl font-semibold text-text">{{ number_format($eligibleCount) }}</p>
        </div>
        <div class="border border-border bg-white p-4 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-text-muted">{{ __('voting.turnout') }}</p>
            <p class="mt-1 text-2xl font-semibold text-text">{{ $turnout }}%</p>
        </div>
    </div>

    {{-- Anonymity note --}}
    <div class="border border-border bg-surface-alt px-4 py-2 text-xs text-text-muted">
        <i class="ph ph-lock-simple"></i> {{ __('voting.results_anonymous_note') }}
    </div>

    {{-- Per-option bars --}}
    <div class="border border-border bg-white p-4 shadow-sm">
        @if ($totalVotes === 0)
            <p class="py-6 text-center text-sm text-text-muted">{{ __('voting.no_votes_yet') }}</p>
        @else
            <div class="space-y-4">
                @foreach ($optionRows as $row)
                    <div>
                        <div class="flex items-center justify-between text-sm">
                            <span class="font-semibold text-text">{{ $row['label'] }}</span>
                            <span class="text-text-muted">
                                {{ __('voting.option_votes', ['count' => number_format($row['count'])]) }} · {{ $row['percent'] }}%
                            </span>
                        </div>
                        <div class="mt-1 h-3 w-full bg-surface-alt">
                            <div class="h-3 bg-brand-primary" style="width: {{ $row['percent'] }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
