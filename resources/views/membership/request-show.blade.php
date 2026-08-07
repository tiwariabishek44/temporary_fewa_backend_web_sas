@extends('layouts.dashboard')

@section('title', __('membership.request.title'))

@section('content')
    <div class="space-y-8">
        <header class="rounded-xl border border-border bg-white p-6 shadow-sm">
            <div class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
                <div>
                    <p class="text-sm text-text-muted">{{ __('membership.request.request_id', ['id' => $membershipRequest->id]) }}</p>
                    <h1 class="font-display text-2xl font-semibold text-text">
                        {{ $membershipRequest->name }}
                    </h1>
                </div>
                <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold {{ 'status-'.$membershipRequest->status }}">
                    {{ __('membership.status.'.$membershipRequest->status) }}
                </span>
            </div>
            <dl class="mt-6 grid gap-4 md:grid-cols-2">
                <div>
                    <dt class="text-xs uppercase tracking-wide text-text-muted">{{ __('membership.request.contact') }}</dt>
                    <dd class="text-sm text-text">{{ $membershipRequest->name }} • {{ $membershipRequest->phone }} • {{ $membershipRequest->email }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-text-muted">{{ __('membership.request.type') }}</dt>
                    <dd class="text-sm text-text">{{ $membershipRequest->membershipType?->name_en }}</dd>
                </div>
            </dl>
        </header>

        @if ($membershipRequest->status === 'needs_more_info' && $membershipRequest->needs_more_info_reason)
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-800">
                <p class="font-semibold">{{ __('membership.status.needs_more_info') }}</p>
                <p class="mt-2">{{ $membershipRequest->needs_more_info_reason }}</p>
            </div>
        @endif

        <section class="rounded-xl border border-border bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-lg text-text">{{ __('membership.request.timeline_heading') }}</h2>
            <ol class="mt-4 space-y-4">
                @foreach ($timeline as $step)
                    <li class="flex items-start gap-4">
                        <span class="mt-1 flex h-6 w-6 items-center justify-center rounded-full text-xs font-semibold {{ $step['completed'] ? 'bg-brand-primary text-white' : 'border border-border text-text-muted' }}">
                            @if($step['completed'])
                                ✓
                            @else
                                {{ $loop->iteration }}
                            @endif
                        </span>
                        <div class="space-y-1">
                            <p class="text-sm font-semibold text-text">{{ $step['label'] }}</p>
                            <p class="text-xs text-text-muted">{{ $step['description'] }}</p>
                            @if($step['timestamp'])
                                <p class="text-xs text-text-muted">{{ __('membership.request.completed_at', ['date' => $step['timestamp']]) }}</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>

        <section class="rounded-xl border border-border bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-lg text-text">{{ __('membership.request.documents_heading') }}</h2>
            <div class="mt-4 grid gap-4 md:grid-cols-2">
                @forelse ($documentEntries as $entry)
                    @php
                        $requirement = $entry['requirement'];
                        /** @var \App\Models\MembershipRequestDocument|null $document */
                        $document = $entry['document'];
                        $status = $entry['status'];
                        $isUploadable = in_array($status, ['pending', 'rejected', 'missing'], true);
                        $docTitle = app()->getLocale() === 'ne'
                            ? ($requirement['name_ne'] ?? $requirement['name_en'])
                            : $requirement['name_en'];
                        $docPreviewUrl = $document?->filepath
                            ? URL::signedRoute('files.private', ['path' => $document->filepath, 'preview' => 1])
                            : null;
                        $docDownloadUrl = $document?->filepath
                            ? URL::signedRoute('files.private', ['path' => $document->filepath])
                            : null;
                        $badgeClasses = match ($status) {
                            'approved' => 'bg-success/10 text-success',
                            'rejected' => 'bg-danger/10 text-danger',
                            'missing' => 'bg-surface text-text-muted',
                            default => 'bg-warning/10 text-warning',
                        };
                    @endphp
                    <article class="rounded-lg border border-border bg-surface-alt p-4">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <h3 class="text-sm font-semibold text-text">{{ $requirement['name_en'] }}</h3>
                                @if ($requirement['name_ne'])
                                    <p class="text-xs text-text-muted">{{ $requirement['name_ne'] }}</p>
                                @endif
                                <p class="mt-1 text-xs text-text-muted">
                                    {{ $requirement['requirement'] === 'required' ? __('membership.request.document_required') : __('membership.request.document_optional') }}
                                </p>
                            </div>
                            <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold {{ $badgeClasses }}">
                                {{ $entry['status_label'] }}
                            </span>
                        </div>

                        @if ($document?->original_name)
                            <p class="mt-3 text-xs text-text-muted">
                                {{ __('membership.request.document_uploaded_at', ['date' => optional($document->created_at)->toDayDateTimeString()]) }}
                                — {{ $document->original_name }}
                            </p>
                        @else
                            <p class="mt-3 text-xs text-text-muted">
                                {{ __('membership.request.document_missing_hint') }}
                            </p>
                        @endif

                        @if ($document?->review_notes)
                            <p class="mt-2 text-xs text-danger">
                                {{ $document->review_notes }}
                            </p>
                        @endif

                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            @if ($docPreviewUrl)
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-2 text-sm font-semibold text-brand-primary hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary/60"
                                    data-document-preview-trigger
                                    data-document-preview-url="{{ $docPreviewUrl }}"
                                    data-document-preview-download="{{ $docDownloadUrl }}"
                                    data-document-preview-title="{{ $docTitle }}"
                                >
                                    {{ __('membership.request.view_document') }}
                                </button>
                            @endif
                            @if ($docDownloadUrl)
                                <a href="{{ $docDownloadUrl }}" class="inline-flex items-center gap-2 text-sm text-brand-primary hover:underline">
                                    {{ __('membership.request.download_document') }}
                                </a>
                            @endif
                        </div>

                        @if ($isUploadable)
                            <form
                                action="{{ route('membership.request.documents.store', $requirement['document_type_id']) }}"
                                method="POST"
                                enctype="multipart/form-data"
                                class="mt-4 space-y-3 rounded-lg border border-dashed border-border bg-white p-4"
                            >
                                @csrf
                                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted" for="document-type-{{ $requirement['document_type_id'] }}">
                                    {{ $document ? __('membership.request.replace_document_label') : __('membership.request.upload_document_label') }}
                                </label>
                                <input
                                    id="document-type-{{ $requirement['document_type_id'] }}"
                                    type="file"
                                    name="document"
                                    accept=".pdf,.jpg,.jpeg,.png"
                                    class="w-full rounded-lg border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                                >
                                @error('document')
                                    <p class="text-xs text-danger">{{ $message }}</p>
                                @enderror
                                <button type="submit" class="btn-primary text-sm">
                                    {{ __('membership.request.submit_document_button') }}
                                </button>
                            </form>
                        @endif
                    </article>
                @empty
                    <p class="text-sm text-text-muted">{{ __('membership.request.no_documents') }}</p>
                @endforelse
            </div>
        </section>

        <section class="rounded-xl border border-border bg-white p-6 shadow-sm">
            <div class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
                <h2 class="font-semibold text-lg text-text">{{ __('membership.request.payment_heading') }}</h2>
                @if ($invoice)
                    <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-semibold
                        {{ $invoice->status === \App\Models\Invoice::STATUS_PAID ? 'bg-green-100 text-green-700' : 'bg-amber-100 text-amber-700' }}">
                        {{ __('payments.status.'.$invoice->status) }}
                    </span>
                @endif
            </div>

            @if (session('status'))
                <div class="mt-4 rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-700">
                    {{ session('status') }}
                </div>
            @endif

            @if ($invoice)
                <div class="mt-4 grid gap-4 md:grid-cols-3">
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-text-muted">{{ __('payments.admin.request_payments.reference') }}</dt>
                        <dd class="text-sm font-medium text-text">{{ $invoice->reference_no }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-text-muted">{{ __('payments.admin.request_payments.amount') }}</dt>
                        <dd class="text-sm font-medium text-text">NPR {{ number_format($invoice->amount_npr, 2) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-text-muted">{{ __('payments.admin.request_payments.due_at') }}</dt>
                        <dd class="text-sm font-medium text-text">
                            {{ $invoice->due_at ? $invoice->due_at->toFormattedDateString() : __('payments.admin.request_payments.due_not_set') }}
                        </dd>
                    </div>
                </div>

                <div class="mt-4 rounded-lg border border-border bg-surface p-4 text-sm text-text">
                    <p class="font-semibold">{{ $invoice->paymentMethod?->name_en }}</p>
                    <p class="mt-1 text-text-muted">{{ app()->getLocale() === 'ne' ? ($invoice->paymentMethod?->instructions_ne ?? $invoice->paymentMethod?->instructions_en) : $invoice->paymentMethod?->instructions_en }}</p>
                </div>

                @if ($invoice->status !== \App\Models\Invoice::STATUS_PAID)
                    <form action="{{ route('membership.payments.manual-slip') }}" method="POST" enctype="multipart/form-data"
                        class="mt-6 space-y-4 rounded-lg border border-border bg-surface-alt p-4">
                        @csrf
                        <input type="hidden" name="invoice_id" value="{{ $invoice->id }}">
                        <div>
                            <label class="text-sm font-medium text-text">{{ __('membership.request.upload_slip_label') }}</label>
                            <input type="file" name="slip" accept=".pdf,.png,.jpg,.jpeg"
                                class="mt-2 block w-full rounded-lg border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('slip')
                                <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                            @enderror
                            @error('invoice')
                                <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <button type="submit" class="btn-primary">{{ __('membership.request.upload_slip_button') }}</button>
                    </form>
                @else
                    <div class="mt-6 rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-700">
                        {{ __('membership.request.payment_complete_message') }}
                    </div>
                @endif

                <div class="mt-6">
                    <h3 class="text-sm font-semibold text-text">{{ __('membership.request.payment_history_heading') }}</h3>
                    <div class="mt-3 space-y-3">
                        @forelse ($payments as $payment)
                            <div class="rounded-lg border border-border bg-white p-4 text-sm text-text">
                                <div class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
                                    <p>{{ __('membership.request.payment_uploaded_at', ['date' => optional($payment->submitted_at)->toDayDateTimeString()]) }}</p>
                                    <span class="inline-flex items-center rounded-full px-2 py-1 text-xs font-semibold
                                        {{ $payment->status === \App\Models\Payment::STATUS_SUCCEEDED ? 'bg-green-100 text-green-700' : ($payment->status === \App\Models\Payment::STATUS_FAILED ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-700') }}">
                                        {{ __('payments.status.'.$payment->status) }}
                                    </span>
                                </div>
                                @if ($payment->review_notes)
                                    <p class="mt-2 text-xs text-text-muted">{{ $payment->review_notes }}</p>
                                @endif
                                @if ($payment->status === \App\Models\Payment::STATUS_PENDING_REVIEW)
                                    <p class="mt-2 text-xs text-text-muted">{{ __('membership.request.payment_pending_review') }}</p>
                                @endif
                            </div>
                        @empty
                            <p class="text-sm text-text-muted">{{ __('membership.request.no_payments_yet') }}</p>
                        @endforelse
                    </div>
                </div>
            @else
                <div class="mt-4 rounded-lg border border-warning/30 bg-warning/10 p-4 text-sm text-warning">
                    {{ __('membership.request.payment_notice') }}
                </div>
            @endif
        </section>
    </div>
@endsection
