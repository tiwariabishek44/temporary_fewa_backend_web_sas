<div class="max-w-4xl space-y-6">
    {{-- Flash messages --}}
    @if (session('feedback_sent'))
        <div class="border-l-4 border-status-success bg-status-success/10 px-4 py-3 text-sm text-status-success">
            {{ session('feedback_sent') }}
        </div>
    @endif
    @if (session('medicine_linked'))
        <div class="border-l-4 border-brand-primary bg-brand-primary/10 px-4 py-3 text-sm text-text">
            {{ session('medicine_linked') }}
        </div>
    @endif
    @if (session('status_changed'))
        <div class="border-l-4 border-status-success bg-status-success/10 px-4 py-3 text-sm text-status-success">
            {{ session('status_changed') }}
        </div>
    @endif
    @if ($errors->has('status'))
        <div class="border-l-4 border-status-danger bg-status-danger/10 px-4 py-3 text-sm text-status-danger">
            {{ $errors->first('status') }}
        </div>
    @endif

    {{-- MOBILE (md:hidden): house style detail header --}}
    <x-admin.mobile.header :title="$report->drug_name"
                           :eyebrow="__('adr.back_to_reports')"
                           :eyebrow-href="route('admin.adr.reports.index')">
        <p class="-mt-2 font-mono text-xs text-text-muted">{{ $report->tracking_id }}</p>
        <p class="text-sm text-text-muted">{{ $report->drug_strength_dose }} · {{ ucfirst($report->drug_route) }}</p>
    </x-admin.mobile.header>

    {{-- Back link --}}
    <div class="hidden md:block">
        <a href="{{ route('admin.adr.reports.index') }}"
           class="inline-flex items-center gap-1 text-xs font-semibold text-brand-primary hover:underline">
            <i class="ph ph-arrow-left"></i>
            {{ __('adr.back_to_reports') }}
        </a>
    </div>

    {{-- Report header card --}}
    <div class="border border-border bg-white p-5 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="font-mono text-xs text-text-muted">{{ $report->tracking_id }}</p>
                <h1 class="mt-0.5 text-xl font-semibold text-text">{{ $report->drug_name }}</h1>
                <p class="text-sm text-text-muted">{{ $report->drug_strength_dose }} · {{ ucfirst($report->drug_route) }}</p>
            </div>
            @php
                $statusBadge = match ($report->status) {
                    'submitted'    => 'bg-status-warning/10 text-status-warning',
                    'under_review' => 'bg-brand-primary/10 text-brand-primary',
                    'reviewed'     => 'bg-status-success/10 text-status-success',
                    default        => 'bg-surface-alt text-text-muted',
                };
                $seriousBadge = $report->seriousness === 'serious'
                    ? 'bg-status-danger/10 text-status-danger'
                    : 'bg-surface-alt text-text-muted';
            @endphp
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center px-2.5 py-1 text-xs font-semibold {{ $seriousBadge }}">
                    {{ $report->seriousness === 'serious' ? __('adr.serious') : __('adr.non_serious') }}
                </span>
                <span class="inline-flex items-center px-2.5 py-1 text-xs font-semibold {{ $statusBadge }}"
                      data-testid="report-status-badge">
                    {{ ucfirst(str_replace('_', ' ', $report->status)) }}
                </span>
            </div>
        </div>
        <div class="mt-3 border-t border-border pt-3 text-xs text-text-muted">
            {{ __('adr.submitted_at', ['date' => $report->submitted_at?->format('Y-m-d H:i')]) }}
            @if ($report->reviewed_at)
                · {{ __('adr.reviewed_at', ['date' => $report->reviewed_at->format('Y-m-d H:i')]) }}
            @endif
        </div>
    </div>

    {{-- Two-column: patient + pharmacy --}}
    <div class="grid gap-4 md:grid-cols-2">
        {{-- Patient details --}}
        <div class="border border-border bg-white p-4 shadow-sm">
            <h2 class="mb-3 text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('adr.patient') }}</h2>
            <dl class="space-y-1.5 text-sm">
                <div class="flex gap-2">
                    <dt class="w-32 flex-shrink-0 text-text-muted">{{ __('adr.initials') }}</dt>
                    <dd class="text-text">{{ $report->patient_initials }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-32 flex-shrink-0 text-text-muted">{{ __('adr.age') }}</dt>
                    <dd class="text-text">{{ __('adr.age_value', ['age' => $report->patient_age]) }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-32 flex-shrink-0 text-text-muted">{{ __('adr.gender') }}</dt>
                    <dd class="text-text">{{ ucfirst($report->patient_gender) }}</dd>
                </div>
                @if ($report->patient_weight_kg)
                    <div class="flex gap-2">
                        <dt class="w-32 flex-shrink-0 text-text-muted">{{ __('adr.weight') }}</dt>
                        <dd class="text-text">{{ __('adr.weight_value', ['weight' => $report->patient_weight_kg]) }}</dd>
                    </div>
                @endif
            </dl>
        </div>

        {{-- Pharmacy details --}}
        <div class="border border-border bg-white p-4 shadow-sm">
            <h2 class="mb-3 text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('adr.pharmacy') }}</h2>
            <dl class="space-y-1.5 text-sm">
                <div class="flex gap-2">
                    <dt class="w-32 flex-shrink-0 text-text-muted">{{ __('adr.name') }}</dt>
                    <dd class="text-text">{{ $report->pharmacy_name_snapshot }}</dd>
                </div>
                <div class="flex gap-2">
                    <dt class="w-32 flex-shrink-0 text-text-muted">{{ __('adr.dda_license') }}</dt>
                    <dd class="font-mono text-text">{{ $report->dda_license_snapshot }}</dd>
                </div>
                @if ($report->member)
                    <div class="flex gap-2">
                        <dt class="w-32 flex-shrink-0 text-text-muted">{{ __('adr.member') }}</dt>
                        <dd class="text-text">{{ $report->member->user?->name }}</dd>
                    </div>
                @endif
            </dl>
        </div>
    </div>

    {{-- Medicine catalog picker (link report to catalog entry) --}}
    <div class="border border-border bg-white p-4 shadow-sm">
        <h2 class="mb-3 text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('adr.link_to_catalog') }}</h2>
        <div class="relative">
            <label class="block text-xs text-text-muted mb-1">{{ __('adr.search_catalog') }}</label>
            <input type="text" wire:model.live.debounce.300ms="medicineQuery"
                   wire:keyup="searchMedicines"
                   class="w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                   placeholder="{{ __('adr.catalog_placeholder') }}">
            @if (! empty($medicineSuggestions))
                <div class="absolute z-10 w-full bg-white border border-border shadow-md">
                    @foreach ($medicineSuggestions as $sug)
                        <button type="button"
                            wire:click="linkMedicine({{ $sug['id'] }})"
                            class="block w-full text-left px-3 py-2 text-sm text-text hover:bg-brand-primary/10 border-b border-border last:border-b-0">
                            {{ $sug['name'] }} {{ $sug['strength'] }}
                            <span class="text-text-muted text-xs">({{ $sug['company'] }})</span>
                        </button>
                    @endforeach
                </div>
            @endif
        </div>
        @if ($medicine_id)
            <p class="mt-2 text-xs text-text-muted">
                {{ __('adr.catalog_medicine_linked') }} <strong class="text-text">#{{ $medicine_id }}</strong>
            </p>
        @endif
    </div>

    {{-- Reaction details --}}
    <div class="border border-border bg-white p-4 shadow-sm">
        <h2 class="mb-3 text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('adr.adverse_reaction') }}</h2>
        <dl class="space-y-3 text-sm">
            <div>
                <dt class="text-xs text-text-muted">{{ __('adr.description') }}</dt>
                <dd class="mt-1 text-text">{{ $report->reaction_description }}</dd>
            </div>
            @if ($report->reaction_onset_date)
                <div>
                    <dt class="text-xs text-text-muted">{{ __('adr.onset_date') }}</dt>
                    <dd class="text-text">{{ $report->reaction_onset_date->format('Y-m-d') }}</dd>
                </div>
            @endif
            @if ($report->therapy_from || $report->therapy_to)
                <div>
                    <dt class="text-xs text-text-muted">{{ __('adr.therapy_period') }}</dt>
                    <dd class="text-text">
                        {{ $report->therapy_from?->format('Y-m-d') }}
                        @if ($report->therapy_to) – {{ $report->therapy_to->format('Y-m-d') }} @endif
                    </dd>
                </div>
            @endif
            @if ($report->outcome)
                <div>
                    <dt class="text-xs text-text-muted">{{ __('adr.outcome') }}</dt>
                    <dd class="text-text">{{ ucfirst(str_replace('_', ' ', $report->outcome)) }}</dd>
                </div>
            @endif
            @if ($report->other_medicines)
                <div>
                    <dt class="text-xs text-text-muted">{{ __('adr.other_medicines') }}</dt>
                    <dd class="text-text">{{ $report->other_medicines }}</dd>
                </div>
            @endif
            @if ($report->medical_history)
                <div>
                    <dt class="text-xs text-text-muted">{{ __('adr.medical_history') }}</dt>
                    <dd class="text-text">{{ $report->medical_history }}</dd>
                </div>
            @endif
            @if ($report->other_comments)
                <div>
                    <dt class="text-xs text-text-muted">{{ __('adr.other_comments') }}</dt>
                    <dd class="text-text">{{ $report->other_comments }}</dd>
                </div>
            @endif
        </dl>
    </div>

    {{-- Attachments --}}
    @if ($report->attachments->isNotEmpty())
        <div class="border border-border bg-white p-4 shadow-sm">
            <h2 class="mb-3 text-xs font-semibold uppercase tracking-wide text-text-muted">
                {{ __('adr.attachments', ['count' => $report->attachments->count()]) }}
            </h2>
            <ul class="space-y-2">
                @foreach ($report->attachments as $attachment)
                    <li class="flex items-center gap-2 text-sm">
                        <i class="ph ph-file text-text-muted"></i>
                        <span class="text-text">{{ $attachment->original_name }}</span>
                        <span class="text-xs text-text-muted">
                            ({{ number_format($attachment->size_bytes / 1024, 1) }} KB)
                        </span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Feedback thread --}}
    <div class="border border-border bg-white shadow-sm">
        <div class="px-4 py-3">
            <h2 class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                {{ __('adr.feedback_thread', ['count' => $report->feedback->count()]) }}
            </h2>
        </div>

        @if ($report->feedback->isNotEmpty())
            <div class="divide-y divide-border border-t border-border">
                @foreach ($report->feedback as $fb)
                    <div class="px-4 py-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-text">
                                {{ $fb->adminUser?->name ?? __('adr.admin') }}
                            </span>
                            <span class="text-xs text-text-muted">
                                {{ $fb->created_at->format('Y-m-d H:i') }}
                            </span>
                        </div>
                        <p class="mt-1 text-sm text-text">{{ $fb->message }}</p>
                    </div>
                @endforeach
            </div>
        @else
            <div class="border-t border-border px-4 py-4 text-sm text-text-muted">
                {{ __('adr.no_feedback_yet') }}
            </div>
        @endif

        {{-- Feedback composer --}}
        @if ($report->status !== 'reviewed')
            <div class="border-t border-border px-4 py-4">
                <label class="mb-1 block text-xs font-semibold text-text-muted">{{ __('adr.send_feedback') }}</label>
                @error('newFeedback')
                    <p class="mb-2 text-xs text-status-danger">{{ $message }}</p>
                @enderror
                <textarea wire:model="newFeedback"
                          rows="3"
                          placeholder="{{ __('adr.feedback_placeholder') }}"
                          class="w-full border border-border bg-surface px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                <div class="mt-2 flex items-center gap-3">
                    <button wire:click="sendFeedback"
                            wire:loading.attr="disabled"
                            class="bg-brand-primary px-4 py-2 text-sm text-white hover:bg-brand-primary-600 disabled:opacity-50">
                        <span wire:loading.remove wire:target="sendFeedback">{{ __('adr.send_feedback') }}</span>
                        <span wire:loading wire:target="sendFeedback">{{ __('adr.sending') }}</span>
                    </button>
                </div>
            </div>
        @endif
    </div>

    {{-- Status actions --}}
    @if ($report->status === 'under_review')
        <div class="border border-border bg-white p-4 shadow-sm">
            <h2 class="mb-3 text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('adr.status_actions') }}</h2>
            <div class="flex flex-wrap gap-3">
                <button wire:click="markReviewed"
                        wire:loading.attr="disabled"
                        wire:confirm="{{ __('adr.confirm_mark_reviewed') }}"
                        class="bg-status-success px-4 py-2 text-sm text-white hover:bg-status-success/90 disabled:opacity-50">
                    <span wire:loading.remove wire:target="markReviewed">{{ __('adr.mark_as_reviewed') }}</span>
                    <span wire:loading wire:target="markReviewed">{{ __('adr.saving') }}</span>
                </button>
            </div>
        </div>
    @endif
</div>
