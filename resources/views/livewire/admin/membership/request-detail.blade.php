<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style detail header --}}
    <x-admin.mobile.header :title="$membershipRequest->name"
                           :eyebrow="__('membership.admin.back_to_list')"
                           :eyebrow-href="route('admin.membership.index', ['tab' => 'requests'])">
        <p class="-mt-2 text-sm text-text-muted">{{ $membershipRequest->membershipType?->name_en }}</p>
        <div class="mt-2 flex flex-wrap items-center gap-2">
            <span class="bg-surface px-3 py-1 text-xs font-semibold text-brand-primary">
                {{ __('membership.status.'.$membershipRequest->status) }}
            </span>
            @if ($paymentsModuleEnabled)
                <span class="bg-surface px-3 py-1 text-xs font-semibold text-text-muted">
                    {{ __('membership.payment_status.'.$membershipRequest->payment_status) }}
                </span>
            @endif
            @if ($isReapplication)
                <span class="bg-status-warning/10 px-3 py-1 text-xs font-semibold text-status-warning">
                    {{ __('Re-application') }} (#{{ $applicationHistoryCount }})
                </span>
            @endif
        </div>
    </x-admin.mobile.header>

    <a href="{{ route('admin.membership.index', ['tab' => 'requests']) }}" class="hidden md:inline-block text-sm text-brand-primary hover:underline">
        ← {{ __('membership.admin.back_to_list') }}
    </a>

    <header class="border border-border bg-white p-4 shadow-sm md:p-6">
        <div class="hidden md:flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
            <div>
                <div></div>
            </div>
            <div class="flex items-center gap-3">
                <span class=" bg-surface px-3 py-1 text-xs font-semibold text-brand-primary">
                    {{ __('membership.status.'.$membershipRequest->status) }}
                </span>
                @if ($paymentsModuleEnabled)
                    <span class=" bg-surface px-3 py-1 text-xs font-semibold text-text-muted">
                        {{ __('membership.payment_status.'.$membershipRequest->payment_status) }}
                    </span>
                @endif
                @if ($isReapplication)
                    <span class="bg-status-warning/10 px-3 py-1 text-xs font-semibold text-status-warning">
                        {{ __('Re-application') }} (#{{ $applicationHistoryCount }})
                    </span>
                @endif
            </div>
        </div>
        <dl class="mt-4 grid gap-4 md:grid-cols-2">
            <div>
                <dt class="text-xs uppercase tracking-wide text-text-muted">{{ __('membership.request.contact') }}</dt>
                <dd class="text-sm text-text">{{ $membershipRequest->name }} • {{ $membershipRequest->phone }} • {{ $membershipRequest->email }}</dd>
            </div>
            <div>
                <dt class="text-xs uppercase tracking-wide text-text-muted">{{ __('membership.request.type') }}</dt>
                <dd class="text-sm text-text">{{ $membershipRequest->membershipType?->name_en }}</dd>
            </div>
            @if ($userRegisteredAt)
                <div>
                    <dt class="text-xs uppercase tracking-wide text-text-muted">{{ __('Registered') }}</dt>
                    <dd class="text-sm text-text">{{ $userRegisteredAt }}</dd>
                </div>
            @endif
        </dl>
    </header>

    @if (! $paymentsModuleEnabled)
        {{-- Payments module disabled globally — no payment UI shown --}}
    @elseif (! $paymentRequired)
        <div class="border border-brand-primary/30 bg-brand-primary/10 p-4 text-sm text-brand-primary">
            {{ __('This membership type does not require payment. Payment status is set to "Not Required" automatically.') }}
        </div>
    @endif

    <section class=" border border-border bg-white p-6 shadow-sm">
        <form wire:submit.prevent="save" class="grid gap-4 md:grid-cols-3">
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.form.status') }}</label>
                <x-admin.select wire:model="status"
                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="pending_review">{{ __('membership.status.pending_review') }}</option>
                    <option value="needs_more_info">{{ __('membership.status.needs_more_info') }}</option>
                    @if ($paymentsModuleEnabled)
                        <option value="awaiting_payment">{{ __('membership.status.awaiting_payment') }}</option>
                    @endif
                    <option value="approved">{{ __('membership.status.approved') }}</option>
                    <option value="rejected">{{ __('membership.status.rejected') }}</option>
                </x-admin.select>
                @error('status')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            @if ($paymentsModuleEnabled)
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.form.payment_status') }}</label>
                    <x-admin.select wire:model="paymentStatus"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <option value="pending">{{ __('membership.payment_status.pending') }}</option>
                        <option value="not_required">{{ __('membership.payment_status.not_required') }}</option>
                        <option value="paid">{{ __('membership.payment_status.paid') }}</option>
                    </x-admin.select>
                    @error('paymentStatus')
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
            @endif
            @if ($status === 'needs_more_info')
                <div class="space-y-2 md:col-span-3">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.requests.needs_more_info_required') }}</label>
                    <textarea wire:model.defer="needsMoreInfoReason" rows="2"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                    @error('needsMoreInfoReason')
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
            @endif
            <div class="space-y-2 md:col-span-3">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('membership.admin.form.notes') }}</label>
                <textarea wire:model.defer="reviewNotes" rows="3"
                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                @error('reviewNotes')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="md:col-span-3 flex justify-end">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">{{ __('membership.admin.form.save_changes') }}</button>
            </div>
        </form>
    </section>

    {{-- Location Information --}}
    @if ($membershipRequest->province_id || $membershipRequest->district_id)
        <section class="border border-border bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-lg text-text">{{ __('location.heading') }}</h2>
            <dl class="mt-4 grid gap-4 md:grid-cols-3">
                @if ($membershipRequest->province)
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-text-muted">{{ __('Province') }}</dt>
                        <dd class="mt-1 text-sm text-text">{{ $membershipRequest->province->name_en }}</dd>
                    </div>
                @endif
                @if ($membershipRequest->district)
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-text-muted">{{ __('District') }}</dt>
                        <dd class="mt-1 text-sm text-text">{{ $membershipRequest->district->name_en }}</dd>
                    </div>
                @endif
                @if ($membershipRequest->localLevel)
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-text-muted">{{ __('Local Level') }}</dt>
                        <dd class="mt-1 text-sm text-text">{{ $membershipRequest->localLevel->name_en }}</dd>
                    </div>
                @endif
            </dl>
        </section>
    @endif

    {{-- Custom Field Values --}}
    @if ($membershipRequest->fieldValues->isNotEmpty())
        <section class="border border-border bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-lg text-text">{{ __('membership.request.custom_fields_heading') }}</h2>
            <dl class="mt-4 grid gap-4 md:grid-cols-2">
                @foreach ($membershipRequest->fieldValues as $fieldValue)
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-text-muted">
                            {{ $fieldValue->registrationField?->label_en ?? $fieldValue->registration_field_id }}
                            @if ($fieldValue->registrationField?->label_ne)
                                <span class="normal-case">/ {{ $fieldValue->registrationField->label_ne }}</span>
                            @endif
                        </dt>
                        <dd class="mt-1 text-sm text-text">
                            @php
                                $val = $fieldValue->value;
                                $field = $fieldValue->registrationField;
                                $isFileField = $field?->field_type === \App\Models\RegistrationField::TYPE_FILE;
                                $fileLinks = $isFileField
                                    ? app(\App\Support\Membership\RegistrationFieldRenderer::class)->fileLinks($field, $val)
                                    : [];
                                $decoded = null;
                                if ($field && $field->field_type === 'checkbox' && $val) {
                                    $decoded = json_decode($val, true);
                                }
                            @endphp
                            @if ($isFileField)
                                @if (! empty($fileLinks))
                                    <ul class="space-y-2">
                                        @foreach ($fileLinks as $link)
                                            <li class="flex items-start gap-3">
                                                @if ($link['kind'] === 'image')
                                                    <a href="{{ $link['preview_url'] }}" target="_blank" rel="noopener" class="inline-block shrink-0">
                                                        <img src="{{ $link['preview_url'] }}" alt="{{ $link['name'] }}"
                                                            class="h-16 w-16 border border-border bg-surface object-cover" />
                                                    </a>
                                                @endif
                                                <a href="{{ $link['download_url'] }}"
                                                    class="inline-flex items-center gap-2 text-sm font-semibold text-brand-primary hover:underline">
                                                    {{ $link['name'] }}
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                @else
                                    <span class="text-text-muted">—</span>
                                @endif
                            @elseif (is_array($decoded))
                                {{ implode(', ', $decoded) }}
                            @elseif ($val)
                                {{ $val }}
                            @else
                                <span class="text-text-muted">—</span>
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endif

    {{-- Payment slip (any request with a slip on file — e.g. imported leads or inline-submitted slips) --}}
    @if ($this->paymentSlipFile)
        @php
            $slipFile = $this->paymentSlipFile;
            $slipIsImage = \Illuminate\Support\Str::startsWith((string) $slipFile->mime_type, 'image/');
            $slipPreviewUrl = \Illuminate\Support\Facades\URL::signedRoute('files.private', ['path' => $slipFile->path, 'preview' => 1]);
            $slipDownloadUrl = \Illuminate\Support\Facades\URL::signedRoute('files.private', ['path' => $slipFile->path]);
        @endphp
        <section class="border border-border bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-lg text-text">{{ __('membership.request.payment_slip_heading') }}</h2>
            <div class="mt-4 space-y-3">
                @if ($slipIsImage)
                    <a href="{{ $slipPreviewUrl }}" target="_blank" rel="noopener" class="inline-block">
                        <img src="{{ $slipPreviewUrl }}" alt="{{ __('membership.request.payment_slip_heading') }}"
                            class="max-h-96 w-auto border border-border" />
                    </a>
                @else
                    <a href="{{ $slipPreviewUrl }}" target="_blank" rel="noopener"
                        class="inline-flex items-center gap-2 text-sm font-semibold text-brand-primary hover:underline">
                        {{ __('membership.request.view_slip') }}
                    </a>
                @endif
                <div>
                    <a href="{{ $slipDownloadUrl }}"
                        class="inline-flex items-center gap-2 text-xs font-semibold text-brand-primary hover:underline">
                        {{ __('membership.request.download_slip') }}
                    </a>
                </div>
            </div>
        </section>
    @endif

    {{-- Applicant photo (set on the User; shown to reviewers) --}}
    @if ($this->applicantPhotoFile)
        @php
            $photoFile = $this->applicantPhotoFile;
            $photoIsImage = \Illuminate\Support\Str::startsWith((string) $photoFile->mime_type, 'image/');
            $photoPreviewUrl = \Illuminate\Support\Facades\URL::signedRoute('files.private', ['path' => $photoFile->path, 'preview' => 1]);
            $photoDownloadUrl = \Illuminate\Support\Facades\URL::signedRoute('files.private', ['path' => $photoFile->path]);
        @endphp
        <section class="border border-border bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-lg text-text">{{ __('membership.request.applicant_photo_heading') }}</h2>
            <div class="mt-4 space-y-3">
                @if ($photoIsImage)
                    <a href="{{ $photoPreviewUrl }}" target="_blank" rel="noopener" class="inline-block">
                        <img src="{{ $photoPreviewUrl }}" alt="{{ __('membership.request.applicant_photo_heading') }}"
                            class="max-h-72 w-auto border border-border" />
                    </a>
                @else
                    <a href="{{ $photoPreviewUrl }}" target="_blank" rel="noopener"
                        class="inline-flex items-center gap-2 text-sm font-semibold text-brand-primary hover:underline">
                        {{ __('membership.request.open_full_size') }}
                    </a>
                @endif
                <div>
                    <a href="{{ $photoDownloadUrl }}"
                        class="inline-flex items-center gap-2 text-xs font-semibold text-brand-primary hover:underline">
                        {{ __('membership.request.download_document') }}
                    </a>
                </div>
            </div>
        </section>
    @endif

    @if ($paymentsModuleEnabled)
        @livewire('admin.membership.request-payments', ['membershipRequest' => $membershipRequest], key('payments-'.$membershipRequest->id))
    @endif

    <section class=" border border-border bg-white p-6 shadow-sm">
        <h2 class="font-semibold text-lg text-text">{{ __('membership.request.documents_heading') }}</h2>
        <div class="mt-4 grid gap-4 md:grid-cols-2">
            @foreach ($membershipRequest->documents as $document)
                @livewire('admin.membership.document-review', ['document' => $document], key('doc-'.$document->id))
            @endforeach
        </div>
    </section>
</div>
