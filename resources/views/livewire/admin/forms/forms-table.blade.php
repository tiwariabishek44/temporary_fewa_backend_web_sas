<div class="space-y-4">
    @if (session('ok'))
        <div class="border-l-4 border-status-success bg-status-success/10 px-4 py-3 text-sm text-status-success">
            {{ session('ok') }}
        </div>
    @endif

    {{-- MOBILE (md:hidden): house style header + search + grouped list --}}
    <x-admin.mobile.header
        :title="__('Forms')"
        :eyebrow="__('nav.bottom.home')"
        :eyebrow-href="route('admin.dashboard')" />

    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('Search forms…')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count form|:count forms', $forms->total(), ['count' => $forms->total()]) }}</div>

        @if ($forms->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($forms as $mForm)
                    @php
                        $mEditUrl = \Illuminate\Support\Facades\Route::has('admin.forms.edit') ? route('admin.forms.edit', $mForm) : null;
                        $mCount = trans_choice(':count submission|:count submissions', $mForm->submissions_count, ['count' => $mForm->submissions_count]);
                        $mSub = $mForm->title_ne ? $mForm->title_ne.' · '.$mCount : $mCount;
                        $mVariant = match ($mForm->status) {
                            'published' => 'success',
                            'closed' => 'danger',
                            default => 'muted',
                        };
                        $mLabel = match ($mForm->status) {
                            'published' => __('Published'),
                            'closed' => __('Closed'),
                            default => __('Draft'),
                        };
                    @endphp
                    <x-admin.mobile.list-row
                        :href="$mEditUrl"
                        :title="$mForm->title_en"
                        :subtitle="$mSub"
                        :status="$mVariant"
                        :status-label="$mLabel" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-list-checks text-3xl"></i>
                    <p class="text-sm">{{ __('No forms yet') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    <x-admin.mobile.fab wire:click="createForm" icon="plus" :label="__('New form')" class="md:hidden" />

    {{-- DESKTOP (md+): card with header, search, table --}}
    <div class="hidden md:block border border-border bg-white shadow-sm">
        {{-- Header --}}
        <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
            <div>
                <h1 class="text-base font-semibold text-text">{{ __('Forms') }}</h1>
                <p class="text-sm text-text-muted">{{ __('Build custom forms and collect public submissions.') }}</p>
            </div>
            <button type="button" wire:click="createForm"
                    class="inline-flex items-center gap-1.5 bg-brand-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <i class="ph ph-plus"></i>
                {{ __('New form') }}
            </button>
        </div>

        <div class="border-t border-border"></div>

        {{-- Search --}}
        <div class="admin-toolbar flex flex-wrap items-end gap-3 px-4 py-2">
            <input type="search" wire:model.live.debounce.300ms="search"
                   placeholder="{{ __('Search forms…') }}"
                   class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-72">
            @if ($search)
                <button wire:click="$set('search', '')" class="text-xs font-semibold text-brand-primary hover:underline">{{ __('Clear') }}</button>
            @endif
        </div>

        <div class="border-t border-border"></div>

        <div wire:loading.delay class="flex items-center gap-2 px-4 py-2 text-xs text-text-muted">
            <i class="ph ph-circle-notch animate-spin"></i>
            {{ __('Loading…') }}
        </div>

        {{-- Table --}}
        <div class="overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('Title') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('Status') }}</th>
                        <th class="px-4 py-3 text-center">{{ __('Submissions') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('Public link') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($forms as $form)
                        @php
                            $publicUrl = $this->publicUrl($form);
                            $editUrl = \Illuminate\Support\Facades\Route::has('admin.forms.edit') ? route('admin.forms.edit', $form) : '#';
                            $submissionsUrl = \Illuminate\Support\Facades\Route::has('admin.forms.submissions') ? route('admin.forms.submissions', $form) : '#';
                            $badge = match ($form->status) {
                                'published' => ['label' => __('Published'), 'class' => 'bg-status-success/10 text-status-success'],
                                'closed' => ['label' => __('Closed'), 'class' => 'bg-status-danger/10 text-status-danger'],
                                default => ['label' => __('Draft'), 'class' => 'bg-surface-alt text-text-muted'],
                            };
                        @endphp
                        <tr class="hover:bg-surface-alt/50" wire:key="form-{{ $form->id }}">
                            <td data-label="{{ __('Title') }}" class="px-4 py-3 align-top">
                                <a href="{{ $editUrl }}"
                                   class="font-medium text-text hover:text-brand-primary hover:underline">
                                    {{ $form->title_en }}
                                </a>
                                @if ($form->title_ne)
                                    <div class="text-xs text-text-muted">{{ $form->title_ne }}</div>
                                @endif
                            </td>
                            <td data-label="{{ __('Status') }}" class="px-4 py-3 align-top">
                                <span class="inline-flex items-center px-2 py-0.5 text-xs font-semibold {{ $badge['class'] }}">
                                    {{ $badge['label'] }}
                                </span>
                            </td>
                            <td data-label="{{ __('Submissions') }}" class="px-4 py-3 align-top text-center text-text">{{ $form->submissions_count }}</td>
                            <td data-label="{{ __('Public link') }}" class="px-4 py-3 align-top">
                                <button type="button"
                                        data-copy-link="{{ $publicUrl }}"
                                        title="{{ __('Copy public link') }}"
                                        class="inline-flex items-center gap-1.5 border border-border bg-white px-2.5 py-1 text-xs font-semibold text-text hover:border-brand-primary hover:text-brand-primary">
                                    <i class="ph ph-link"></i>
                                    {{ __('Copy link') }}
                                </button>
                            </td>
                            <td data-actions class="px-4 py-3 align-top text-right">
                                <div class="inline-flex items-center gap-3">
                                    <a href="{{ $submissionsUrl }}"
                                       class="text-brand-primary hover:underline">{{ __('Submissions') }}</a>
                                    <button type="button" wire:click="togglePublish({{ $form->id }})"
                                            class="text-text-muted hover:text-text">
                                        {{ $form->status === 'published' ? __('Close') : __('Publish') }}
                                    </button>
                                    <a href="{{ $editUrl }}"
                                       class="text-brand-primary hover:underline">{{ __('Edit') }}</a>
                                    <button type="button" wire:click="openMembershipConfig({{ $form->id }})"
                                            class="inline-flex items-center gap-1 {{ ($form->settings['feeds_membership'] ?? false) ? 'font-semibold text-brand-primary' : 'text-text-muted hover:text-text' }}">
                                        <i class="ph ph-user-plus"></i>
                                        {{ __('Membership') }}
                                    </button>
                                    <button type="button" wire:click="delete({{ $form->id }})"
                                            onclick="return confirm('{{ __('Delete this form?') }}')"
                                            class="text-status-danger hover:underline">{{ __('Delete') }}</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <x-admin.empty-state icon="ph-list-checks"
                                                      title="{{ __('No forms yet') }}"
                                                      description="{{ __('Create your first form to start collecting submissions.') }}">
                                    <button type="button" wire:click="createForm"
                                            class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-primary/90">
                                        <i class="ph ph-plus"></i>
                                        {{ __('New form') }}
                                    </button>
                                </x-admin.empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    </div>

    @if ($forms->hasPages())
        <div class="border-t border-border px-4 py-3">
            {{ $forms->links() }}
        </div>
    @endif

    {{-- ───────────── "Feeds membership" config modal ───────────── --}}
    @if ($showMembershipModal)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 p-4"
             wire:key="membership-modal">
            <div class="mt-10 w-full max-w-2xl border border-border bg-white shadow-lg">
                <div class="flex items-center justify-between border-b border-border px-4 py-3">
                    <h2 class="text-base font-semibold text-text">{{ __('Route submissions into membership') }}</h2>
                    <button type="button" wire:click="closeMembershipConfig"
                            class="text-text-muted hover:text-text" aria-label="{{ __('Close') }}">
                        <i class="ph ph-x text-lg"></i>
                    </button>
                </div>

                <div class="space-y-4 px-4 py-4">
                    <p class="text-sm text-text-muted">
                        {{ __('When enabled, each new submission to this form automatically creates a membership request for admin review. On approval the applicant becomes a member of the chosen member type.') }}
                    </p>

                    <label class="flex items-center gap-2 text-sm font-medium text-text">
                        <input type="checkbox" wire:model.live="feedsMembership"
                               class="border-border text-brand-primary focus:ring-brand-primary/40">
                        {{ __('This form feeds membership requests') }}
                    </label>

                    @if ($feedsMembership)
                        <div>
                            <label class="mb-1 block text-sm font-medium text-text">{{ __('Target member type') }}</label>
                            <select wire:model="membershipMemberTypeId"
                                    class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                <option value="">{{ __('— Select member type —') }}</option>
                                @foreach ($membershipMemberTypes as $mt)
                                    <option value="{{ $mt->id }}">{{ $mt->name_en }}{{ $mt->name_ne ? ' / '.$mt->name_ne : '' }}</option>
                                @endforeach
                            </select>
                            @error('membershipMemberTypeId')
                                <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                            @enderror
                            @if ($membershipMemberTypes->isEmpty())
                                <p class="mt-1 text-xs text-status-danger">{{ __('No member type is linked to a membership type yet. Link one under Membership → Member Types first.') }}</p>
                            @endif
                        </div>

                        <div>
                            <div class="mb-1 flex items-center justify-between">
                                <label class="block text-sm font-medium text-text">{{ __('Field mapping') }}</label>
                                @error('membershipFieldMap')
                                    <span class="text-xs text-status-danger">{{ $message }}</span>
                                @enderror
                            </div>
                            <p class="mb-2 text-xs text-text-muted">{{ __('Tell membership which form field holds each applicant detail. Unmapped fields are ignored.') }}</p>

                            @forelse ($membershipFields as $field)
                                @php $isFileField = in_array($field->type, $membershipFileFieldTypes, true); @endphp
                                <div class="flex items-center gap-3 border-b border-border/60 py-1.5">
                                    <div class="min-w-0 flex-1">
                                        <div class="truncate text-sm text-text">{{ $field->label_en ?: $field->key }}</div>
                                        <div class="truncate text-xs text-text-muted">{{ $field->key }} · {{ $field->type }}</div>
                                    </div>
                                    <select wire:model="membershipFieldMap.{{ $field->key }}"
                                            class="w-48 border border-border bg-surface px-2 py-1 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                        <option value="">{{ __('— Ignore —') }}</option>
                                        @foreach ($membershipTargets as $target)
                                            {{-- File targets (photo/slip) only from file/image fields --}}
                                            @if (in_array($target, $membershipFileTargets, true) && ! $isFileField)
                                                @continue
                                            @endif
                                            <option value="{{ $target }}">{{ \Illuminate\Support\Str::headline($target) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @empty
                                <p class="text-sm text-text-muted">{{ __('This form has no fields yet. Add fields in the builder first.') }}</p>
                            @endforelse
                        </div>
                    @endif
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-border px-4 py-3">
                    <button type="button" wire:click="closeMembershipConfig"
                            class="border border-border px-3 py-1.5 text-sm font-semibold text-text hover:border-brand-primary hover:text-brand-primary">
                        {{ __('Cancel') }}
                    </button>
                    <button type="button" wire:click="saveMembershipConfig"
                            class="bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        {{ __('Save') }}
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- Copy-public-link handler. Vanilla JS bound at the list level so it
         survives Livewire morphs; the scripts stack flushes at end of <body>
         (after this component renders), so the listener attaches reliably. --}}
    @push('scripts')
        <script>
            document.addEventListener('click', function (e) {
                const btn = e.target.closest('[data-copy-link]');
                if (!btn) return;
                const url = btn.getAttribute('data-copy-link');
                const done = () => {
                    const original = btn.innerHTML;
                    btn.innerHTML = '<i class="ph ph-check"></i> {{ __('Copied') }}';
                    setTimeout(() => { btn.innerHTML = original; }, 1500);
                };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(url).then(done).catch(() => window.prompt('{{ __('Copy this link') }}', url));
                } else {
                    window.prompt('{{ __('Copy this link') }}', url);
                }
            });
        </script>
    @endpush
</div>
