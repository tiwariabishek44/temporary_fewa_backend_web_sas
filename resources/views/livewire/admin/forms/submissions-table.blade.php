@php
    // Show a routing-outcome column only for forms that feed membership, so an
    // admin can see when an auto-route was skipped / deduped / errored instead of
    // the drop being silent (the applicant may still have seen success).
    $feedsMembership = (bool) ($form->settings['feeds_membership'] ?? false);
    $routingBadge = static function (?string $status): array {
        return match ($status) {
            'routed' => ['label' => __('Routed'), 'class' => 'bg-status-success/10 text-status-success'],
            'deduped' => ['label' => __('Duplicate'), 'class' => 'bg-surface-alt text-text-muted'],
            'skipped_no_identity', 'skipped_not_configured' => ['label' => __('Skipped'), 'class' => 'bg-status-warning/10 text-status-warning'],
            'error' => ['label' => __('Error'), 'class' => 'bg-status-danger/10 text-status-danger'],
            default => ['label' => '—', 'class' => 'text-text-muted'],
        };
    };
@endphp

<div class="space-y-4">
    {{-- MOBILE (md:hidden): house style header + search + grouped list --}}
    <x-admin.mobile.header
        :title="__('Submissions')"
        :eyebrow="$form->title_en"
        :eyebrow-href="\Illuminate\Support\Facades\Route::has('admin.forms.index') ? route('admin.forms.index') : null" />

    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('Search by phone or name…')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count submission|:count submissions', $submissions->total(), ['count' => $submissions->total()]) }}</div>

        @if ($submissions->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($submissions as $mSubmission)
                    @php
                        $mName = ($mSubmission->member && $mSubmission->member->user)
                            ? $mSubmission->member->user->name
                            : ($mSubmission->respondent_phone ?: __('Anonymous'));
                        $mDate = $mSubmission->submitted_at?->format('Y-m-d H:i') ?? '—';
                        $mPhone = $mSubmission->respondent_phone;
                        $mSub = $mPhone ? $mPhone.' · '.$mDate : $mDate;
                    @endphp
                    <x-admin.mobile.list-row
                        :title="$mName"
                        :subtitle="$mSub"
                        :chevron="false" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-tray text-3xl"></i>
                    <p class="text-sm">{{ __('No submissions yet') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): card with header, search, spreadsheet table --}}
    <div class="hidden md:block border border-border bg-white shadow-sm">
        {{-- Header --}}
        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
            <div>
                <div class="flex items-center gap-2">
                    <a href="{{ \Illuminate\Support\Facades\Route::has('admin.forms.index') ? route('admin.forms.index') : '#' }}"
                       class="text-text-muted hover:text-brand-primary" title="{{ __('Back to forms') }}">
                        <i class="ph ph-arrow-left"></i>
                    </a>
                    <h1 class="text-base font-semibold text-text">{{ __('Submissions') }}</h1>
                </div>
                <p class="text-sm text-text-muted">{{ $form->title_en }} — {{ $submissions->total() }} {{ __('total') }}</p>
            </div>

            @if (\Illuminate\Support\Facades\Route::has('admin.forms.submissions.export'))
                <div class="inline-flex items-center gap-2">
                    <a href="{{ route('admin.forms.submissions.export', ['form' => $form, 'format' => 'csv']) }}"
                       class="inline-flex items-center gap-1.5 border border-border bg-white px-3 py-1.5 text-xs font-semibold text-text hover:border-brand-primary hover:text-brand-primary">
                        <i class="ph ph-download-simple"></i>
                        {{ __('Export CSV') }}
                    </a>
                    <a href="{{ route('admin.forms.submissions.export', ['form' => $form, 'format' => 'xlsx']) }}"
                       class="inline-flex items-center gap-1.5 bg-brand-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-primary/90">
                        <i class="ph ph-file-xls"></i>
                        {{ __('Export XLSX') }}
                    </a>
                </div>
            @endif
        </div>

        <div class="border-t border-border"></div>

        {{-- Search --}}
        <div class="admin-toolbar flex flex-wrap items-end gap-3 px-4 py-2">
            <input type="search" wire:model.live.debounce.300ms="search"
                   placeholder="{{ __('Search by phone or name…') }}"
                   class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-80">
            @if ($search)
                <button wire:click="$set('search', '')" class="text-xs font-semibold text-brand-primary hover:underline">{{ __('Clear') }}</button>
            @endif
        </div>

        <div class="border-t border-border"></div>

        <div wire:loading.delay class="flex items-center gap-2 px-4 py-2 text-xs text-text-muted">
            <i class="ph ph-circle-notch animate-spin"></i>
            {{ __('Loading…') }}
        </div>

        {{-- Spreadsheet-style table: one column per form field, then the
             denormalized member / phone / submitted columns. --}}
        <div class="overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        @foreach ($fields as $field)
                            <th class="whitespace-nowrap px-4 py-3 text-left">{{ $field->label() }}</th>
                        @endforeach
                        <th class="whitespace-nowrap px-4 py-3 text-left">{{ __('Member') }}</th>
                        <th class="whitespace-nowrap px-4 py-3 text-left">{{ __('Phone') }}</th>
                        @if ($feedsMembership)
                            <th class="whitespace-nowrap px-4 py-3 text-left">{{ __('Membership routing') }}</th>
                        @endif
                        <th class="whitespace-nowrap px-4 py-3 text-left">{{ __('Submitted') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($submissions as $submission)
                        <tr class="hover:bg-surface-alt/50 align-top" wire:key="submission-{{ $submission->id }}">
                            @foreach ($fields as $field)
                                @php
                                    $value = $submission->answers[$field->key] ?? null;
                                    $fileLinks = $renderer->fileLinks($field, $value);
                                @endphp
                                <td data-label="{{ $field->label() }}" class="px-4 py-3 text-text">
                                    @if (! empty($fileLinks))
                                        <div class="flex flex-col gap-1">
                                            @foreach ($fileLinks as $link)
                                                @php
                                                    $kindIcon = match ($link['kind']) {
                                                        'image' => 'ph-image',
                                                        'pdf' => 'ph-file-pdf',
                                                        default => 'ph-paperclip',
                                                    };
                                                @endphp
                                                {{-- Preview TRIGGER: opens the shared modal (no new tab / forced
                                                     download). The signed urls + kind ride along as data-* so the
                                                     single modal can render any row's asset. --}}
                                                <button type="button"
                                                        data-preview-trigger
                                                        data-preview-name="{{ $link['name'] }}"
                                                        data-preview-kind="{{ $link['kind'] }}"
                                                        data-preview-url="{{ $link['preview_url'] }}"
                                                        data-download-url="{{ $link['download_url'] }}"
                                                        @click="$dispatch('asset-preview', {
                                                            name: $event.currentTarget.dataset.previewName || '',
                                                            kind: $event.currentTarget.dataset.previewKind || 'other',
                                                            previewUrl: $event.currentTarget.dataset.previewUrl || '',
                                                            downloadUrl: $event.currentTarget.dataset.downloadUrl || '',
                                                        })"
                                                        class="inline-flex items-center gap-1 text-left text-brand-primary hover:underline">
                                                    <i class="ph {{ $kindIcon }}"></i><span>{{ $link['name'] }}</span>
                                                </button>
                                            @endforeach
                                        </div>
                                    @else
                                        {{ $renderer->toText($field, $value) }}
                                    @endif
                                </td>
                            @endforeach
                            <td data-label="{{ __('Member') }}" class="px-4 py-3">
                                @if ($submission->member && $submission->member->user)
                                    <span class="inline-flex items-center gap-1 text-text">
                                        <i class="ph ph-user-circle text-status-success"></i>
                                        {{ $submission->member->user->name }}
                                    </span>
                                @else
                                    <span class="text-text-muted">—</span>
                                @endif
                            </td>
                            <td data-label="{{ __('Phone') }}" class="whitespace-nowrap px-4 py-3 text-text">{{ $submission->respondent_phone ?: '—' }}</td>
                            @if ($feedsMembership)
                                @php $badge = $routingBadge($submission->routing_status); @endphp
                                <td data-label="{{ __('Membership routing') }}" class="px-4 py-3">
                                    <span class="inline-flex items-center px-2 py-0.5 text-xs font-semibold {{ $badge['class'] }}"
                                          @if ($submission->routing_note) title="{{ $submission->routing_note }}" @endif>
                                        {{ $badge['label'] }}
                                    </span>
                                </td>
                            @endif
                            <td data-label="{{ __('Submitted') }}" class="whitespace-nowrap px-4 py-3 text-text-muted">{{ $submission->submitted_at?->format('Y-m-d H:i') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $fields->count() + 3 + ($feedsMembership ? 1 : 0) }}">
                                <x-admin.empty-state icon="ph-tray"
                                                      title="{{ __('No submissions yet') }}"
                                                      description="{{ __('Submissions to this form will appear here.') }}" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    </div>

    @if ($submissions->hasPages())
        <div class="border-t border-border px-4 py-3">
            {{ $submissions->links() }}
        </div>
    @endif

    {{-- Single shared asset preview modal, reused for every row. Pure Alpine
         (admin pages ship Alpine with Livewire); the trigger buttons feed it
         name/kind/signed-urls via a window event. Image + PDF preview inline;
         every other type shows the filename + a Download button. Every state
         also offers Download + close (Esc / backdrop). The signed preview_url
         is still gated by form_generator.submissions.view — preview=1 only flips
         the controller's Content-Disposition to inline, it does not relax auth. --}}
    <template x-teleport="body">
        <div data-preview-modal
             x-data="{
                open: false,
                name: '',
                kind: 'other',
                previewUrl: '',
                downloadUrl: '',
                show(detail) {
                    this.name = detail.name || '';
                    this.kind = detail.kind || 'other';
                    this.previewUrl = detail.previewUrl || '';
                    this.downloadUrl = detail.downloadUrl || '';
                    this.open = true;
                    // x-data lives on this (teleported) node, so $refs.closeBtn is
                    // in scope — focus it so a keyboard user lands inside the overlay.
                    this.$nextTick(() => { this.$refs.closeBtn?.focus(); });
                },
                close() {
                    // Drop the src so a closed PDF/image stops loading in the background.
                    this.open = false;
                    this.previewUrl = '';
                    this.kind = 'other';
                },
             }"
             x-show="open"
             x-cloak
             tabindex="-1"
             @asset-preview.window="show($event.detail)"
             @keydown.escape.window="open && close()"
             class="fixed inset-0 z-[9999] flex items-center justify-center p-4"
             role="dialog" aria-modal="true" :aria-label="name"
             x-transition.opacity>
            {{-- Backdrop --}}
            <div class="fixed inset-0 bg-black/60" @click="close()"></div>

            {{-- Panel: tabindex=-1 so it's a programmatic focus target when the
                 teleported modal opens (keyboard users land inside the overlay). --}}
            <div tabindex="-1"
                 class="relative z-10 flex max-h-[90vh] w-full max-w-3xl flex-col border border-border bg-surface shadow-2xl">
                {{-- Header --}}
                <div class="flex items-center justify-between gap-3 border-b border-border px-4 py-3">
                    <div class="flex min-w-0 items-center gap-2">
                        <i class="ph ph-paperclip text-text-muted"></i>
                        <span class="truncate text-sm font-semibold text-text" x-text="name"></span>
                    </div>
                    <div class="flex items-center gap-2">
                        <a :href="downloadUrl"
                           class="inline-flex items-center gap-1.5 bg-brand-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-primary/90">
                            <i class="ph ph-download-simple"></i>{{ __('Download') }}
                        </a>
                        <button type="button" x-ref="closeBtn" @click="close()"
                                class="inline-flex items-center justify-center border border-border bg-white p-1.5 text-text-muted hover:border-brand-primary hover:text-brand-primary"
                                aria-label="{{ __('Close') }}">
                            <i class="ph ph-x"></i>
                        </button>
                    </div>
                </div>

                {{-- Body --}}
                <div class="flex-1 overflow-auto bg-surface-alt">
                    {{-- Image: constrained + scrollable --}}
                    <template x-if="open && kind === 'image'">
                        <div class="flex items-center justify-center p-4">
                            <img :src="previewUrl" :alt="name" class="max-h-[75vh] max-w-full object-contain" />
                        </div>
                    </template>

                    {{-- PDF: tall inline iframe. Sandboxed so the embedded
                         document can't navigate the top window or open popups;
                         allow-scripts + allow-same-origin are needed for the
                         browser's native PDF viewer to render and paginate. --}}
                    <template x-if="open && kind === 'pdf'">
                        <iframe :src="previewUrl" :title="name"
                                sandbox="allow-scripts allow-same-origin"
                                class="h-[75vh] w-full border-0"></iframe>
                    </template>

                    {{-- Other: filename + download CTA (no inline preview possible) --}}
                    <template x-if="open && kind !== 'image' && kind !== 'pdf'">
                        <div class="flex flex-col items-center justify-center gap-3 px-4 py-12 text-center">
                            <i class="ph ph-file text-4xl text-text-muted"></i>
                            <p class="text-sm text-text-muted">{{ __('This file type cannot be previewed.') }}</p>
                            <p class="max-w-full truncate text-sm font-semibold text-text" x-text="name"></p>
                            <a :href="downloadUrl"
                               class="inline-flex items-center gap-1.5 bg-brand-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-primary/90">
                                <i class="ph ph-download-simple"></i>{{ __('Download') }}
                            </a>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </template>
</div>
