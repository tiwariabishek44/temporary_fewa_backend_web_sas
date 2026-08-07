<div class="space-y-6">
    {{-- MOBILE (md:hidden): V6 detail hero — cover band + overlapping avatar + quick actions --}}
    @php
        $mName = $member->user?->name ?? __('membership.admin.members.unknown_name');
        $mInitial = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($mName, 0, 1)) ?: '?';
        $mPhone = $latestRequest?->phone;
    @endphp
    <div class="md:hidden">
        <a href="{{ route('admin.members.index') }}" class="am-eyebrow inline-flex items-center gap-1 mb-2">
            <i class="ph ph-arrow-left text-[13px]"></i>{{ __('membership.admin.members.back_to_list') }}
        </a>
        <div class="am-hero__cover rounded-t-2xl"></div>
        <div class="am-hero__card">
            <span class="am-hero__avatar" style="background:linear-gradient(135deg,#34D399,#059669)">
                @if ($heroPhoto = $member->profilePhotoUrl())
                    <img src="{{ $heroPhoto }}" alt="" class="h-full w-full object-cover">
                @else
                    {{ $mInitial }}
                @endif
            </span>
            <div class="text-[19px] font-bold leading-tight" style="color:var(--color-text)">{{ $mName }}</div>
            <div class="text-[12.5px] mt-0.5" style="color:var(--color-text-muted)">
                {{ $member->member_code ?? __('membership.admin.members.no_code') }}@if ($member->membershipType?->localized('name')) · {{ $member->membershipType->localized('name') }}@endif
            </div>
            <span @class(['am-status', 'justify-center', 'mt-2', 'am-status--success' => $member->is_active, 'am-status--muted' => ! $member->is_active])>
                <span class="am-status__dot"></span>{{ $member->is_active ? __('membership.admin.members.flags.active') : __('membership.admin.members.flags.inactive') }}
            </span>
            <div class="grid grid-cols-4 gap-2 mt-4">
                <button type="button" wire:click="setTab('edit')" class="am-quick"><span class="am-quick__btn"><i class="ph ph-pencil-simple"></i></span>{{ __('membership.admin.members.mobile_quick.edit') }}</button>
                <button type="button" wire:click="setTab('documents')" class="am-quick"><span class="am-quick__btn"><i class="ph ph-file-text"></i></span>{{ __('membership.admin.members.mobile_quick.docs') }}</button>
                <button type="button" wire:click="setTab('invoices')" class="am-quick"><span class="am-quick__btn"><i class="ph ph-receipt"></i></span>{{ __('membership.admin.members.mobile_quick.invoices') }}</button>
                <button type="button" wire:click="setTab('settings')" class="am-quick"><span class="am-quick__btn"><i class="ph ph-gear"></i></span>{{ __('membership.admin.members.mobile_quick.more') }}</button>
            </div>
        </div>
    </div>

    {{-- Header --}}
    <div class="hidden flex-wrap items-center justify-between gap-4 md:flex">
        <div class="flex items-center gap-4">
            <a href="{{ route('admin.members.index') }}"
                class="inline-flex items-center gap-1 text-sm font-semibold text-brand-primary hover:underline">
                <i class="ph ph-arrow-left"></i>
                {{ __('membership.admin.members.back_to_list') }}
            </a>
            <span class="text-text-muted">/</span>
            <h2 class="text-lg font-semibold text-text">{{ $member->user?->name ?? __('membership.admin.members.unknown_name') }}</h2>
        </div>
        <div class="flex items-center gap-2">
            @if ($member->is_lifetime)
                <span class="inline-flex items-center bg-brand-primary/10 px-3 py-1 text-xs font-semibold text-brand-primary">
                    <i class="ph ph-infinity mr-1"></i>
                    {{ __('membership.admin.types.lifetime_label') }}
                </span>
            @endif
            <span @class([
                'inline-flex items-center px-3 py-1 text-xs font-semibold',
                'bg-status-success/10 text-status-success' => $member->is_active,
                'bg-surface-alt text-text-muted' => ! $member->is_active,
            ])>
                {{ $member->is_active ? __('membership.admin.members.flags.active') : __('membership.admin.members.flags.inactive') }}
            </span>
        </div>
    </div>

    {{-- Profile Card (desktop only — mobile uses the V6 hero above) --}}
    <div class="hidden md:block border border-border bg-white p-6 shadow-sm">
        <div class="flex flex-wrap items-start gap-6">
            @php
                $profileAlt = $member->user?->name
                    ? __('membership.admin.members.profile_photo_alt', ['name' => $member->user->name])
                    : __('membership.admin.members.profile_photo_placeholder_alt');
            @endphp
            <div class="relative h-24 w-24 shrink-0 overflow-hidden border border-border bg-surface">
                @if ($photoUrl = $member->profilePhotoUrl())
                    <img src="{{ $photoUrl }}" alt="{{ $profileAlt }}" class="h-full w-full object-cover">
                @else
                    <span class="flex h-full w-full items-center justify-center text-2xl font-semibold text-text">
                        {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($member->user?->name ?? '?', 0, 1)) }}
                    </span>
                @endif
            </div>
            <div class="flex-1 space-y-3">
                <div class="grid gap-x-8 gap-y-2 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.summary.member_code') }}</dt>
                        <dd class="mt-0.5 text-sm font-semibold text-text">{{ $member->member_code ?? __('membership.admin.members.no_code') }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.summary.email') }}</dt>
                        <dd class="mt-0.5 text-sm text-text">{{ $member->user?->email ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.summary.phone') }}</dt>
                        <dd class="mt-0.5 text-sm text-text">{{ $latestRequest?->phone ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.form.membership_type') }}</dt>
                        <dd class="mt-0.5 text-sm text-text">{{ $member->membershipType?->localized('name') ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.account_source.label') }}</dt>
                        <dd class="mt-0.5 text-sm text-text">{{ __('membership.admin.members.account_source.'.($member->account_source ?? 'self_service')) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.created_by_label') }}</dt>
                        <dd class="mt-0.5 text-sm text-text">{{ $member->createdByAdmin?->name ?? __('membership.admin.members.self_registration') }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.member_since_label') }}</dt>
                        <dd class="mt-0.5 text-sm text-text">{{ $member->created_at?->format('Y-m-d') }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.summary.documents') }}</dt>
                        <dd class="mt-0.5">
                            <span @class([
                                'inline-flex items-center px-2 py-0.5 text-xs font-semibold',
                                'bg-status-danger/10 text-status-danger' => $hasMissingDocuments,
                                'bg-status-success/10 text-status-success' => ! $hasMissingDocuments,
                            ])>
                                {{ $hasMissingDocuments ? __('membership.admin.members.documents_missing') : __('membership.admin.members.documents_complete') }}
                            </span>
                        </dd>
                    </div>
                </div>
                @if ($categories->isNotEmpty())
                    <div class="flex flex-wrap items-center gap-1.5 pt-1">
                        <span class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.categories_label') }}:</span>
                        @foreach ($categories as $category)
                            <span class="inline-flex items-center bg-brand-primary/5 px-2 py-0.5 text-xs font-medium text-brand-primary">{{ $category->localized('name') }}</span>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Tabs --}}
    @php
        // Pharmacy-DDA tab is module-gated: the DDA license info is the ADR
        // precursor, so the tab only shows when the tenant has the adr_reporting
        // module enabled — matched by the server-side abort() guards in
        // MemberForm::setTab/savePharmacyDda.
        $memberTabs = [
            'overview' => ['label' => __('membership.admin.members.tabs.overview'), 'icon' => 'ph-house-simple'],
            'edit' => ['label' => __('membership.admin.members.tabs.edit'), 'icon' => 'ph-pencil-simple'],
            'location' => ['label' => __('membership.admin.members.tabs.location'), 'icon' => 'ph-map-pin'],
            'terms' => ['label' => __('membership.admin.members.tabs.terms'), 'icon' => 'ph-clock-counter-clockwise'],
            'invoices' => ['label' => __('membership.admin.members.tabs.invoices'), 'icon' => 'ph-receipt'],
            'documents' => ['label' => __('documents.title'), 'icon' => 'ph-file-text'],
            'certificates' => ['label' => __('nav.admin.certificates'), 'icon' => 'ph-certificate'],
            'id-card' => ['label' => __('membership.admin.members.tabs.id_card'), 'icon' => 'ph-identification-card'],
        ];

        if (\App\Support\Settings\Settings::isModuleEnabled('adr_reporting')) {
            $memberTabs['pharmacy-dda'] = ['label' => __('membership.admin.members.tabs.pharmacy_dda'), 'icon' => 'ph-pill'];
        }

        $memberTabs['settings'] = ['label' => __('nav.admin.settings'), 'icon' => 'ph-gear'];
    @endphp
    <div class="border-b border-border">
        <nav class="admin-tabs -mb-px flex gap-5 px-1" aria-label="{{ __('membership.admin.members.tabs_aria_label') }}">
            @foreach ($memberTabs as $tab => $meta)
                <button wire:click="setTab('{{ $tab }}')" type="button"
                    @class([
                        'inline-flex items-center gap-1.5 border-b-2 px-1 py-3 text-sm font-semibold transition-colors whitespace-nowrap',
                        'border-brand-primary text-brand-primary' => $activeTab === $tab,
                        'border-transparent text-text-muted hover:border-border hover:text-text' => $activeTab !== $tab,
                    ])>
                    <i class="{{ $meta['icon'] }} text-base"></i>
                    {{ $meta['label'] }}
                </button>
            @endforeach
        </nav>
    </div>

    {{-- Tab Content --}}

    {{-- ===== OVERVIEW TAB ===== --}}
    @if ($activeTab === 'overview')
        <div class="grid gap-3 md:gap-6 lg:grid-cols-2">
            {{-- Current Term --}}
            <section class="am-card border border-border bg-white p-6 shadow-sm">
                <h3 class="flex items-center gap-2 font-semibold text-text">
                    <i class="ph ph-calendar-check text-lg text-brand-primary"></i>
                    {{ __('membership.admin.members.term.title') }}
                </h3>
                @if ($currentTerm)
                    @php
                        $termStatusClass = match ($currentTerm->status) {
                            'active' => 'bg-status-success/10 text-status-success',
                            'expired' => 'bg-status-danger/10 text-status-danger',
                            'suspended' => 'bg-status-warning/10 text-status-warning',
                            default => 'bg-brand-primary/10 text-brand-primary',
                        };
                    @endphp
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex justify-between">
                            <dt class="text-text-muted">{{ __('membership.admin.members.term.status') }}</dt>
                            <dd><span class="inline-flex items-center px-2 py-0.5 text-xs font-semibold {{ $termStatusClass }}">{{ $statusOptions[$currentTerm->status] ?? ucfirst($currentTerm->status) }}</span></dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-text-muted">{{ __('membership.admin.members.term.start') }}</dt>
                            <dd class="font-semibold text-text">{{ optional($currentTerm->term_start)?->format('Y-m-d') ?? '—' }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-text-muted">{{ __('membership.admin.members.term.end') }}</dt>
                            <dd class="font-semibold text-text">{{ optional($currentTerm->term_end)?->format('Y-m-d') ?? __('membership.admin.members.term_no_end') }}</dd>
                        </div>
                        @if ($currentTerm->grace_expires_at)
                            <div class="flex justify-between">
                                <dt class="text-text-muted">{{ __('membership.admin.members.grace_period_ends_label') }}</dt>
                                <dd class="font-semibold text-text">{{ $currentTerm->grace_expires_at->format('Y-m-d') }}</dd>
                            </div>
                        @endif
                        <div class="flex justify-between">
                            <dt class="text-text-muted">{{ __('membership.admin.members.term.invoices') }}</dt>
                            <dd class="font-semibold text-text">{{ $currentTerm->invoices->count() }}</dd>
                        </div>
                        @if ($currentTerm->approver)
                            <div class="flex justify-between">
                                <dt class="text-text-muted">{{ __('membership.admin.members.approved_by_label') }}</dt>
                                <dd class="text-text">{{ $currentTerm->approver->name }} <span class="text-xs text-text-muted">{{ optional($currentTerm->approved_at)?->format('Y-m-d') }}</span></dd>
                            </div>
                        @endif
                    </dl>
                @else
                    <p class="mt-4 text-sm text-text-muted">{{ __('membership.admin.members.term.empty') }}</p>
                @endif
            </section>

            {{-- Registration Fields --}}
            <section class="am-card border border-border bg-white p-6 shadow-sm">
                <h3 class="flex items-center gap-2 font-semibold text-text">
                    <i class="ph ph-list-bullets text-lg text-brand-primary"></i>
                    {{ __('membership.admin.members.registration_fields_heading') }}
                </h3>
                @if ($latestRequest)
                    @php
                        $fieldValuesMap = $latestRequest->fieldValues?->keyBy('registration_field_id') ?? collect();
                    @endphp
                    <dl class="mt-4 space-y-3 text-sm">
                        @if ($latestRequest->pan_number_en)
                            <div class="flex justify-between">
                                <dt class="text-text-muted">{{ __('membership.admin.members.pan_number_en_label') }}</dt>
                                <dd class="font-semibold text-text">{{ $latestRequest->pan_number_en }}</dd>
                            </div>
                        @endif
                        @if ($latestRequest->pan_number_ne)
                            <div class="flex justify-between">
                                <dt class="text-text-muted">{{ __('membership.admin.members.pan_number_ne_label') }}</dt>
                                <dd class="font-semibold text-text">{{ $latestRequest->pan_number_ne }}</dd>
                            </div>
                        @endif
                        @foreach ($registrationFields as $field)
                            @php $fv = $fieldValuesMap->get($field->id); @endphp
                            @if ($fv && $fv->value)
                                <div class="flex justify-between">
                                    <dt class="text-text-muted">{{ $field->localized('label') }}</dt>
                                    <dd class="font-semibold text-text">{{ $fv->value }}</dd>
                                </div>
                            @endif
                        @endforeach
                    </dl>
                @else
                    <p class="mt-4 text-sm text-text-muted">{{ __('membership.admin.members.no_registration_data') }}</p>
                @endif
            </section>

            {{-- Latest Request Summary --}}
            @if ($latestRequest)
                <section class="am-card border border-border bg-white p-6 shadow-sm">
                    <div class="flex items-center justify-between">
                        <h3 class="flex items-center gap-2 font-semibold text-text">
                            <i class="ph ph-paper-plane-tilt text-lg text-brand-primary"></i>
                            {{ __('membership.admin.members.latest_request.title') }}
                        </h3>
                        <a href="{{ route('admin.members.requests.show', $latestRequest) }}"
                            class="text-sm font-semibold text-brand-primary hover:underline">
                            {{ __('membership.admin.members.latest_request.view_request') }}
                        </a>
                    </div>
                    @php
                        $reqStatusClass = match ($latestRequest->status) {
                            'approved' => 'bg-status-success/10 text-status-success',
                            'rejected' => 'bg-status-danger/10 text-status-danger',
                            'needs_more_info' => 'bg-status-warning/10 text-status-warning',
                            default => 'bg-brand-primary/10 text-brand-primary',
                        };
                    @endphp
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex justify-between">
                            <dt class="text-text-muted">{{ __('membership.admin.members.status_label') }}</dt>
                            <dd><span class="inline-flex items-center px-2 py-0.5 text-xs font-semibold {{ $reqStatusClass }}">{{ __('membership.status.'.$latestRequest->status) }}</span></dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-text-muted">{{ __('membership.admin.members.latest_request.submitted') }}</dt>
                            <dd class="font-semibold text-text">{{ optional($latestRequest->submitted_at)?->format('Y-m-d H:i') ?? '—' }}</dd>
                        </div>
                        @if ($latestRequest->reviewer)
                            <div class="flex justify-between">
                                <dt class="text-text-muted">{{ __('membership.admin.members.reviewed_by_label') }}</dt>
                                <dd class="text-text">{{ $latestRequest->reviewer->name }} <span class="text-xs text-text-muted">{{ optional($latestRequest->reviewed_at)?->format('Y-m-d') }}</span></dd>
                            </div>
                        @endif
                        @if ($latestRequest->review_notes)
                            <div>
                                <dt class="text-text-muted">{{ __('membership.admin.form.notes') }}</dt>
                                <dd class="mt-1 text-text">{{ $latestRequest->review_notes }}</dd>
                            </div>
                        @endif
                    </dl>
                </section>
            @endif

            {{-- Suspension Info --}}
            @if ($member->suspended_at)
                <section class="border border-status-danger/30 bg-status-danger/5 p-6 shadow-sm">
                    <h3 class="flex items-center gap-2 font-semibold text-status-danger">
                        <i class="ph ph-warning text-lg"></i>
                        {{ __('membership.admin.members.suspension_details_heading') }}
                    </h3>
                    <dl class="mt-4 space-y-3 text-sm">
                        <div class="flex justify-between">
                            <dt class="text-text-muted">{{ __('membership.admin.members.suspended_at_label') }}</dt>
                            <dd class="font-semibold text-text">{{ $member->suspended_at->format('Y-m-d H:i') }}</dd>
                        </div>
                        @if ($member->suspension_reason)
                            <div>
                                <dt class="text-text-muted">{{ __('membership.admin.members.reason_label') }}</dt>
                                <dd class="mt-1 text-text">{{ $member->suspension_reason }}</dd>
                            </div>
                        @endif
                    </dl>
                </section>
            @endif
        </div>

    {{-- ===== EDIT TAB ===== --}}
    @elseif ($activeTab === 'edit')
        <div class="grid gap-6 lg:grid-cols-3">
            <form wire:submit.prevent="save" class="space-y-6 border border-border bg-white p-6 shadow-sm lg:col-span-2">
                <h3 class="flex items-center gap-2 font-semibold text-text">
                    <i class="ph ph-pencil-simple text-lg text-brand-primary"></i>
                    {{ __('membership.admin.members.edit_member_heading') }}
                </h3>
                <div class="grid gap-4 md:grid-cols-2">
                    <div class="space-y-2">
                        <label class="flex items-center gap-1 text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('membership.admin.members.form.membership_type') }}
                            <span class="text-status-danger">*</span>
                        </label>
                        <x-admin.select wire:model="membershipTypeId"
                            class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            <option value="">{{ __('membership.admin.members.form.membership_type_placeholder') }}</option>
                            @foreach ($membershipTypes as $type)
                                <option value="{{ $type->id }}">{{ $type->localized('name') }}</option>
                            @endforeach
                        </x-admin.select>
                        @error('membershipTypeId')
                            <p class="text-xs text-status-danger">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="space-y-2">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('membership.admin.members.form.member_code') }}
                        </label>
                        <input type="text" wire:model.defer="memberCode"
                            class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                            placeholder="TTYYSSSSS">
                        @error('memberCode')
                            <p class="text-xs text-status-danger">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-6">
                    <label class="inline-flex items-center gap-2 text-sm text-text">
                        <input type="checkbox" wire:model="isActive" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                        {{ __('membership.admin.members.form.is_active') }}
                    </label>
                    <div class="space-y-2">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('membership.admin.members.form.term_status') }}
                        </label>
                        <x-admin.select wire:model="termStatus"
                            class="border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @foreach ($statusOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </x-admin.select>
                    </div>
                </div>

                <div class="flex items-center justify-end border-t border-border pt-4">
                    <button type="submit"
                        class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">
                        <i class="ph ph-floppy-disk"></i>
                        {{ __('membership.admin.members.form.save') }}
                    </button>
                </div>
            </form>

            {{-- Documents Pending Upload (sidebar) --}}
            <div class="space-y-6">
                @if ($member->documents_pending && $documentRequirements->isNotEmpty())
                    <section class="border border-status-warning bg-status-warning/5 p-6 shadow-sm">
                        <h3 class="flex items-center gap-2 font-semibold text-status-warning">
                            <i class="ph ph-warning text-lg"></i>
                            {{ __('membership.admin.members.documents_pending_heading') }}
                        </h3>
                        <p class="mt-1 text-sm text-text-muted">
                            {{ __('membership.admin.members.documents_pending_hint') }}
                        </p>

                        @php
                            $existingDocs = $member->latestMembershipRequest?->documents?->keyBy('document_type_id') ?? collect();
                        @endphp

                        <div class="mt-4 space-y-3">
                            @foreach ($documentRequirements as $requirement)
                                @php
                                    $docTypeId = $requirement['document_type_id'];
                                    $existingDoc = $existingDocs->get($docTypeId);
                                @endphp
                                <div class="space-y-1">
                                    <label class="flex items-center gap-1 text-xs font-semibold uppercase tracking-wide text-text-muted">
                                        {{ app()->getLocale() === 'ne' ? ($requirement['name_ne'] ?: $requirement['name_en']) : $requirement['name_en'] }}
                                        @if ($requirement['requirement'] === 'required')
                                            <span class="text-status-danger">*</span>
                                        @endif
                                    </label>
                                    @if ($existingDoc)
                                        <p class="text-xs text-status-success">{{ __('membership.admin.members.uploaded_file_label', ['name' => $existingDoc->original_name]) }}</p>
                                    @endif
                                    <input type="file"
                                        wire:model="pendingDocuments.{{ $docTypeId }}"
                                        class="w-full border border-border bg-white px-2 py-1 text-xs focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                </div>
                            @endforeach

                            <div class="flex justify-end pt-2">
                                <button type="button"
                                    wire:click="uploadDocuments"
                                    wire:loading.attr="disabled"
                                    class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    <span wire:loading.remove wire:target="uploadDocuments">{{ __('membership.admin.members.upload_documents_button') }}</span>
                                    <span wire:loading wire:target="uploadDocuments">{{ __('membership.admin.members.uploading_label') }}</span>
                                </button>
                            </div>
                        </div>
                    </section>
                @endif
            </div>
        </div>

    {{-- ===== SETTINGS TAB ===== --}}
    @elseif ($activeTab === 'settings')
        <div class="grid gap-6 lg:grid-cols-2">
            {{-- Profile Banner --}}
            <form wire:submit.prevent="saveProfileBanner" class="space-y-4 border border-border bg-white p-6 shadow-sm lg:col-span-2">
                <h3 class="flex items-center gap-2 font-semibold text-text">
                    <i class="ph ph-image text-lg text-brand-primary"></i>
                    {{ __('membership.admin.members.profile_banner_heading') }}
                </h3>
                <p class="text-xs text-text-muted">
                    {{ __('membership.admin.members.profile_banner_hint') }}
                </p>

                @php
                    $bannerUrl = $member->user?->profileBannerUrl();
                @endphp

                <div class="aspect-[16/9] w-full max-w-sm overflow-hidden border border-border bg-surface">
                    @if ($bannerUrl)
                        <img src="{{ $bannerUrl }}" alt="{{ __('membership.admin.members.profile_banner_alt') }}" class="h-full w-full object-cover">
                    @else
                        <div class="flex h-full w-full items-center justify-center text-xs text-text-muted">
                            {{ __('membership.admin.members.no_banner_uploaded') }}
                        </div>
                    @endif
                </div>

                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.upload_new_banner_label') }}</label>
                    <input type="file" wire:model="profileBannerUpload" accept="image/png,image/jpeg,image/webp"
                        class="block w-full text-sm text-text file:mr-3 file:border file:border-border file:bg-surface file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-text hover:file:bg-surface-alt">
                    @error('profileBannerUpload')
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex flex-wrap items-center justify-end gap-3 border-t border-border pt-3">
                    @if ($bannerUrl)
                        <button type="button" wire:click="deleteProfileBanner"
                            wire:confirm="{{ __('membership.admin.members.remove_banner_confirm') }}"
                            class="inline-flex items-center gap-2 border border-status-danger bg-white px-3 py-1.5 text-xs font-semibold text-status-danger hover:bg-status-danger/5">
                            <i class="ph ph-trash"></i>
                            {{ __('membership.admin.members.remove_banner_button') }}
                        </button>
                    @endif
                    <button type="submit" @disabled(! $profileBannerUpload)
                        class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40 disabled:cursor-not-allowed disabled:opacity-50"
                        wire:loading.attr="disabled" wire:target="saveProfileBanner,profileBannerUpload">
                        <i class="ph ph-upload-simple"></i>
                        <span wire:loading.remove wire:target="saveProfileBanner,profileBannerUpload">{{ __('membership.admin.members.upload_banner_button') }}</span>
                        <span wire:loading wire:target="saveProfileBanner,profileBannerUpload">{{ __('membership.admin.members.saving_label') }}</span>
                    </button>
                </div>
            </form>

            {{-- Profile Photo --}}
            <form wire:submit.prevent="saveProfilePhoto" class="space-y-4 border border-border bg-white p-6 shadow-sm lg:col-span-2">
                <h3 class="flex items-center gap-2 font-semibold text-text">
                    <i class="ph ph-user-circle text-lg text-brand-primary"></i>
                    {{ __('membership.admin.members.profile_photo_heading') }}
                </h3>
                <p class="text-xs text-text-muted">
                    {{ __('membership.admin.members.profile_photo_hint') }}
                </p>

                @php
                    $photoUrl = $member->profilePhotoUrl();
                @endphp

                {{-- Crop-before-upload: the aspect ratio is enforced client-side (Cropper.js)
                     BEFORE the blob ever reaches profilePhotoUpload, so the server-side
                     ApproximateAspectRatio(1) rule in saveProfilePhoto() always passes now —
                     no more "incorrect aspect ratio" rejections. Manual-submit staging
                     (mirrors news-form.blade.php's heroUpload): the cropped blob lands in
                     $profilePhotoUpload and just sits there until the Upload Photo button
                     below calls saveProfilePhoto(); no updatedProfilePhotoUpload() hook. --}}
                <x-image-cropper
                    name="profilePhotoUpload"
                    :aspect-ratio="1"
                    :preview="$photoUrl"
                    :remove-action="$photoUrl ? 'deleteProfilePhoto' : null"
                    preview-class="h-32 w-32 object-cover"
                    stacked
                />

                <div class="flex flex-wrap items-center justify-end gap-3 border-t border-border pt-3">
                    <button type="submit" @disabled(! $profilePhotoUpload)
                        class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40 disabled:cursor-not-allowed disabled:opacity-50"
                        wire:loading.attr="disabled" wire:target="saveProfilePhoto,profilePhotoUpload">
                        <i class="ph ph-upload-simple"></i>
                        <span wire:loading.remove wire:target="saveProfilePhoto,profilePhotoUpload">{{ __('membership.admin.members.upload_photo_button') }}</span>
                        <span wire:loading wire:target="saveProfilePhoto,profilePhotoUpload">{{ __('membership.admin.members.saving_label') }}</span>
                    </button>
                </div>
            </form>

            {{-- Change Email --}}
            <form wire:submit.prevent="updateEmail" class="space-y-4 border border-border bg-white p-6 shadow-sm">
                <h3 class="flex items-center gap-2 font-semibold text-text">
                    <i class="ph ph-envelope text-lg text-brand-primary"></i>
                    {{ __('membership.admin.members.change_email_heading') }}
                </h3>
                <p class="text-xs text-text-muted">
                    {{ __('membership.admin.members.change_email_hint') }}
                </p>
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.email_label') }}</label>
                    <input type="email" wire:model.defer="accountEmail"
                        class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        placeholder="member@example.com">
                    @error('accountEmail')
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
                <div class="flex justify-end border-t border-border pt-3">
                    <button type="submit"
                        class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        wire:loading.attr="disabled" wire:target="updateEmail">
                        <i class="ph ph-floppy-disk"></i>
                        <span wire:loading.remove wire:target="updateEmail">{{ __('membership.admin.members.update_email_button') }}</span>
                        <span wire:loading wire:target="updateEmail">{{ __('membership.admin.members.saving_label') }}</span>
                    </button>
                </div>
            </form>

            {{-- Change Password --}}
            <form wire:submit.prevent="updatePassword" class="space-y-4 border border-border bg-white p-6 shadow-sm">
                <h3 class="flex items-center gap-2 font-semibold text-text">
                    <i class="ph ph-lock-key text-lg text-brand-primary"></i>
                    {{ __('membership.admin.members.reset_password_heading') }}
                </h3>
                <p class="text-xs text-text-muted">
                    {{ __('membership.admin.members.reset_password_hint') }}
                </p>
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.new_password_label') }}</label>
                    <input type="password" wire:model.defer="accountPassword" autocomplete="new-password"
                        class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        placeholder="••••••••">
                    @error('accountPassword')
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.confirm_password_label') }}</label>
                    <input type="password" wire:model.defer="accountPasswordConfirmation" autocomplete="new-password"
                        class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        placeholder="••••••••">
                </div>
                <div class="flex justify-end border-t border-border pt-3">
                    <button type="submit"
                        class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        wire:loading.attr="disabled" wire:target="updatePassword">
                        <i class="ph ph-key"></i>
                        <span wire:loading.remove wire:target="updatePassword">{{ __('membership.admin.members.update_password_button') }}</span>
                        <span wire:loading wire:target="updatePassword">{{ __('membership.admin.members.saving_label') }}</span>
                    </button>
                </div>
            </form>
        </div>

    {{-- ===== LOCATION & MAP TAB ===== --}}
    @elseif ($activeTab === 'location')
        @php $addressKinds = $this->addressKinds(); @endphp
        {{-- Structured address editor — ADDITIVE, gated on config + membership type.
             Saving the permanent address DERIVES the province/district/local level
             triple below it (§6), so this is the structured upstream of the legacy
             cascade rather than a competitor to it. Schema-driven; no country logic. --}}
        @if (! empty($addressKinds))
            <form wire:submit.prevent="saveMemberAddresses" class="mb-6 space-y-6 border border-border bg-white p-6 shadow-sm">
                <h3 class="flex items-center gap-2 font-semibold text-text">
                    <i class="ph ph-globe-hemisphere-east text-lg text-brand-primary"></i>
                    {{ __('address.kinds.permanent') }} / {{ __('address.kinds.temporary') }}
                </h3>

                @foreach ($addressKinds as $addressKind)
                    @php $picker = $this->addressPickerFor($addressKind); @endphp
                    <x-address.picker
                        :kind="$addressKind"
                        :fields="$picker['fields']"
                        :searchable="$picker['searchable']"
                        :countries="$picker['countries']"
                        :values="$picker['values']"
                        :required="$picker['required']" />
                @endforeach

                <div class="flex justify-end border-t border-border pt-3">
                    <button type="submit"
                        class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        wire:loading.attr="disabled" wire:target="saveMemberAddresses">
                        <i class="ph ph-floppy-disk"></i>
                        <span wire:loading.remove wire:target="saveMemberAddresses">{{ __('membership.admin.members.save_addresses_button') }}</span>
                        <span wire:loading wire:target="saveMemberAddresses">{{ __('membership.admin.members.saving_label') }}</span>
                    </button>
                </div>
            </form>
        @endif

        <div class="grid gap-6 lg:grid-cols-2">
            {{-- Location Editor --}}
            <form wire:submit.prevent="saveLocation" class="space-y-4 border border-border bg-white p-6 shadow-sm">
                <h3 class="flex items-center gap-2 font-semibold text-text">
                    <i class="ph ph-map-pin text-lg text-brand-primary"></i>
                    {{ __('membership.admin.members.edit_location_heading') }}
                </h3>
                <div class="grid gap-3 md:grid-cols-3">
                    <div class="space-y-1">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.province_label') }}</label>
                        <x-admin.select wire:model.live="provinceId"
                            class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            <option value="">{{ __('membership.admin.members.select_province') }}</option>
                            @foreach ($provinces as $province)
                                <option value="{{ $province->id }}">{{ $province->localized('name') }}</option>
                            @endforeach
                        </x-admin.select>
                        @error('provinceId') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="space-y-1">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.district_label') }}</label>
                        <x-admin.select wire:model.live="districtId" :disabled="! $provinceId"
                            class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 disabled:cursor-not-allowed disabled:opacity-60">
                            <option value="">{{ __('membership.admin.members.select_district') }}</option>
                            @foreach ($districts as $district)
                                <option value="{{ $district->id }}">{{ $district->localized('name') }}</option>
                            @endforeach
                        </x-admin.select>
                        @error('districtId') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                    <div class="space-y-1">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.members.local_level_label') }}</label>
                        <x-admin.select wire:model.defer="localLevelId" :disabled="! $districtId"
                            class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 disabled:cursor-not-allowed disabled:opacity-60">
                            <option value="">{{ __('membership.admin.members.select_local_level') }}</option>
                            @foreach ($localLevels as $localLevel)
                                <option value="{{ $localLevel->id }}">{{ $localLevel->localized('name') }}</option>
                            @endforeach
                        </x-admin.select>
                        @error('localLevelId') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                    </div>
                </div>


                <div class="flex justify-end border-t border-border pt-3">
                    <button type="submit"
                        class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        wire:loading.attr="disabled" wire:target="saveLocation">
                        <i class="ph ph-floppy-disk"></i>
                        <span wire:loading.remove wire:target="saveLocation">{{ __('membership.admin.members.save_location_button') }}</span>
                        <span wire:loading wire:target="saveLocation">{{ __('membership.admin.members.saving_label') }}</span>
                    </button>
                </div>
            </form>

        </div>

    {{-- ===== MEMBERSHIP HISTORY TAB ===== --}}
    @elseif ($activeTab === 'terms')
        <section class="border border-border bg-white shadow-sm">
            <div class="border-b border-border px-6 py-4">
                <h3 class="flex items-center gap-2 font-semibold text-text">
                    <i class="ph ph-clock-counter-clockwise text-lg text-brand-primary"></i>
                    {{ __('membership.admin.members.all_terms_heading') }}
                </h3>
            </div>
            @if ($allTerms->isNotEmpty())
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-border text-sm">
                        <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                            <tr>
                                <th class="px-4 py-3 text-left">#</th>
                                <th class="px-4 py-3 text-left">{{ __('membership.admin.members.term.status') }}</th>
                                <th class="px-4 py-3 text-left">{{ __('membership.admin.members.term.start') }}</th>
                                <th class="px-4 py-3 text-left">{{ __('membership.admin.members.term.end') }}</th>
                                <th class="px-4 py-3 text-left">{{ __('membership.admin.members.plan_label') }}</th>
                                <th class="px-4 py-3 text-left">{{ __('membership.admin.members.approved_by_label') }}</th>
                                <th class="px-4 py-3 text-right">{{ __('membership.admin.members.term.invoices') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @foreach ($allTerms as $i => $term)
                                @php
                                    $tClass = match ($term->status) {
                                        'active' => 'bg-status-success/10 text-status-success',
                                        'expired' => 'bg-status-danger/10 text-status-danger',
                                        'suspended' => 'bg-status-warning/10 text-status-warning',
                                        default => 'bg-brand-primary/10 text-brand-primary',
                                    };
                                @endphp
                                <tr class="hover:bg-surface-alt/50">
                                    <td class="px-4 py-3 text-text-muted">{{ $allTerms->count() - $i }}</td>
                                    <td class="px-4 py-3"><span class="inline-flex items-center px-2 py-0.5 text-xs font-semibold {{ $tClass }}">{{ $statusOptions[$term->status] ?? ucfirst($term->status) }}</span></td>
                                    <td class="px-4 py-3 text-text">{{ optional($term->term_start)?->format('Y-m-d') ?? '—' }}</td>
                                    <td class="px-4 py-3 text-text">{{ optional($term->term_end)?->format('Y-m-d') ?? __('membership.admin.members.lifetime_label') }}</td>
                                    <td class="px-4 py-3 text-text">{{ $term->membershipType?->localized('name') ?? '—' }}</td>
                                    <td class="px-4 py-3 text-text">{{ $term->approver?->name ?? '—' }}</td>
                                    <td class="px-4 py-3 text-right text-text">{{ $term->invoices->count() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="px-6 py-8">
                    <x-admin.empty-state icon="ph-clock-counter-clockwise" :title="__('membership.admin.members.all_terms_heading')" :description="__('membership.admin.members.no_terms_hint')" />
                </div>
            @endif
        </section>

    {{-- ===== INVOICES & PAYMENTS TAB ===== --}}
    @elseif ($activeTab === 'invoices')
        <section class="border border-border bg-white shadow-sm">
            <div class="border-b border-border px-6 py-4">
                <h3 class="flex items-center gap-2 font-semibold text-text">
                    <i class="ph ph-receipt text-lg text-brand-primary"></i>
                    {{ __('membership.admin.members.tabs.invoices') }}
                </h3>
            </div>
            @if ($allInvoices->isNotEmpty())
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-border text-sm">
                        <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                            <tr>
                                <th class="px-4 py-3 text-left">{{ __('membership.admin.members.reference_label') }}</th>
                                <th class="px-4 py-3 text-left">{{ __('membership.admin.members.type_label') }}</th>
                                <th class="px-4 py-3 text-right">{{ __('membership.admin.members.amount_npr_label') }}</th>
                                <th class="px-4 py-3 text-left">{{ __('membership.admin.members.status_label') }}</th>
                                <th class="px-4 py-3 text-left">{{ __('membership.admin.members.issued_label') }}</th>
                                <th class="px-4 py-3 text-left">{{ __('membership.admin.members.due_label') }}</th>
                                <th class="px-4 py-3 text-left">{{ __('membership.admin.members.paid_label') }}</th>
                                <th class="px-4 py-3 text-left">{{ __('membership.admin.members.method_label') }}</th>
                                <th class="px-4 py-3 text-right">{{ __('nav.admin.payments') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @foreach ($allInvoices as $invoice)
                                @php
                                    $invClass = match ($invoice->status) {
                                        'paid' => 'bg-status-success/10 text-status-success',
                                        'void' => 'bg-surface-alt text-text-muted',
                                        'issued' => 'bg-brand-primary/10 text-brand-primary',
                                        default => 'bg-brand-primary/10 text-brand-primary',
                                    };
                                @endphp
                                <tr class="hover:bg-surface-alt/50">
                                    <td class="px-4 py-3 font-mono text-xs text-text">{{ $invoice->reference_no ?? '#'.$invoice->id }}</td>
                                    <td class="px-4 py-3 text-text">{{ $invoice->invoice_type ? __('payments.invoice_types.'.$invoice->invoice_type) : '—' }}</td>
                                    <td class="px-4 py-3 text-right font-semibold text-text">{{ number_format((float) $invoice->amount_npr, 2) }}</td>
                                    <td class="px-4 py-3"><span class="inline-flex items-center px-2 py-0.5 text-xs font-semibold {{ $invClass }}">{{ __('payments.status.'.$invoice->status) }}</span></td>
                                    <td class="px-4 py-3 text-text">{{ optional($invoice->issued_at)?->format('Y-m-d') ?? '—' }}</td>
                                    <td class="px-4 py-3 text-text">{{ optional($invoice->due_at)?->format('Y-m-d') ?? '—' }}</td>
                                    <td class="px-4 py-3 text-text">{{ optional($invoice->paid_at)?->format('Y-m-d') ?? '—' }}</td>
                                    {{-- `payment_methods.name` is a hybrid-JSON i18n base (a `{"en":..,"ne":..}`
                                         map cast to array), NOT a string — reading it bare handed an array to
                                         Blade's e()/htmlspecialchars() and 500'd this tab. localized() is the
                                         canonical locale-aware read for a translatable base. --}}
                                    <td class="px-4 py-3 text-text">{{ $invoice->paymentMethod?->localized('name') ?? '—' }}</td>
                                    <td class="px-4 py-3 text-right text-text">{{ $invoice->payments->count() }}</td>
                                </tr>
                                @if ($invoice->payments->isNotEmpty())
                                    @foreach ($invoice->payments as $payment)
                                        @php
                                            $payClass = match ($payment->status) {
                                                'succeeded' => 'bg-status-success/10 text-status-success',
                                                'failed' => 'bg-status-danger/10 text-status-danger',
                                                'reversed' => 'bg-status-warning/10 text-status-warning',
                                                default => 'bg-brand-primary/10 text-brand-primary',
                                            };
                                        @endphp
                                        <tr class="bg-surface-alt/30">
                                            <td class="px-4 py-2 pl-10 text-xs text-text-muted" colspan="2">
                                                <i class="ph ph-arrow-bend-down-right mr-1"></i>
                                                {{ ucfirst(str_replace('_', ' ', $payment->method)) }}
                                                @if ($payment->txn_ref)
                                                    <span class="font-mono">({{ $payment->txn_ref }})</span>
                                                @endif
                                            </td>
                                            <td class="px-4 py-2 text-right text-xs font-semibold text-text">{{ number_format((float) $payment->amount_npr, 2) }}</td>
                                            <td class="px-4 py-2"><span class="inline-flex items-center px-2 py-0.5 text-xs font-semibold {{ $payClass }}">{{ __('payments.status.'.$payment->status) }}</span></td>
                                            <td class="px-4 py-2 text-xs text-text">{{ optional($payment->submitted_at)?->format('Y-m-d') ?? '—' }}</td>
                                            <td class="px-4 py-2 text-xs text-text" colspan="2">
                                                @if ($payment->reviewed_by)
                                                    {{ __('membership.admin.members.reviewed_label') }} {{ optional($payment->reviewed_at)?->format('Y-m-d') }}
                                                @endif
                                            </td>
                                            <td class="px-4 py-2" colspan="2"></td>
                                        </tr>
                                    @endforeach
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="px-6 py-8">
                    <x-admin.empty-state icon="ph-receipt" :title="__('membership.admin.members.no_invoices_heading')" :description="__('membership.admin.members.no_invoices_hint')" />
                </div>
            @endif
        </section>

    {{-- ===== DOCUMENTS TAB ===== --}}
    @elseif ($activeTab === 'documents')
        <div
            class="space-y-6"
            x-data="{
                open: false,
                url: '',
                downloadUrl: '',
                title: '',
                openDoc(previewUrl, downloadUrl, title) { this.url = previewUrl; this.downloadUrl = downloadUrl; this.title = title; this.open = true; },
                closeDoc() { this.open = false; this.url = ''; this.downloadUrl = ''; },
            }"
            x-on:keydown.escape.window="closeDoc()"
        >
            {{-- Request Documents --}}
            @if ($latestRequest && $latestRequest->documents->isNotEmpty())
                <section class="border border-border bg-white shadow-sm">
                    <div class="border-b border-border px-6 py-4">
                        <h3 class="flex items-center gap-2 font-semibold text-text">
                            <i class="ph ph-file-text text-lg text-brand-primary"></i>
                            {{ __('membership.admin.members.request_documents_heading') }}
                        </h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-border text-sm">
                            <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                                <tr>
                                    <th class="px-4 py-3 text-left">{{ __('membership.admin.members.document_type_label') }}</th>
                                    <th class="px-4 py-3 text-left">{{ __('membership.admin.members.status_label') }}</th>
                                    <th class="px-4 py-3 text-left">{{ __('membership.admin.members.actions_label') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                @foreach ($latestRequest->documents as $doc)
                                    @php
                                        $docClass = match ($doc->status) {
                                            'approved' => 'bg-status-success/10 text-status-success',
                                            'rejected' => 'bg-status-danger/10 text-status-danger',
                                            default => 'bg-status-warning/10 text-status-warning',
                                        };
                                        $previewUrl = $doc->previewUrl();
                                        $downloadUrl = $doc->fileUrl();
                                        $docTypeName = $doc->documentType?->localized('name') ?? __('membership.admin.members.unknown');
                                        $docTitle = $docTypeName.' — '.($doc->original_name ?? '');
                                    @endphp
                                    <tr class="hover:bg-surface-alt/50">
                                        <td class="px-4 py-3 text-text">{{ $docTypeName }}</td>
                                        <td class="px-4 py-3"><span class="inline-flex items-center px-2 py-0.5 text-xs font-semibold {{ $docClass }}">{{ __('membership.documents.status.'.$doc->status) }}</span></td>
                                        <td class="px-4 py-3">
                                            @if ($previewUrl)
                                                <button type="button"
                                                    class="inline-flex items-center gap-1 text-sm font-semibold text-brand-primary transition hover:underline"
                                                    x-on:click="openDoc(@js($previewUrl), @js($downloadUrl), @js($docTitle))">
                                                    <i class="ph ph-eye text-base"></i>
                                                    {{ __('documents.preview.view_button') }}
                                                </button>
                                            @else
                                                <span class="text-xs text-text-muted">{{ __('documents.preview.not_uploaded') }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            {{-- Term Documents --}}
            @if ($currentTerm && $currentTerm->memberDocuments->isNotEmpty())
                <section class="border border-border bg-white shadow-sm">
                    <div class="border-b border-border px-6 py-4">
                        <h3 class="flex items-center gap-2 font-semibold text-text">
                            <i class="ph ph-folder-open text-lg text-brand-primary"></i>
                            {{ __('membership.admin.members.current_term_documents_heading') }}
                        </h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-border text-sm">
                            <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                                <tr>
                                    <th class="px-4 py-3 text-left">{{ __('membership.admin.members.document_type_label') }}</th>
                                    <th class="px-4 py-3 text-left">{{ __('membership.admin.members.status_label') }}</th>
                                    <th class="px-4 py-3 text-left">{{ __('membership.admin.members.uploaded_label') }}</th>
                                    <th class="px-4 py-3 text-left">{{ __('membership.admin.members.actions_label') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                @foreach ($currentTerm->memberDocuments as $doc)
                                    @php
                                        $mdClass = match ($doc->status) {
                                            'approved' => 'bg-status-success/10 text-status-success',
                                            'rejected' => 'bg-status-danger/10 text-status-danger',
                                            default => 'bg-status-warning/10 text-status-warning',
                                        };
                                        $previewUrl = $doc->previewUrl();
                                        $downloadUrl = $doc->fileUrl();
                                        $mdTypeName = $doc->documentType?->localized('name') ?? __('membership.admin.members.unknown');
                                        $docTitle = $mdTypeName.' — '.($doc->file?->original_name ?? '');
                                    @endphp
                                    <tr class="hover:bg-surface-alt/50">
                                        <td class="px-4 py-3 text-text">{{ $mdTypeName }}</td>
                                        <td class="px-4 py-3"><span class="inline-flex items-center px-2 py-0.5 text-xs font-semibold {{ $mdClass }}">{{ __('membership.documents.status.'.$doc->status) }}</span></td>
                                        <td class="px-4 py-3 text-text-muted">{{ $doc->created_at?->format('Y-m-d') }}</td>
                                        <td class="px-4 py-3">
                                            @if ($previewUrl)
                                                <button type="button"
                                                    class="inline-flex items-center gap-1 text-sm font-semibold text-brand-primary transition hover:underline"
                                                    x-on:click="openDoc(@js($previewUrl), @js($downloadUrl), @js($docTitle))">
                                                    <i class="ph ph-eye text-base"></i>
                                                    {{ __('documents.preview.view_button') }}
                                                </button>
                                            @else
                                                <span class="text-xs text-text-muted">{{ __('documents.preview.not_uploaded') }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            {{-- Document Requirements --}}
            @if ($member->membershipType && $membershipTypeRequiredDocs->isNotEmpty())
                <section class="border border-border bg-white p-6 shadow-sm">
                    <h3 class="flex items-center gap-2 font-semibold text-text">
                        <i class="ph ph-list-checks text-lg text-brand-primary"></i>
                        {{ __('membership.admin.members.required_documents_for', ['type' => $member->membershipType->localized('name')]) }}
                    </h3>
                    @php
                        $approvedDocTypes = $latestRequest?->documents?->where('status', 'approved')->pluck('document_type_id')->toArray() ?? [];
                        $locale = app()->getLocale();
                    @endphp
                    <div class="mt-4 space-y-2">
                        @foreach ($membershipTypeRequiredDocs as $req)
                            @php $isUploaded = in_array($req['document_type_id'], $approvedDocTypes); @endphp
                            <div class="flex items-center gap-2 text-sm">
                                <i @class([
                                    'ph text-base',
                                    'ph-check-circle text-status-success' => $isUploaded,
                                    'ph-x-circle text-status-danger' => ! $isUploaded,
                                ])></i>
                                <span class="text-text">{{ $locale === 'ne' ? ($req['name_ne'] ?: $req['name_en']) : $req['name_en'] }}</span>
                                <span @class([
                                    'text-xs',
                                    'text-status-success' => $isUploaded,
                                    'text-status-danger' => ! $isUploaded,
                                ])>{{ $isUploaded ? __('membership.admin.members.uploaded_label') : __('membership.admin.members.missing_label') }}</span>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

            @if ((!$latestRequest || $latestRequest->documents->isEmpty()) && (!$currentTerm || $currentTerm->memberDocuments->isEmpty()))
                <div class="border border-border bg-white px-6 py-8 shadow-sm">
                    <x-admin.empty-state icon="ph-file-text" :title="__('membership.admin.members.no_documents_heading')" :description="__('membership.admin.members.no_documents_hint')" />
                </div>
            @endif

            {{-- Shared document preview modal --}}
            <div
                x-show="open"
                x-cloak
                class="fixed inset-0 z-[80] flex items-center justify-center p-6"
                role="dialog"
                aria-modal="true"
                aria-labelledby="member-document-modal-title"
            >
                <div class="absolute inset-0 bg-black/60" x-on:click="closeDoc()"></div>
                <div
                    class="relative z-[81] w-full max-w-5xl border border-border bg-white shadow-2xl"
                    x-transition:enter="transition-all duration-150 ease-out"
                    x-transition:enter-start="opacity-0 translate-y-1"
                    x-transition:enter-end="opacity-100 translate-y-0"
                    x-transition:leave="transition-all duration-100 ease-in"
                    x-transition:leave-start="opacity-100 translate-y-0"
                    x-transition:leave-end="opacity-0 translate-y-1"
                >
                    <div class="flex items-start justify-between border-b border-border px-6 py-4">
                        <div class="min-w-0">
                            <h2 id="member-document-modal-title" class="truncate text-lg font-semibold text-text" x-text="title"></h2>
                            <p class="mt-1 text-xs text-text-muted">{{ __('documents.preview.subtitle') }}</p>
                        </div>
                        <button
                            type="button"
                            class="ml-4 inline-flex h-10 w-10 items-center justify-center border border-border text-text transition hover:border-brand-primary hover:text-brand-primary"
                            x-on:click="closeDoc()"
                            aria-label="{{ __('documents.preview.close') }}"
                        >
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="px-6 pb-6 pt-4">
                        <iframe
                            x-bind:src="url"
                            class="h-[70vh] w-full border border-border"
                            title="{{ __('documents.preview.frame_title') }}"
                        ></iframe>
                        <div class="mt-4 flex items-center justify-between gap-3 text-sm">
                            <p class="text-xs text-text-muted">{{ __('documents.preview.download_hint') }}</p>
                            <a
                                x-bind:href="downloadUrl"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center gap-2 border border-border px-4 py-2 text-sm font-semibold text-brand-primary transition hover:border-brand-primary hover:bg-brand-primary/5"
                            >
                                {{ __('documents.preview.download_button') }}
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    {{-- ===== CERTIFICATES TAB ===== --}}
    @elseif ($activeTab === 'certificates')
        <section class="border border-border bg-white shadow-sm">
            <div class="border-b border-border px-6 py-4">
                <h3 class="flex items-center gap-2 font-semibold text-text">
                    <i class="ph ph-certificate text-lg text-brand-primary"></i>
                    {{ __('membership.admin.members.issued_certificates_heading') }}
                </h3>
            </div>
            @if ($certificates->isNotEmpty())
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-border text-sm">
                        <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                            <tr>
                                <th class="px-4 py-3 text-left">{{ __('membership.admin.members.serial_label') }}</th>
                                <th class="px-4 py-3 text-left">{{ __('membership.admin.members.template_label') }}</th>
                                <th class="px-4 py-3 text-left">{{ __('membership.admin.members.status_label') }}</th>
                                <th class="px-4 py-3 text-left">{{ __('membership.admin.members.issued_by_label') }}</th>
                                <th class="px-4 py-3 text-left">{{ __('membership.admin.members.issued_at_label') }}</th>
                                <th class="px-4 py-3 text-left">{{ __('membership.admin.members.visible_label') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @foreach ($certificates as $cert)
                                @php
                                    $certClass = $cert->status === 'generated'
                                        ? 'bg-status-success/10 text-status-success'
                                        : 'bg-brand-primary/10 text-brand-primary';
                                @endphp
                                <tr class="hover:bg-surface-alt/50">
                                    <td class="px-4 py-3 font-mono text-xs text-text">{{ $cert->serial ?? '—' }}</td>
                                    <td class="px-4 py-3 text-text">{{ $cert->template?->name ?? '—' }}</td>
                                    <td class="px-4 py-3"><span class="inline-flex items-center px-2 py-0.5 text-xs font-semibold {{ $certClass }}">{{ __('membership.admin.members.certificate_status.'.$cert->status) }}</span></td>
                                    <td class="px-4 py-3 text-text">{{ $cert->issuer?->name ?? '—' }}</td>
                                    <td class="px-4 py-3 text-text">{{ optional($cert->issued_at)?->format('Y-m-d') ?? '—' }}</td>
                                    <td class="px-4 py-3">
                                        <i @class([
                                            'ph text-base',
                                            'ph-eye text-status-success' => $cert->visible_to_member,
                                            'ph-eye-slash text-text-muted' => ! $cert->visible_to_member,
                                        ])></i>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="px-6 py-8">
                    <x-admin.empty-state icon="ph-certificate" :title="__('membership.admin.members.no_certificates_heading')" :description="__('membership.admin.members.no_certificates_hint')" />
                </div>
            @endif
        </section>

    {{-- ===== ID CARD TAB ===== --}}
    @elseif ($activeTab === 'id-card')
        @php
            $idCardName = $member->user?->name ?: '—';
            $idCardCode = $member->member_code ?: '—';
            $idCardTypeLabel = $member->membershipType?->localized('name');
            // Composed from structured location — mirrors IdCards\IssueService::composeAddress().
            $idCardAddress = implode(', ', array_filter([
                $member->localLevel?->localized('name'),
                $member->district?->localized('name'),
                $member->province?->localized('name'),
            ])) ?: null;
            $idCardPhone = $member->user?->phone;
            $idCardEmail = $member->user?->email;
            $idCardIsLifetime = (bool) ($member->is_lifetime || $currentTerm?->is_lifetime);
            $idCardValidity = $idCardIsLifetime
                ? __('membership.admin.members.id_card.lifetime_member')
                : ($currentTerm?->term_end ? __('membership.admin.members.id_card.valid_until', ['date' => $currentTerm->term_end->format('M j, Y')]) : __('membership.status.active'));
        @endphp
        {{-- The preview column is deliberately WIDE (640px, was 420px): it now holds
             BOTH faces side by side, and at 420px two portrait cards were unreadable. --}}
        <div class="grid gap-6 lg:grid-cols-[minmax(0,640px),1fr]">
            {{-- Card preview: the REAL generated card once rendered, a live "generating"
                 state while the async render runs, a failed state, else the legacy mock.
                 NOTE: the images are base64 data-URIs built server-side in
                 MemberForm::idCardIssueImage() (the private disk has no public URL), NOT
                 URLs through admin.id-cards.view — so they carry the freshly-read bytes
                 on every render and need no `?v=` cache-buster. Keep it that way: swap
                 them for a route URL and this panel inherits the 5-minute stale-card bug
                 the grid/modal have to defend against. --}}
            <section class="space-y-3">
                @if ($idCardFrontImage)
                    {{-- Front and back in ONE row. With no back the front must not sit at
                         half width — the grid degrades to a single centred column.
                         data-id-card-faces is the stable test marker; do NOT assert on the
                         Tailwind classes (sm:grid-cols-2 also appears in the actions panel
                         below → false positives). --}}
                    <div class="border border-border bg-surface-alt p-4 shadow-sm">
                        <div class="grid gap-4 {{ $idCardBackImage ? 'grid-cols-2' : 'grid-cols-1' }}"
                            data-id-card-faces="{{ $idCardBackImage ? '2' : '1' }}">
                            <figure>
                                <img src="{{ $idCardFrontImage }}" alt="{{ __('membership.admin.members.id_card.generated_front_alt') }}"
                                    data-id-card-face="front"
                                    class="mx-auto block w-full max-w-[380px] rounded-xl shadow-md">
                                <figcaption class="mt-2 text-center text-[10px] uppercase tracking-widest text-text-muted">
                                    {{ __('membership.admin.members.id_card.front_label') }}
                                </figcaption>
                            </figure>
                            @if ($idCardBackImage)
                                <figure>
                                    <img src="{{ $idCardBackImage }}" alt="{{ __('membership.admin.members.id_card.generated_back_alt') }}"
                                        data-id-card-face="back"
                                        class="mx-auto block w-full max-w-[380px] rounded-xl shadow-md">
                                    <figcaption class="mt-2 text-center text-[10px] uppercase tracking-widest text-text-muted">
                                        {{ __('membership.admin.members.id_card.back_label') }}
                                    </figcaption>
                                </figure>
                            @endif
                        </div>
                    </div>
                    <p class="text-center text-xs text-text-muted">
                        {{ __('membership.admin.members.id_card.actual_card_caption') }}
                        @if ($currentIdCardIssue?->serial)
                            <span class="font-mono">{{ $currentIdCardIssue->serial }}</span>
                        @endif
                    </p>
                @elseif (in_array($idCardRenderState, ['pending', 'rendering'], true))
                    <div wire:poll.2s="$refresh"
                        class="flex min-h-[360px] flex-col items-center justify-center gap-3 border border-border bg-surface-alt p-8 text-center shadow-sm">
                        <i class="ph ph-circle-notch animate-spin text-3xl text-brand-primary"></i>
                        <p class="text-sm font-semibold text-text">{{ __('membership.admin.members.id_card.generating') }}</p>
                        <p class="text-xs text-text-muted">{{ __('membership.admin.members.id_card.generating_hint') }}</p>
                    </div>
                @elseif ($idCardRenderState === 'failed')
                    <div class="flex min-h-[280px] flex-col items-center justify-center gap-3 border border-danger bg-surface-alt p-8 text-center shadow-sm">
                        <i class="ph ph-warning-circle text-3xl text-danger"></i>
                        <p class="text-sm font-semibold text-text">{{ __('membership.admin.members.id_card.render_failed') }}</p>
                        @if ($idCardFailureReason)
                            <p class="break-words text-xs text-text-muted">{{ \Illuminate\Support\Str::limit($idCardFailureReason, 200) }}</p>
                        @endif
                        <p class="text-xs text-text-muted">{{ __('membership.admin.members.id_card.render_failed_hint') }}</p>
                    </div>
                @else
                    {{-- No generated card yet — legacy hand-coded mock so the tab is never empty. --}}
                    <div class="border border-border bg-surface-alt p-4 shadow-sm">
                        <div class="mx-auto" style="width:100%; max-width:380px; aspect-ratio: 638/1012;">
                        <div style="width:100%; height:100%; background:#fff; border-radius:20px; overflow:hidden; box-shadow:0 8px 24px rgba(0,0,0,0.12); display:flex; flex-direction:column;">
                            {{-- Header band --}}
                            <div style="padding:18px 20px; background:linear-gradient(135deg,#1E3A5F 0%, rgba(30,58,95,0.82) 100%); color:#fff; display:flex; align-items:center; gap:10px;">
                                <div style="width:34px; height:34px; background:rgba(255,255,255,0.18); border-radius:8px; display:flex; align-items:center; justify-content:center;">
                                    <i class="ph ph-shield-check text-lg"></i>
                                </div>
                                <div style="line-height:1;">
                                    <div style="font-size:10px; letter-spacing:2.5px; font-weight:600; opacity:0.78;">MEMBERSHIP</div>
                                    <div style="font-size:15px; letter-spacing:1.5px; font-weight:700; margin-top:2px;">ID CARD</div>
                                </div>
                            </div>

                            {{-- Photo --}}
                            <div style="padding:22px 0 8px; display:flex; justify-content:center;">
                                <div style="width:140px; height:160px; border:3px solid #4A90D9; background:#f2f3f6; overflow:hidden; display:flex; align-items:center; justify-content:center;">
                                    @if ($idCardPhotoUrl = $member->profilePhotoUrl())
                                        <img src="{{ $idCardPhotoUrl }}" alt="" style="width:100%; height:100%; object-fit:cover;">
                                    @else
                                        <span style="font-size:48px; font-weight:700; color:#4A90D9;">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($member->user?->name ?? '?', 0, 1)) }}</span>
                                    @endif
                                </div>
                            </div>

                            {{-- Name + type --}}
                            <div style="text-align:center; padding:4px 16px;">
                                <div style="font-size:18px; font-weight:700; color:#1E3A5F;">{{ $idCardName }}</div>
                                @if ($idCardTypeLabel)
                                    <div style="display:inline-block; margin-top:6px; padding:3px 10px; background:#4A90D9; color:#fff; border-radius:4px; font-size:9px; letter-spacing:1.5px; font-weight:600; text-transform:uppercase;">
                                        {{ $idCardTypeLabel }}
                                    </div>
                                @endif
                            </div>

                            {{-- Details --}}
                            <div style="padding:12px 24px 4px; flex:1;">
                                <div style="display:flex; padding:5px 0;">
                                    <div style="width:78px; color:#4A90D9; font-size:8.5px; letter-spacing:1.2px; font-weight:600; text-transform:uppercase;">Member ID</div>
                                    <div style="flex:1; font-size:11px; color:#222;">{{ $idCardCode }}</div>
                                </div>
                                @if ($idCardAddress)
                                    <div style="display:flex; padding:5px 0;">
                                        <div style="width:78px; color:#4A90D9; font-size:8.5px; letter-spacing:1.2px; font-weight:600; text-transform:uppercase;">Address</div>
                                        <div style="flex:1; font-size:11px; color:#222;">{{ $idCardAddress }}</div>
                                    </div>
                                @endif
                                @if ($idCardPhone)
                                    <div style="display:flex; padding:5px 0;">
                                        <div style="width:78px; color:#4A90D9; font-size:8.5px; letter-spacing:1.2px; font-weight:600; text-transform:uppercase;">Phone</div>
                                        <div style="flex:1; font-size:11px; color:#222;">{{ $idCardPhone }}</div>
                                    </div>
                                @endif
                                @if ($idCardEmail)
                                    <div style="display:flex; padding:5px 0;">
                                        <div style="width:78px; color:#4A90D9; font-size:8.5px; letter-spacing:1.2px; font-weight:600; text-transform:uppercase;">Email</div>
                                        <div style="flex:1; font-size:11px; color:#222; word-break:break-all;">{{ $idCardEmail }}</div>
                                    </div>
                                @endif
                            </div>

                            {{-- Footer with QR --}}
                            <div style="padding:14px 20px; background:#1E3A5F; color:#fff; display:flex; align-items:center; gap:12px;">
                                <div style="flex:1;">
                                    <div style="font-size:9px; letter-spacing:2px; font-weight:600; opacity:0.78;">VALIDITY</div>
                                    <div style="font-size:12px; font-weight:600; margin-top:4px;">{{ $idCardValidity }}</div>
                                    @if ($idCardCode !== '—')
                                        <div style="font-size:9px; letter-spacing:1.5px; opacity:0.6; margin-top:6px;">{{ $idCardCode }}</div>
                                    @endif
                                </div>
                                <div style="background:#fff; padding:6px; border-radius:6px;">
                                    @if ($idCardQrDataUri)
                                        <img src="{{ $idCardQrDataUri }}" alt="{{ __('membership.admin.members.id_card.qr_alt') }}" style="width:72px; height:72px; display:block;">
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                    </div>
                    <p class="text-center text-xs text-text-muted">{{ __('membership.admin.members.id_card.no_card_yet') }}</p>
                @endif
            </section>

            {{-- Actions panel --}}
            <section class="space-y-6">
                <div class="border border-border bg-white p-6 shadow-sm">
                    <h3 class="flex items-center gap-2 font-semibold text-text">
                        <i class="ph ph-identification-card text-lg text-brand-primary"></i>
                        {{ __('membership.admin.members.id_card.actions_heading') }}
                    </h3>
                    <p class="mt-1 text-sm text-text-muted">
                        {{ __('membership.admin.members.id_card.actions_hint') }}
                    </p>

                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        <button type="button" wire:click="regenerateIdCard" wire:loading.attr="disabled" wire:target="regenerateIdCard"
                            class="inline-flex items-center justify-center gap-2 border border-brand-primary bg-brand-primary px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40 sm:col-span-2">
                            <i class="ph ph-arrows-clockwise" wire:loading.remove wire:target="regenerateIdCard"></i>
                            <i class="ph ph-circle-notch animate-spin" wire:loading wire:target="regenerateIdCard"></i>
                            <span wire:loading.remove wire:target="regenerateIdCard">{{ __('membership.admin.members.id_card.regenerate_button') }}</span>
                            <span wire:loading wire:target="regenerateIdCard">{{ __('membership.admin.members.id_card.queuing') }}</span>
                        </button>
                        <a href="{{ route('admin.members.id-card.download', $member) }}"
                            target="_blank" rel="noopener"
                            class="inline-flex items-center justify-center gap-2 border border-brand-primary bg-brand-primary px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            <i class="ph ph-download-simple"></i>
                            {{ __('membership.admin.members.id_card.download_card_button') }}
                        </a>
                        <a href="{{ route('admin.members.id-card.qr', $member) }}"
                            target="_blank" rel="noopener"
                            class="inline-flex items-center justify-center gap-2 border border-brand-primary bg-white px-4 py-2.5 text-sm font-semibold text-brand-primary transition hover:bg-brand-primary/5 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            <i class="ph ph-qr-code"></i>
                            {{ __('membership.admin.members.id_card.download_qr_button') }}
                        </a>
                        <button type="button" wire:click="sendIdCard" wire:loading.attr="disabled" wire:target="sendIdCard"
                            class="inline-flex items-center justify-center gap-2 border border-border bg-surface-alt px-4 py-2.5 text-sm font-semibold text-text transition hover:bg-surface focus:outline-none focus:ring-2 focus:ring-brand-primary/40 sm:col-span-2">
                            <i class="ph ph-paper-plane-tilt"></i>
                            <span wire:loading.remove wire:target="sendIdCard">{{ __('membership.admin.members.id_card.send_button') }}</span>
                            <span wire:loading wire:target="sendIdCard">{{ __('membership.admin.members.id_card.sending') }}</span>
                        </button>
                    </div>
                </div>

                <div class="border border-border bg-white p-6 shadow-sm">
                    <h3 class="flex items-center gap-2 font-semibold text-text">
                        <i class="ph ph-link text-lg text-brand-primary"></i>
                        {{ __('membership.admin.members.id_card.verification_link_heading') }}
                    </h3>
                    <p class="mt-1 text-xs text-text-muted">
                        {{ __('membership.admin.members.id_card.verification_link_hint') }}
                    </p>
                    <div class="mt-3 break-all bg-surface-alt p-3 font-mono text-xs text-text">
                        {{ $idCardVerificationUrl }}
                    </div>
                </div>
            </section>
        </div>

    {{-- ===== PHARMACY DDA TAB ===== --}}
    @elseif ($activeTab === 'pharmacy-dda')
        @include('livewire.admin.membership.partials._member-form-pharmacy-dda')
    @endif
</div>
