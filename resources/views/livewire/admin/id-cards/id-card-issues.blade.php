<div class="p-6 space-y-6">

    <div class="bg-brand-primary/5 border-l-4 border-brand-primary p-3 text-sm text-text">
        <i class="ph ph-info text-base text-brand-primary"></i>
        {{ __('Every generated ID card, across every template. Tap a card to see both sides; use the circle in its corner to select it for a bulk action.') }}
    </div>

    {{-- Filters --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div>
            <label class="block text-sm font-medium text-text mb-1">{{ __('Search') }}</label>
            <input type="text" wire:model.live.debounce.300ms="search"
                placeholder="{{ __('Serial, name, code, or email...') }}"
                class="w-full border border-border rounded px-3 py-2 text-sm focus:ring-brand-primary focus:border-brand-primary">
        </div>

        <div>
            <label class="block text-sm font-medium text-text mb-1">{{ __('Status') }}</label>
            <x-admin.select wire:model.live="statusFilter"
                class="w-full border border-border rounded px-3 py-2 text-sm focus:ring-brand-primary focus:border-brand-primary">
                <option value="all">{{ __('All') }}</option>
                <option value="current">{{ __('Current') }}</option>
                <option value="superseded">{{ __('Superseded') }}</option>
                <option value="revoked">{{ __('Revoked') }}</option>
            </x-admin.select>
        </div>

        <div>
            <label class="block text-sm font-medium text-text mb-1">{{ __('Template') }}</label>
            <x-admin.select wire:model.live="templateFilter"
                class="w-full border border-border rounded px-3 py-2 text-sm focus:ring-brand-primary focus:border-brand-primary">
                <option value="">{{ __('All templates') }}</option>
                @foreach ($templateOptions as $option)
                    <option value="{{ $option['id'] }}">{{ $option['name'] }}</option>
                @endforeach
            </x-admin.select>
        </div>
    </div>

    {{-- Select-all-on-this-page --}}
    @if ($issues->isNotEmpty())
        <div class="flex flex-wrap items-center justify-between gap-3">
            <button type="button" wire:click="toggleSelectAll"
                class="inline-flex items-center gap-1.5 text-xs font-medium text-text-muted hover:text-brand-primary">
                <i class="{{ $selectAll ? 'ph-fill ph-check-circle text-brand-primary' : 'ph ph-circle' }} text-base"></i>
                {{ $selectAll ? __('Deselect all on this page') : __('Select all on this page') }}
            </button>
            <span class="text-xs text-text-muted">
                {{ __(':count card(s)', ['count' => $issues->total()]) }}
            </span>
        </div>
    @endif

    {{-- Bulk action bar (visible when at least one card is selected) --}}
    @if (count($selectedIssueIds) > 0)
        <div class="flex flex-wrap items-center justify-between gap-3 p-3 rounded border border-brand-primary/30 bg-brand-primary/5">
            <div class="text-sm text-text">
                <strong>{{ count($selectedIssueIds) }}</strong>
                {{ __('selected') }}
                <button type="button" wire:click="clearSelection" class="ml-2 text-xs text-text-muted hover:underline">{{ __('Clear') }}</button>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button"
                    wire:click="bulkDownloadZip"
                    class="px-3 py-1.5 text-xs font-medium text-white bg-brand-primary rounded hover:bg-brand-primary-hover">
                    <i class="ph ph-download-simple text-sm"></i>
                    {{ __('Download ZIP') }}
                </button>
                <button type="button"
                    wire:click="bulkRegenerate"
                    wire:confirm="{{ __('Regenerate the selected ID cards? Each recipient’s card is re-rendered in place — several selected cards belonging to the same person count as one.') }}"
                    class="px-3 py-1.5 text-xs font-medium text-brand-primary border border-brand-primary/40 rounded hover:bg-brand-primary/10">
                    <i class="ph ph-arrows-clockwise text-sm"></i>
                    {{ __('Regenerate') }}
                </button>
                <button type="button"
                    wire:click="bulkRevoke"
                    wire:confirm="{{ __('Revoke the selected ID cards? A revoked card is invalid for verification.') }}"
                    class="px-3 py-1.5 text-xs font-medium text-status-danger border border-status-danger/40 rounded hover:bg-status-danger/10">
                    <i class="ph ph-prohibit text-sm"></i>
                    {{ __('Revoke') }}
                </button>
            </div>
        </div>
    @endif

    {{-- The gallery.
         wire:poll is armed ONLY when a card ON THIS PAGE is still pending/rendering:
         each tile <img> is a private-disk PNG streamed through PHP, so an idle
         gallery that polled would re-stream the whole page every few seconds. --}}
    <div @if ($hasInFlightRenders) wire:poll.3s @endif data-idc-gallery>
        @if ($issues->isEmpty())
            <div class="py-12 text-center text-text-muted text-sm border border-border rounded">
                {{ __('No ID cards found.') }}
            </div>
        @else
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5 gap-4">
                @foreach ($issues as $issue)
                    @php
                        $lifecycle = $this->lifecycleStatus($issue);
                        $renderStatus = $issue->render_status ?: 'pending';
                        $isReady = $renderStatus === 'ready' && $issue->file_id;
                        // A refresh keeps file_id + status=generated while flipping
                        // render_status to pending/failed, so the member goes on seeing
                        // their existing card. Key the IMAGE off "do the bytes exist",
                        // not off render_status — otherwise a failed re-render hides a
                        // card that still exists and is still being served, leaving the
                        // admin unable to view, download or (by the sole-card guard)
                        // delete it. render_status stays visible as its own badge.
                        $hasImage = (bool) $issue->file_id;
                        $isSelected = in_array($issue->id, $selectedIssueIds);
                    @endphp

                    <div wire:key="idc-tile-{{ $issue->id }}"
                        data-idc-tile="{{ $issue->id }}"
                        data-idc-tile-state="{{ $isReady ? 'ready' : $renderStatus }}"
                        @class([
                            'relative border bg-white shadow-sm transition',
                            'ring-2 ring-brand-primary border-brand-primary' => $isSelected,
                            'border-border hover:shadow-md' => ! $isSelected,
                        ])>

                        {{-- Select icon (the user-facing selection affordance — it drives
                             the SAME $selectedIssueIds state the bulk bar reads). --}}
                        <button type="button"
                            wire:click="toggleSelect({{ $issue->id }})"
                            aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
                            aria-label="{{ $isSelected ? __('Deselect card') : __('Select card') }}"
                            data-idc-select="{{ $issue->id }}"
                            class="absolute top-1.5 right-1.5 z-10 flex h-7 w-7 items-center justify-center rounded-full bg-white/90 shadow-sm hover:bg-white">
                            <i class="{{ $isSelected ? 'ph-fill ph-check-circle text-brand-primary' : 'ph ph-circle text-text-muted' }} text-lg"></i>
                        </button>

                        {{-- The card itself. Portrait 638×1012 box + object-contain, so a
                             card is letterboxed, never squashed. --}}
                        <div class="aspect-[638/1012] w-full bg-surface/40 flex items-center justify-center overflow-hidden">
                            @if ($hasImage)
                                <button type="button" wire:click="openView({{ $issue->id }})"
                                    class="relative h-full w-full" aria-label="{{ __('View card :serial', ['serial' => $issue->serial]) }}">
                                    {{-- ?v={id}-{updated_at} — the id is STABLE across a
                                         regenerate and the download controller sends
                                         max-age=300, so without this stamp the grid would
                                         keep showing the OLD card for 5 minutes after a
                                         regenerate. --}}
                                    <img src="{{ $this->frontUrl($issue) }}"
                                        alt="{{ __('ID card front — :serial', ['serial' => $issue->serial]) }}"
                                        loading="lazy"
                                        data-idc-face="front"
                                        class="h-full w-full object-contain">

                                    {{-- The bytes exist but a re-render is in flight or
                                         failed: this is the PREVIOUS card, still the one
                                         the member is being served. Say so, so the image
                                         is not read as "the refresh worked". --}}
                                    @unless ($isReady)
                                        <span data-idc-stale="{{ $renderStatus }}"
                                            @class([
                                                'absolute inset-x-0 bottom-0 px-1.5 py-1 text-[10px] font-medium text-white',
                                                'bg-status-danger/85' => $renderStatus === 'failed',
                                                'bg-brand-primary/85' => $renderStatus !== 'failed',
                                            ])>
                                            {{ $renderStatus === 'failed'
                                                ? __('Re-render failed — showing previous card')
                                                : __('Re-rendering — showing previous card') }}
                                        </span>
                                    @endunless
                                </button>
                            @elseif ($renderStatus === 'failed')
                                <div class="flex flex-col items-center justify-center gap-2 p-3 text-center">
                                    <i class="ph ph-warning-circle text-3xl text-status-danger"></i>
                                    <p class="text-xs font-medium text-status-danger">{{ __('Render failed') }}</p>
                                    @if ($issue->failure_reason)
                                        <p class="text-[10px] leading-tight text-text-muted break-words">{{ \Illuminate\Support\Str::limit($issue->failure_reason, 60) }}</p>
                                    @endif
                                </div>
                            @else
                                <div class="flex flex-col items-center justify-center gap-2 p-3 text-center">
                                    <i class="ph ph-circle-notch animate-spin text-3xl text-brand-primary"></i>
                                    <p class="text-xs font-medium text-text-muted">
                                        {{ $renderStatus === 'rendering' ? __('Rendering…') : __('Queued…') }}
                                    </p>
                                </div>
                            @endif
                        </div>

                        {{-- Caption --}}
                        <div class="border-t border-border p-2.5 space-y-1.5">
                            <p class="truncate text-sm font-medium text-text" title="{{ $recipientNames[$issue->id] ?? __('Unknown') }}">
                                {{ $recipientNames[$issue->id] ?? __('Unknown') }}
                            </p>
                            <p class="truncate font-mono text-[11px] text-text-muted">{{ $issue->serial }}</p>

                            <div class="flex flex-wrap items-center gap-1">
                                @switch($lifecycle)
                                    @case('revoked')
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-status-danger/10 text-status-danger">{{ __('Revoked') }}</span>
                                        @break
                                    @case('superseded')
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-surface text-text-muted border border-border">{{ __('Superseded') }}</span>
                                        @break
                                    @default
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-status-success/10 text-status-success">{{ __('Current') }}</span>
                                @endswitch

                                @switch($renderStatus)
                                    @case('ready')
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-status-success/10 text-status-success">{{ __('Ready') }}</span>
                                        @break
                                    @case('rendering')
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-brand-primary/10 text-brand-primary">{{ __('Rendering…') }}</span>
                                        @break
                                    @case('failed')
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-status-danger/10 text-status-danger">{{ __('Failed') }}</span>
                                        @break
                                    @default
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-medium bg-status-warning/10 text-status-warning">{{ __('Pending') }}</span>
                                @endswitch
                            </div>

                            @if ($hasImage)
                                <button type="button" wire:click="openView({{ $issue->id }})"
                                    class="inline-flex items-center gap-1 text-[11px] font-semibold text-brand-primary hover:underline">
                                    <i class="ph ph-eye text-sm"></i>
                                    {{ __('View') }}
                                </button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div>
        {{ $issues->links() }}
    </div>

    {{-- View modal — BOTH faces (side by side on desktop, stacked on mobile).
         Mirrors IdCardGenerator::openPreview()'s modal for consistency. --}}
    @if ($viewIssueId && $viewMeta)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4" wire:key="idc-view-modal-{{ $viewIssueId }}">
            <div class="absolute inset-0 bg-black/60" wire:click="closeView" aria-hidden="true"></div>

            <div class="relative bg-white border border-border shadow-2xl w-full max-w-4xl max-h-[90vh] overflow-y-auto"
                role="dialog" aria-modal="true" aria-labelledby="idc-view-modal-title">

                {{-- Header --}}
                <div class="flex items-start justify-between p-4 border-b border-border">
                    <div>
                        <h2 id="idc-view-modal-title" class="text-base font-semibold text-text">
                            {{ $viewMeta['recipient_name'] }}
                        </h2>
                        <p class="text-xs text-text-muted mt-0.5 font-mono">{{ $viewMeta['serial'] }}</p>
                    </div>
                    <button type="button" wire:click="closeView"
                        class="text-text-muted hover:text-text"
                        aria-label="{{ __('Close') }}">
                        <i class="ph ph-x text-xl"></i>
                    </button>
                </div>

                {{-- Body --}}
                <div class="p-4 space-y-4">
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                        <div>
                            <div class="text-text-muted">{{ __('Type') }}</div>
                            <div class="text-text capitalize">{{ str_replace('_', ' ', $viewMeta['recipient_type']) }}</div>
                        </div>
                        <div>
                            <div class="text-text-muted">{{ __('Template') }}</div>
                            <div class="text-text">{{ $viewMeta['template_name'] }}</div>
                        </div>
                        <div>
                            <div class="text-text-muted">{{ __('Issued') }}</div>
                            <div class="text-text">{{ $viewMeta['issued_at'] ?? '—' }}</div>
                        </div>
                        <div>
                            <div class="text-text-muted">{{ __('Valid') }}</div>
                            <div class="text-text">
                                {{ $viewMeta['valid_from'] ?? '—' }}
                                @if ($viewMeta['valid_until'])
                                    – {{ $viewMeta['valid_until'] }}
                                @else
                                    – {{ __('Lifetime') }}
                                @endif
                            </div>
                        </div>
                    </div>

                    {{-- Faces: front + back side by side on desktop, stacked on mobile.
                         No back (back_file_id null / template has_back=false) → the
                         front stands alone, not next to an empty slot. --}}
                    <div class="grid gap-4 {{ $viewMeta['has_back'] ? 'sm:grid-cols-2' : 'grid-cols-1' }}"
                        data-idc-modal-faces="{{ $viewMeta['has_back'] ? '2' : '1' }}">
                        <figure>
                            <div class="flex justify-center bg-surface/40 border border-border p-3">
                                <img src="{{ route('admin.id-cards.view', $viewIssueId) }}?v={{ $viewMeta['version'] }}"
                                    alt="{{ __('ID card front') }}"
                                    data-idc-modal-face="front"
                                    class="max-h-[55vh] w-auto max-w-full object-contain shadow-sm">
                            </div>
                            <figcaption class="mt-1.5 text-center text-[10px] uppercase tracking-widest text-text-muted">
                                {{ __('Front') }}
                            </figcaption>
                        </figure>

                        @if ($viewMeta['has_back'])
                            <figure>
                                <div class="flex justify-center bg-surface/40 border border-border p-3">
                                    <img src="{{ route('admin.id-cards.view-back', $viewIssueId) }}?v={{ $viewMeta['version'] }}"
                                        alt="{{ __('ID card back') }}"
                                        data-idc-modal-face="back"
                                        class="max-h-[55vh] w-auto max-w-full object-contain shadow-sm">
                                </div>
                                <figcaption class="mt-1.5 text-center text-[10px] uppercase tracking-widest text-text-muted">
                                    {{ __('Back') }}
                                </figcaption>
                            </figure>
                        @endif
                    </div>
                </div>

                {{-- Footer: the per-side downloads the old table row carried. --}}
                <div class="flex flex-wrap items-center justify-end gap-2 p-4 border-t border-border bg-surface/30">
                    <a href="{{ route('admin.id-cards.download', $viewIssueId) }}"
                        class="px-4 py-2 text-sm font-medium text-white bg-brand-primary hover:bg-brand-primary-hover">
                        <i class="ph ph-download-simple text-sm"></i>
                        {{ __('Download Front') }}
                    </a>
                    @if ($viewMeta['has_back'])
                        <a href="{{ route('admin.id-cards.download-back', $viewIssueId) }}"
                            class="px-4 py-2 text-sm font-medium text-brand-primary border border-brand-primary hover:bg-brand-primary/10">
                            <i class="ph ph-download-simple text-sm"></i>
                            {{ __('Download Back') }}
                        </a>
                    @endif
                    <button type="button" wire:click="closeView"
                        class="px-4 py-2 text-sm font-medium text-text-muted hover:text-text">
                        {{ __('Close') }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
