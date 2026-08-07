<div class="space-y-8">
    <header class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
        <div></div>
        <div class="flex items-center gap-3">
            <div>
                <label class="sr-only">{{ __('certificates.generator.labels.select_template') }}</label>
                <x-admin.select wire:model="templateId"
                    class=" border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @foreach ($templateOptions as $option)
                        <option value="{{ $option['id'] }}">
                            {{ $option['name'] }}
                        </option>
                    @endforeach
                </x-admin.select>
            </div>
            <button type="button" wire:click="refreshIssues" class="btn-ghost text-sm">
                {{ __('certificates.generator.actions.refresh') }}
            </button>
        </div>
    </header>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            <section class=" border border-border bg-white p-6 shadow-sm space-y-4">
                <h2 class="text-lg font-semibold text-text">
                    {{ __('certificates.generator.sections.member_lookup') }}
                </h2>
                <div class="grid gap-4 md:grid-cols-[1fr_auto] md:items-end">
                    <div class="space-y-2">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('certificates.generator.labels.member_query') }}
                        </label>
                        <input type="text" wire:model.live.debounce.300ms="memberQuery"
                            class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                            placeholder="{{ __('certificates.generator.placeholders.member_query') }}">
                    </div>
                    <div class="flex items-center gap-3">
                        <button type="button" wire:click="clearMember" class="btn-ghost text-sm">
                            {{ __('certificates.generator.actions.clear_member') }}
                        </button>
                    </div>
                </div>
                <div wire:loading.flex wire:target="memberQuery" class=" border border-dashed border-brand-primary/40 bg-brand-primary/5 px-3 py-2 text-xs font-semibold text-brand-primary">
                    {{ __('Searching...') }}
                </div>
                @if (! empty($memberResults))
                    <div class=" border border-border bg-surface-2 p-3 text-sm">
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('certificates.generator.labels.search_results') }}
                        </p>
                        <ul class="space-y-2">
                            @foreach ($memberResults as $result)
                                <li class="flex items-center justify-between gap-3 bg-white px-3 py-2 shadow-sm">
                                    <div>
                                        <p class="font-semibold text-text">{{ $result['display'] }}</p>
                                        <p class="text-xs text-text-muted">
                                            {{ $result['name'] ?? __('certificates.generator.labels.no_name') }}
                                        </p>
                                    </div>
                                    <button type="button" wire:click="selectMember({{ $result['id'] }})"
                                        class="btn-primary text-xs">
                                        {{ __('certificates.generator.actions.select') }}
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </section>

            <form wire:submit.prevent="generateCertificate" class="space-y-6 relative">
                <div
                    wire:loading
                    wire:target="generateCertificate"
                    wire:loading.class="flex"
                    wire:loading.class.remove="hidden"
                    class="absolute inset-0 z-10 hidden items-center justify-center bg-white/70 backdrop-blur-sm">
                    <span class="inline-flex items-center gap-2 border border-brand-primary/30 bg-brand-primary/5 px-4 py-2 text-sm font-medium text-brand-primary">
                        <span class="h-4 w-4 animate-spin border-2 border-brand-primary/40 border-t-transparent" aria-hidden="true"></span>
                        {{ __('certificates.generator.labels.render_in_progress') }}
                    </span>
                </div>
                <section class=" border border-border bg-white p-6 shadow-sm space-y-4">
                    <header class="flex items-center justify-between">
                        <h2 class="text-lg font-semibold text-text">
                            {{ __('certificates.generator.sections.fields') }}
                        </h2>
                        <p class="text-xs text-text-muted">
                            {{ __('certificates.generator.labels.required_hint') }}
                        </p>
                    </header>

                    <div class="grid gap-4 md:grid-cols-2">
                        @foreach ($fieldDefinitions as $definition)
                            <div class="space-y-2 md:col-span-{{ $definition['type'] === 'paragraph' ? 2 : 1 }}">
                                <label class="flex items-center justify-between text-xs font-semibold uppercase tracking-wide text-text-muted">
                                    <span>{{ $definition['label_ne'] ?? $definition['label_en'] ?? $definition['key'] }}</span>
                                    @if ($definition['is_required'])
                                        <span class="text-danger">*</span>
                                    @endif
                                </label>

                                @switch($definition['type'])
                                    @case('paragraph')
                                        <textarea rows="4"
                                            wire:model.defer="fieldValues.{{ $definition['key'] }}"
                                            class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                                            placeholder="{{ $definition['placeholder_ne'] ?? $definition['placeholder_en'] }}"></textarea>
                                        @break

                                    @case('date')
                                        <input type="date" wire:model.defer="fieldValues.{{ $definition['key'] }}"
                                            class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                        @break

                                    @default
                                        <input type="text" wire:model.defer="fieldValues.{{ $definition['key'] }}"
                                            class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                                            placeholder="{{ $definition['placeholder_ne'] ?? $definition['placeholder_en'] }}">
                                @endswitch

                                @error('fieldValues.' . $definition['key'])
                                    <p class="text-xs text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                        @endforeach
                    </div>
                </section>

                @if ($memberId)
                    <input type="hidden" wire:model="memberId">
                @endif

                <div class="flex items-center justify-end gap-3">
                    <button type="button"
                        wire:click="generateBulk"
                        wire:confirm="{{ __('Generate certificates for ALL active members using the current field values? Per-member fields (name, address) will be overridden automatically.') }}"
                        class="btn-ghost text-sm">
                        {{ __('Generate for All Active') }}
                    </button>
                    <button type="submit" class="btn-primary flex items-center gap-2" wire:target="generateCertificate" wire:loading.attr="disabled">
                        <span
                            wire:loading
                            wire:target="generateCertificate"
                            wire:loading.class.remove="hidden"
                            class="hidden h-4 w-4 animate-spin border-2 border-white/60 border-t-transparent"
                            aria-hidden="true"></span>
                        {{ __('certificates.generator.actions.generate') }}
                    </button>
                </div>
            </form>

            <div wire:poll.2s="$refresh">
            <section class=" border border-border bg-white p-6 shadow-sm space-y-4">
                <header class="flex items-center justify-between">
                    <h2 class="text-lg font-semibold text-text">
                        {{ __('certificates.generator.sections.recent_issues') }}
                    </h2>
                    <div class="flex items-center gap-3">
                        @if (count($recentIssues) > 0)
                            <label class="flex items-center gap-1 text-xs text-text-muted cursor-pointer">
                                <input type="checkbox"
                                    wire:click="toggleSelectAll"
                                    @checked($selectAll)
                                    class="rounded border-border focus:ring-brand-primary text-brand-primary">
                                {{ __('Select all') }}
                            </label>
                        @endif
                        <span class="text-xs text-text-muted">{{ count($recentIssues) }}</span>
                        <button
                            type="button"
                            wire:click="clearFailed"
                            wire:confirm="{{ __('Delete ALL failed renders? This cannot be undone.') }}"
                            class="text-sm text-status-danger hover:underline">{{ __('Clear failed') }}</button>
                    </div>
                </header>

                {{-- Bulk action bar --}}
                @if (count($selectedIssueIds) > 0)
                    <div class="flex flex-wrap items-center justify-between gap-3 p-3 rounded border border-brand-primary/30 bg-brand-primary/5">
                        <div class="text-sm text-text">
                            <strong>{{ count($selectedIssueIds) }}</strong> {{ __('selected') }}
                            <button type="button" wire:click="clearSelection" class="ml-2 text-xs text-text-muted hover:underline">{{ __('Clear') }}</button>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button"
                                wire:click="bulkDownloadZip"
                                class="px-3 py-1.5 text-xs font-medium text-white bg-brand-primary rounded hover:bg-brand-primary-hover">
                                {{ __('Download ZIP') }}
                            </button>
                            <button type="button"
                                wire:click="bulkDelete"
                                wire:confirm="{{ __('Delete the selected certificate records? This cannot be undone.') }}"
                                class="px-3 py-1.5 text-xs font-medium text-status-danger border border-status-danger/40 rounded hover:bg-status-danger/10">
                                {{ __('Delete') }}
                            </button>
                        </div>
                    </div>
                @endif

                @if ($isGenerating)
                    <div class=" border border-brand-primary/40 bg-brand-primary/5 px-4 py-3 text-sm text-brand-primary">
                        @if ($bulkTotal > 0)
                            {{ __('Bulk render in progress: :total queued — :completed completed', ['total' => $bulkTotal, 'completed' => $bulkCompleted]) }}
                        @else
                            {{ __('certificates.generator.messages.render_in_progress_banner') }}
                        @endif
                    </div>
                @endif

                <div class="space-y-2">
                    @forelse ($recentIssues as $issue)
                        <article class="flex items-start gap-3 border border-border bg-surface px-4 py-3 text-sm shadow-sm">
                            {{-- Checkbox (only on Ready) --}}
                            <div class="pt-1">
                                @if ($issue['render_status'] === 'ready')
                                    <input type="checkbox"
                                        wire:click="toggleSelect({{ $issue['id'] }})"
                                        @checked(in_array($issue['id'], $selectedIssueIds))
                                        class="rounded border-border focus:ring-brand-primary text-brand-primary">
                                @endif
                            </div>

                            {{-- Thumbnail (only on Ready) --}}
                            @if ($issue['render_status'] === 'ready' && $issue['file_available'])
                                <button type="button"
                                    wire:click="openPreview({{ $issue['id'] }})"
                                    class="flex-shrink-0 block border border-border bg-white rounded overflow-hidden hover:ring-2 hover:ring-brand-primary/40 focus:outline-none focus:ring-2 focus:ring-brand-primary"
                                    title="{{ __('Open preview') }}">
                                    <img src="{{ route('admin.certificates.view', ['issue' => $issue['id']]) }}"
                                         alt="{{ $issue['serial'] }}"
                                         loading="lazy"
                                         class="h-16 w-24 object-cover">
                                </button>
                            @else
                                <div class="flex-shrink-0 flex items-center justify-center h-16 w-24 border border-dashed border-border bg-surface-2 text-text-muted text-xs">
                                    —
                                </div>
                            @endif

                            <div class="flex-1 min-w-0">
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="font-mono text-xs text-text truncate">{{ $issue['serial'] }}</p>
                                        <p class="text-xs text-text-muted truncate">
                                            {{ $issue['member_name'] ?? __('certificates.generator.labels.no_member_attached') }}
                                            @if ($issue['member_code'])
                                                — {{ $issue['member_code'] }}
                                            @endif
                                        </p>
                                        @if ($issue['issued_at'])
                                            <p class="text-xs text-text-muted">{{ $issue['issued_at'] }}</p>
                                        @endif
                                    </div>
                                    <div class="flex items-center gap-2 flex-wrap">
                                        @switch($issue['render_status'])
                                            @case('pending')
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-status-warning/10 text-status-warning">{{ __('Pending') }}</span>
                                                @break
                                            @case('rendering')
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-brand-primary/10 text-brand-primary">{{ __('Rendering…') }}</span>
                                                @break
                                            @case('ready')
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-status-success/10 text-status-success">{{ __('Ready') }}</span>
                                                @break
                                            @case('failed')
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-status-danger/10 text-status-danger">{{ __('Failed') }}</span>
                                                @break
                                            @default
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-status-warning/10 text-status-warning">{{ __('Pending') }}</span>
                                        @endswitch
                                        @if ($issue['render_status'] === 'ready')
                                            <button type="button"
                                                wire:click="openPreview({{ $issue['id'] }})"
                                                class="text-xs font-semibold text-brand-primary hover:underline">
                                                {{ __('Preview') }}
                                            </button>
                                        @elseif ($issue['render_status'] === 'failed')
                                            <button type="button" wire:click="retryIssue({{ $issue['id'] }})"
                                                class="text-xs text-brand-primary hover:underline">{{ __('Retry') }}</button>
                                        @endif
                                        <button type="button"
                                            wire:click="deleteIssue({{ $issue['id'] }})"
                                            wire:confirm="{{ __('Delete this certificate record?') }}"
                                            class="text-xs text-status-danger hover:underline">{{ __('Delete') }}</button>
                                    </div>
                                </div>
                                @if ($issue['render_status'] === 'failed' && !empty($issue['failure_reason']))
                                    <p class="mt-2 border border-danger/30 bg-danger/5 px-3 py-2 text-xs text-danger">
                                        {{ mb_substr($issue['failure_reason'], 0, 120) }}
                                    </p>
                                @endif
                            </div>
                        </article>
                    @empty
                        <p class=" border border-dashed border-border bg-surface-2 px-4 py-6 text-center text-sm text-text-muted">
                            {{ __('certificates.generator.messages.no_issues') }}
                        </p>
                    @endforelse
                </div>
            </section>
            </div>
        </div>

        <aside class="space-y-4">
            <div class=" border border-border bg-white p-6 shadow-sm">
                <h2 class="text-lg font-semibold text-text">
                    {{ __('certificates.generator.sections.preview') }}
                </h2>
                <p class="text-xs text-text-muted">
                    {{ __('certificates.generator.notes.render_hint') }}
                </p>
                <div class="mt-4 overflow-hidden border border-border bg-surface" style="aspect-ratio: 4 / 3;">
                    @if ($previewDataUri)
                        <img src="{{ $previewDataUri }}" alt="{{ __('certificates.generator.labels.preview_alt') }}"
                            class="h-full w-full object-cover">
                    @else
                        <div class="flex h-full flex-col items-center justify-center gap-2 text-center text-xs text-text-muted">
                            <span class=" border border-dashed border-border px-3 py-1">
                                {{ __('certificates.generator.labels.preview_empty') }}
                            </span>
                        </div>
                    @endif
                </div>
            </div>
            <div class=" border border-border bg-surface-2 p-4 text-xs text-text-muted space-y-2">
                <p>{{ __('certificates.generator.notes.security') }}</p>
                <p>{{ __('certificates.generator.notes.storage') }}</p>
            </div>
        </aside>
    </div>

    {{-- Preview Modal --}}
    @if ($previewIssueId && $previewMeta)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4" wire:key="cert-preview-modal-{{ $previewIssueId }}">
            {{-- Backdrop --}}
            <div class="absolute inset-0 bg-black/60" wire:click="closePreview" aria-hidden="true"></div>

            {{-- Dialog --}}
            <div class="relative bg-white border border-border rounded-lg shadow-2xl w-full max-w-3xl max-h-[90vh] overflow-y-auto"
                 role="dialog"
                 aria-modal="true"
                 aria-labelledby="cert-preview-modal-title">
                {{-- Header --}}
                <div class="flex items-start justify-between p-4 border-b border-border">
                    <div>
                        <h2 id="cert-preview-modal-title" class="text-base font-semibold text-text">
                            {{ __('Certificate Preview') }}
                        </h2>
                        <p class="text-xs text-text-muted mt-0.5 font-mono">{{ $previewMeta['serial'] }}</p>
                    </div>
                    <button type="button" wire:click="closePreview"
                        class="text-text-muted hover:text-text"
                        aria-label="{{ __('Close preview') }}">
                        <span class="text-xl">×</span>
                    </button>
                </div>

                {{-- Body --}}
                <div class="p-4 space-y-4">
                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div>
                            <div class="text-text-muted">{{ __('Recipient') }}</div>
                            <div class="text-text font-medium">{{ $previewMeta['recipient_name'] }}</div>
                        </div>
                        <div>
                            <div class="text-text-muted">{{ __('Template') }}</div>
                            <div class="text-text">{{ $previewMeta['template_name'] }}</div>
                        </div>
                        @if ($previewMeta['member_code'])
                            <div>
                                <div class="text-text-muted">{{ __('Member code') }}</div>
                                <div class="text-text font-mono">{{ $previewMeta['member_code'] }}</div>
                            </div>
                        @endif
                        <div>
                            <div class="text-text-muted">{{ __('Issued') }}</div>
                            <div class="text-text">{{ $previewMeta['issued_at'] ?? '—' }}</div>
                        </div>
                    </div>

                    <div>
                        <div class="flex justify-center bg-surface/40 rounded border border-border p-3">
                            <img src="{{ route('admin.certificates.view', ['issue' => $previewIssueId]) }}"
                                 alt="{{ __('Certificate preview') }}"
                                 class="max-w-full max-h-[55vh] rounded shadow-sm">
                        </div>
                    </div>
                </div>

                {{-- Footer --}}
                <div class="flex flex-wrap items-center justify-end gap-2 p-4 border-t border-border bg-surface/30">
                    <a href="{{ route('admin.certificates.download', ['issue' => $previewIssueId]) }}"
                       class="px-4 py-2 text-sm font-medium text-white bg-brand-primary rounded hover:bg-brand-primary-hover">
                        {{ __('Download PNG') }}
                    </a>
                    @if ($previewMeta['has_pdf'])
                        <a href="{{ route('admin.certificates.download-pdf', ['issue' => $previewIssueId]) }}"
                           class="px-4 py-2 text-sm font-medium text-brand-primary border border-brand-primary rounded hover:bg-brand-primary/10">
                            {{ __('Download PDF') }}
                        </a>
                    @endif
                    <button type="button" wire:click="closePreview"
                            class="px-4 py-2 text-sm font-medium text-text-muted hover:text-text">
                        {{ __('Close') }}
                    </button>
                </div>
            </div>
        </div>
    @endif

</div>
