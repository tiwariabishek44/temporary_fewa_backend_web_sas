<div class="p-6 space-y-6">

    {{-- ONE shared @font-face <style> for the inline design SVGs below.
         Renderer::renderPreviewSvg() strips the per-SVG font block, so the page
         must carry the faces or the Devanagari baked into the layouts renders as
         tofu. The block is ~1.3 MB of base64 and this component re-renders every
         2s (the poll on the generated list), so IdCardGenerator::render() emits
         it on the FIRST render only; `wire:ignore` makes Livewire's morph skip
         this subtree afterwards, keeping the style in the DOM while the later
         (empty) responses stay small. --}}
    <div wire:ignore>{!! $fontFaceStyle !!}</div>
    <style>
        [data-idc-preview] svg { width: 100% !important; height: auto !important; display: block; }
    </style>

    <div class="bg-brand-primary/5 border-l-4 border-brand-primary p-3 text-sm text-text">
        <i class="ph ph-info text-base text-brand-primary"></i>
        {{ __('Tip: To issue an ID card for one member, open their profile and use the new ID Card tab — it gives you an instant preview plus one-click download/QR/send actions.') }}
    </div>

    {{-- Template & Recipient Type Selection --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        {{-- Template Selector --}}
        <div>
            <label class="block text-sm font-medium text-text mb-1">{{ __('Template') }}</label>
            <x-admin.select wire:model.live="templateId"
                class="w-full border border-border rounded px-3 py-2 text-sm focus:ring-brand-primary focus:border-brand-primary">
                <option value="">{{ __('Select Template') }}</option>
                @foreach ($templateOptions as $option)
                    <option value="{{ $option['id'] }}">
                        {{ $option['name'] }} {{ $option['is_default'] ? '(Default)' : '' }}
                    </option>
                @endforeach
            </x-admin.select>
        </div>

        {{-- Recipient Type --}}
        <div>
            <label class="block text-sm font-medium text-text mb-1">{{ __('Recipient Type') }}</label>
            <x-admin.select wire:model.live="recipientType"
                class="w-full border border-border rounded px-3 py-2 text-sm focus:ring-brand-primary focus:border-brand-primary">
                <option value="member">{{ __('Member') }}</option>
                <option value="board_member">{{ __('Board Member') }}</option>
                <option value="founding_member">{{ __('Founding Member') }}</option>
            </x-admin.select>
        </div>

        {{-- Bulk Generate Button --}}
        <div class="flex items-end">
            <button type="button" wire:click="generateBulk"
                wire:confirm="{{ __('This will generate ID cards for all active recipients of the selected type. Continue?') }}"
                class="w-full px-4 py-2 text-sm font-medium text-white bg-brand-primary rounded hover:bg-brand-primary-hover disabled:opacity-50"
                @disabled($isGenerating || !$templateId)>
                {{ __('Generate All Active') }}
            </button>
        </div>
    </div>

    {{-- Selected design preview --------------------------------------------
         What the picked template actually looks like: its real colours, logo,
         signatures, QR and slot map, filled with DEMO member data. Rebuilt
         server-side ONLY when the template selection changes. --}}
    <div class="border border-border rounded-lg p-4">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <h2 class="text-sm font-semibold text-text">{{ __('Selected Design') }}</h2>
            @if ($templatePreviewSvg)
                <span class="text-xs text-text-muted">
                    {{ __('Sample data — each card is filled with the real recipient’s details when generated.') }}
                </span>
            @endif
        </div>

        @if ($templatePreviewSvg)
            <div class="flex flex-wrap items-start gap-6">
                <figure class="w-40 sm:w-48 shrink-0" wire:key="idc-design-front-{{ $templateId }}">
                    <div class="border border-border bg-white shadow-sm overflow-hidden" data-idc-preview>
                        {!! $templatePreviewSvg !!}
                    </div>
                    <figcaption class="mt-1.5 text-center text-[10px] uppercase tracking-widest text-text-muted">
                        {{ __('Front') }}
                    </figcaption>
                </figure>

                @if ($templatePreviewBackSvg)
                    <figure class="w-40 sm:w-48 shrink-0" wire:key="idc-design-back-{{ $templateId }}">
                        <div class="border border-border bg-white shadow-sm overflow-hidden" data-idc-preview>
                            {!! $templatePreviewBackSvg !!}
                        </div>
                        <figcaption class="mt-1.5 text-center text-[10px] uppercase tracking-widest text-text-muted">
                            {{ __('Back') }}
                        </figcaption>
                    </figure>
                @endif

                <dl class="flex-1 min-w-[12rem] text-sm space-y-1.5">
                    <div class="flex gap-2">
                        <dt class="text-text-muted w-24 shrink-0">{{ __('Template') }}</dt>
                        <dd class="text-text font-medium">{{ $templatePreviewMeta['name'] ?? '—' }}</dd>
                    </div>
                    <div class="flex gap-2">
                        <dt class="text-text-muted w-24 shrink-0">{{ __('Design') }}</dt>
                        <dd class="text-text">{{ $templatePreviewMeta['preset_key'] ?? '—' }}</dd>
                    </div>
                    <div class="flex gap-2">
                        <dt class="text-text-muted w-24 shrink-0">{{ __('Size') }}</dt>
                        <dd class="text-text">{{ $templatePreviewMeta['width'] ?? 0 }} × {{ $templatePreviewMeta['height'] ?? 0 }} px</dd>
                    </div>
                    <div class="flex gap-2">
                        <dt class="text-text-muted w-24 shrink-0">{{ __('Back side') }}</dt>
                        <dd class="text-text">
                            {{ ($templatePreviewMeta['has_back'] ?? false) ? __('Yes') : __('No') }}
                        </dd>
                    </div>
                </dl>
            </div>
        @elseif ($templatePreviewError)
            <p class="text-sm text-text-muted">{{ $templatePreviewError }}</p>
        @else
            <p class="text-sm text-text-muted">{{ __('Select a template to see its design.') }}</p>
        @endif
    </div>

    {{-- Search & Single Generate --}}
    <div class="border border-border rounded-lg p-4 space-y-4">
        <h2 class="text-sm font-semibold text-text">{{ __('Generate Single ID Card') }}</h2>

        <div class="relative">
            <label class="block text-sm font-medium text-text mb-1">{{ __('Search Recipient') }}</label>
            <input type="text" wire:model.live.debounce.300ms="recipientQuery"
                placeholder="{{ __('Type name, code, or email...') }}"
                class="w-full border border-border rounded px-3 py-2 text-sm focus:ring-brand-primary focus:border-brand-primary">

            {{-- Search Results Dropdown --}}
            @if (count($recipientResults) > 0)
                <div class="absolute z-10 mt-1 w-full bg-white border border-border rounded shadow-lg max-h-48 overflow-y-auto">
                    @foreach ($recipientResults as $result)
                        <button type="button" wire:click="selectRecipient({{ $result['id'] }})"
                            class="block w-full text-left px-3 py-2 text-sm hover:bg-surface/50 transition">
                            {{ $result['display'] }}
                        </button>
                    @endforeach
                </div>
            @endif
        </div>

        @if ($selectedRecipientId)
            <div class="flex items-center justify-between bg-surface/50 border border-border rounded px-3 py-2">
                <span class="text-sm text-text">
                    {{ __('Selected:') }}
                    <strong>{{ collect($recipientResults)->firstWhere('id', $selectedRecipientId)['display'] ?? __('Recipient #:id', ['id' => $selectedRecipientId]) }}</strong>
                </span>
                <button type="button" wire:click="clearRecipient" class="text-xs text-status-danger hover:underline">
                    {{ __('Clear') }}
                </button>
            </div>
        @endif

        <button type="button" wire:click="generateSingle"
            class="px-6 py-2 text-sm font-medium text-white bg-brand-primary rounded hover:bg-brand-primary-hover disabled:opacity-50"
            @disabled($isGenerating || !$templateId || !$selectedRecipientId)>
            {{ __('Generate ID Card') }}
        </button>
    </div>

    {{-- Generation Status.
         This banner IS the poller: it exists only while a render is in flight, so
         polling starts when a generate/retry re-renders it and stops the moment
         pollPendingIssue() clears $isGenerating (ready OR failed). It calls the
         real handler — a bare `$refresh` never advanced the statuses nor cleared
         $isGenerating, which left the banner up and the generate buttons disabled
         until a manual page reload. --}}
    @if ($isGenerating)
        <div wire:poll.2s="pollPendingIssue" class="border border-status-warning/30 bg-status-warning/5 rounded-lg p-4">
            <div class="flex items-center gap-3">
                <svg class="animate-spin h-5 w-5 text-status-warning" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                <span class="text-sm font-medium text-text">
                    @if (!empty($pendingBulkIds))
                        {{ __('Generating ID cards... :completed / :total completed', ['completed' => $bulkCompleted, 'total' => $bulkTotal]) }}
                    @else
                        {{ __('Generating ID card...') }}
                    @endif
                </span>
            </div>
        </div>
    @endif

    {{-- Preview --}}
    @if ($previewDataUri)
        <div class="border border-border rounded-lg p-4">
            <h2 class="text-sm font-semibold text-text mb-3">{{ __('Preview') }}</h2>
            <div class="flex justify-center">
                <img src="{{ $previewDataUri }}" alt="ID Card Preview" class="max-w-md rounded shadow-lg border border-border">
            </div>
        </div>
    @endif

    {{-- Generated ID Cards.
         No poll here: the list is refreshed by pollPendingIssue() while a render
         is in flight and by every action (generate / retry / delete / bulk). --}}
    <div class="border-t border-border pt-6">
        @if (count($recentIssues) > 0)
            <div class="flex items-center justify-between mb-3">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-text-muted">{{ __('Generated ID Cards') }}</h2>
                <button
                    type="button"
                    wire:click="clearFailed"
                    wire:confirm="{{ __('Delete the failed DRAFT renders? Cards that have already been rendered once are kept — they may already be printed.') }}"
                    class="text-sm text-status-danger hover:underline">{{ __('Clear failed') }}</button>
            </div>

            {{-- Bulk action bar (visible when at least one row is selected) --}}
            @if (count($selectedIssueIds) > 0)
                <div class="flex flex-wrap items-center justify-between gap-3 mb-3 p-3 rounded border border-brand-primary/30 bg-brand-primary/5">
                    <div class="text-sm text-text">
                        <strong>{{ count($selectedIssueIds) }}</strong>
                        {{ __('selected') }}
                        <button type="button" wire:click="clearSelection" class="ml-2 text-xs text-text-muted hover:underline">{{ __('Clear') }}</button>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button"
                            wire:click="bulkDownloadZip"
                            class="px-3 py-1.5 text-xs font-medium text-white bg-brand-primary rounded hover:bg-brand-primary-hover">
                            <i class="ph ph-download-simple text-sm"></i>
                            {{ __('Download ZIP') }}
                        </button>
                        <button type="button"
                            wire:click="bulkDelete"
                            wire:confirm="{{ __('Delete the selected ID card records? Duplicates are removed; a recipient’s only live card is kept (revoke it instead). This cannot be undone.') }}"
                            class="px-3 py-1.5 text-xs font-medium text-status-danger border border-status-danger/40 rounded hover:bg-status-danger/10">
                            <i class="ph ph-trash text-sm"></i>
                            {{ __('Delete') }}
                        </button>
                    </div>
                </div>
            @endif

            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-border text-left text-text-muted">
                            <th class="py-2 px-3 w-8">
                                <input type="checkbox"
                                    wire:click="toggleSelectAll"
                                    @checked($selectAll)
                                    class="rounded border-border focus:ring-brand-primary text-brand-primary">
                            </th>
                            <th class="py-2 px-3 font-medium">{{ __('Serial') }}</th>
                            <th class="py-2 px-3 font-medium">{{ __('Recipient') }}</th>
                            <th class="py-2 px-3 font-medium">{{ __('Type') }}</th>
                            <th class="py-2 px-3 font-medium">{{ __('Status') }}</th>
                            <th class="py-2 px-3 font-medium">{{ __('Issued') }}</th>
                            <th class="py-2 px-3 font-medium">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recentIssues as $issue)
                            <tr class="border-b border-border/50 hover:bg-surface/50">
                                <td class="py-2 px-3">
                                    @if ($issue['render_status'] === 'ready')
                                        <input type="checkbox"
                                            wire:click="toggleSelect({{ $issue['id'] }})"
                                            @checked(in_array($issue['id'], $selectedIssueIds))
                                            class="rounded border-border focus:ring-brand-primary text-brand-primary">
                                    @endif
                                </td>
                                <td class="py-2 px-3 font-mono text-xs">{{ $issue['serial'] }}</td>
                                <td class="py-2 px-3 text-text">{{ $issue['recipient_name'] }}</td>
                                <td class="py-2 px-3 text-text-muted capitalize">{{ str_replace('_', ' ', $issue['recipient_type']) }}</td>
                                <td class="py-2 px-3">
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
                                </td>
                                <td class="py-2 px-3 text-text-muted">{{ $issue['issued_at'] ?? '—' }}</td>
                                <td class="py-2 px-3">
                                    <div class="flex flex-wrap items-center gap-2">
                                        @if ($issue['render_status'] === 'ready')
                                            <button type="button"
                                                wire:click="openPreview({{ $issue['id'] }})"
                                                class="text-xs font-semibold text-brand-primary hover:underline">
                                                <i class="ph ph-eye text-sm"></i>
                                                {{ __('Preview') }}
                                            </button>
                                        @elseif ($issue['render_status'] === 'failed')
                                            {{-- Disabled while a render is in flight, like the Generate
                                                 buttons: retrying a row that a bulk run still tracks would
                                                 put it back to `pending` mid-batch and disturb the progress
                                                 counter. --}}
                                            <button type="button"
                                                wire:click="retryIssue({{ $issue['id'] }})"
                                                @disabled($isGenerating)
                                                class="text-xs font-semibold text-brand-primary hover:underline disabled:opacity-50 disabled:no-underline disabled:cursor-not-allowed">{{ __('Retry') }}</button>
                                        @endif
                                        <button type="button"
                                            wire:click="deleteIssue({{ $issue['id'] }})"
                                            wire:confirm="{{ __('Delete this ID card record? A recipient’s only live card cannot be deleted — revoke it instead.') }}"
                                            class="text-xs text-status-danger hover:underline">{{ __('Delete') }}</button>
                                    </div>
                                    @if ($issue['render_status'] === 'failed' && !empty($issue['failure_reason']))
                                        <p class="mt-1 text-xs text-status-danger">{{ mb_substr($issue['failure_reason'], 0, 120) }}</p>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Preview Modal --}}
    @if ($previewIssueId && $previewMeta)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4" wire:key="preview-modal-{{ $previewIssueId }}">
            {{-- Backdrop --}}
            <div class="absolute inset-0 bg-black/60" wire:click="closePreview" aria-hidden="true"></div>

            {{-- Dialog --}}
            <div class="relative bg-white border border-border rounded-lg shadow-2xl w-full max-w-3xl max-h-[90vh] overflow-y-auto"
                 role="dialog"
                 aria-modal="true"
                 aria-labelledby="preview-modal-title">
                {{-- Header --}}
                <div class="flex items-start justify-between p-4 border-b border-border">
                    <div>
                        <h2 id="preview-modal-title" class="text-base font-semibold text-text">
                            {{ __('ID Card Preview') }}
                        </h2>
                        <p class="text-xs text-text-muted mt-0.5 font-mono">{{ $previewMeta['serial'] }}</p>
                    </div>
                    <button type="button" wire:click="closePreview"
                        class="text-text-muted hover:text-text"
                        aria-label="{{ __('Close preview') }}">
                        <i class="ph ph-x text-xl"></i>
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
                            <div class="text-text-muted">{{ __('Type') }}</div>
                            <div class="text-text capitalize">{{ str_replace('_', ' ', $previewMeta['recipient_type']) }}</div>
                        </div>
                        <div>
                            <div class="text-text-muted">{{ __('Issued') }}</div>
                            <div class="text-text">{{ $previewMeta['issued_at'] ?? '—' }}</div>
                        </div>
                        <div>
                            <div class="text-text-muted">{{ __('Valid') }}</div>
                            <div class="text-text">
                                {{ $previewMeta['valid_from'] ?? '—' }}
                                @if ($previewMeta['valid_until'])
                                    – {{ $previewMeta['valid_until'] }}
                                @else
                                    – {{ __('Lifetime') }}
                                @endif
                            </div>
                        </div>
                    </div>

                    {{-- Front.
                         ?v={id}-{updated_at}: the issue id is STABLE across a
                         regenerate (the row is refreshed in place) and the download
                         controller sends `Cache-Control: private, max-age=300`, so
                         without the stamp this modal would keep showing the PREVIOUS
                         card for five minutes after the regenerate that replaced it. --}}
                    <div>
                        <div class="text-xs uppercase tracking-wide text-text-muted mb-1">{{ __('Front') }}</div>
                        <div class="flex justify-center bg-surface/40 rounded border border-border p-3">
                            <img src="{{ route('admin.id-cards.view', $previewIssueId) }}?v={{ $previewMeta['version'] }}"
                                 alt="{{ __('ID card front') }}"
                                 class="max-w-full max-h-[40vh] rounded shadow-sm">
                        </div>
                    </div>

                    {{-- Back (if present) --}}
                    @if ($previewMeta['has_back'])
                        <div>
                            <div class="text-xs uppercase tracking-wide text-text-muted mb-1">{{ __('Back') }}</div>
                            <div class="flex justify-center bg-surface/40 rounded border border-border p-3">
                                <img src="{{ route('admin.id-cards.view-back', $previewIssueId) }}?v={{ $previewMeta['version'] }}"
                                     alt="{{ __('ID card back') }}"
                                     class="max-w-full max-h-[40vh] rounded shadow-sm">
                            </div>
                        </div>
                    @endif
                </div>

                {{-- Footer --}}
                <div class="flex flex-wrap items-center justify-end gap-2 p-4 border-t border-border bg-surface/30">
                    <a href="{{ route('admin.id-cards.download', $previewIssueId) }}"
                       class="px-4 py-2 text-sm font-medium text-white bg-brand-primary rounded hover:bg-brand-primary-hover">
                        <i class="ph ph-download-simple text-sm"></i>
                        {{ __('Download Front') }}
                    </a>
                    @if ($previewMeta['has_back'])
                        <a href="{{ route('admin.id-cards.download-back', $previewIssueId) }}"
                           class="px-4 py-2 text-sm font-medium text-brand-primary border border-brand-primary rounded hover:bg-brand-primary/10">
                            <i class="ph ph-download-simple text-sm"></i>
                            {{ __('Download Back') }}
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
