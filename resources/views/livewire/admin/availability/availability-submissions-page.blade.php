@php
    $statusBadgeClass = fn (string $status) => match ($status) {
        'pending' => 'bg-status-warning/10 text-status-warning',
        'approved' => 'bg-status-success/10 text-status-success',
        'rejected' => 'bg-status-danger/10 text-status-danger',
        default => 'bg-surface-alt text-text-muted',
    };
    $statusLabel = fn (string $status) => match ($status) {
        'pending' => __('availability.pending_review'),
        'approved' => __('availability.owner_status_approved'),
        'rejected' => __('availability.owner_status_rejected'),
        default => ucfirst($status),
    };
@endphp

<div class="mx-auto space-y-6 py-6 md:max-w-5xl">
    <x-admin.mobile.header :title="$network->title_en" :eyebrow="__('availability.submissions_title')" :eyebrow-href="route('admin.availability.index')" />

    <div class="hidden items-center justify-between md:flex">
        <h1 class="text-xl font-semibold text-text">
            {{ $network->title_en }} — {{ __('availability.submissions_title') }}
        </h1>
        <a href="{{ route('admin.availability.index') }}"
           class="border border-border px-4 py-1.5 text-sm text-text-muted hover:text-text">
            {{ __('availability.back_to_list') }}
        </a>
    </div>

    <div class="overflow-x-auto border border-border bg-surface">
        <table class="w-full text-sm text-text">
            <thead class="border-b border-border">
                <tr class="text-left">
                    <th class="px-6 py-2">{{ __('availability.col_business') }}</th>
                    <th class="px-3 py-2">{{ __('availability.col_district') }}</th>
                    <th class="px-3 py-2">{{ __('availability.col_available') }}</th>
                    <th class="px-3 py-2">{{ __('availability.col_submitted') }}</th>
                    <th class="px-3 py-2">{{ __('availability.col_status') }}</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($submissions as $submission)
                    @php
                        $pending = $submission->pending;
                        $hasPendingEdit = $pending !== null;
                        $effectiveAvailable = $hasPendingEdit ? ($pending['is_available'] ?? null) : $submission->is_available;
                        $effectiveCustom = $hasPendingEdit ? ($pending['custom_fields'] ?? []) : ($submission->custom_fields ?? []);
                        $isDiff = $hasPendingEdit && $submission->is_published;
                    @endphp
                    <tr class="border-b border-border align-top">
                        <td class="px-6 py-3">
                            <div class="font-medium text-text">{{ $submission->business_name }}</div>
                        </td>
                        <td class="px-3 py-3 text-text-muted">
                            {{ $submission->district->name_en ?? '—' }}
                        </td>
                        <td class="px-3 py-3">
                            @if ($effectiveAvailable === null)
                                <span class="text-text-muted">—</span>
                            @else
                                <span class="{{ $effectiveAvailable ? 'text-status-success' : 'text-status-danger' }}">
                                    {{ $effectiveAvailable ? __('availability.available_yes') : __('availability.available_no') }}
                                </span>
                            @endif

                            @if ($isDiff)
                                <div class="mt-1 text-xs text-text-muted">
                                    {{ __('availability.diff_old') }}:
                                    {{ $submission->is_available ? __('availability.available_yes') : __('availability.available_no') }}
                                    →
                                    {{ __('availability.diff_new') }}:
                                    {{ $effectiveAvailable ? __('availability.available_yes') : __('availability.available_no') }}
                                </div>
                            @endif

                            <ul class="mt-1 space-y-0.5 text-xs text-text-muted">
                                @foreach ($network->fields as $field)
                                    @php
                                        $newVal = $effectiveCustom[$field->key] ?? null;
                                        $oldVal = $submission->custom_fields[$field->key] ?? null;
                                    @endphp
                                    @if ($newVal !== null || $oldVal !== null)
                                        <li>
                                            <span class="font-medium text-text">{{ $field->label_en }}:</span>
                                            @if ($isDiff && $oldVal != $newVal)
                                                <span class="line-through">{{ $oldVal }}</span> → {{ $newVal }}
                                            @else
                                                {{ $newVal ?? $oldVal }}
                                            @endif
                                        </li>
                                    @endif
                                @endforeach
                            </ul>
                        </td>
                        <td class="px-3 py-3 text-text-muted">
                            {{ $submission->submitted_at?->diffForHumans() ?? '—' }}
                        </td>
                        <td class="px-3 py-3">
                            <span class="inline-flex items-center px-2.5 py-1 text-xs font-semibold {{ $statusBadgeClass($submission->status) }}">
                                {{ $statusLabel($submission->status) }}
                            </span>
                            @if ($submission->status === 'rejected' && $submission->reject_reason)
                                <div class="mt-1 text-xs text-status-danger">{{ $submission->reject_reason }}</div>
                            @endif
                        </td>
                        <td class="px-3 py-3">
                            @if ($submission->status === 'pending')
                                <div class="flex flex-col items-end gap-2">
                                    <div class="flex items-center gap-3">
                                        <button type="button" wire:click="approve({{ $submission->id }})"
                                                wire:confirm="{{ __('availability.approve') }}?"
                                                class="text-xs font-semibold text-status-success hover:text-status-success/80">
                                            {{ __('availability.approve') }}
                                        </button>
                                        @if ($editingId !== $submission->id)
                                            <button type="button" wire:click="startReject({{ $submission->id }})"
                                                    class="text-xs font-semibold text-status-danger hover:text-status-danger/80">
                                                {{ __('availability.reject') }}
                                            </button>
                                        @endif
                                    </div>

                                    @if ($editingId === $submission->id)
                                        <div class="w-56 space-y-1 text-left">
                                            <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                                                {{ __('availability.reject_reason_label') }}
                                            </label>
                                            <textarea wire:model="rejectReason" rows="2"
                                                      class="w-full border border-border bg-surface px-2 py-1 text-xs text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                                            @error('rejectReason') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                                            <div class="flex items-center gap-2">
                                                <button type="button" wire:click="reject({{ $submission->id }})"
                                                        wire:confirm="{{ __('availability.reject_confirm') }}"
                                                        class="bg-status-danger px-2 py-1 text-xs text-white hover:bg-status-danger/90">
                                                    {{ __('availability.reject') }}
                                                </button>
                                                <button type="button" wire:click="cancelReject"
                                                        class="text-xs text-text-muted hover:text-text">
                                                    {{ __('availability.cancel') }}
                                                </button>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-6 py-8 text-center text-text-muted">{{ __('availability.no_submissions') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($submissions->hasPages())
        <div class="border-t border-border px-6 py-3">
            {{ $submissions->links() }}
        </div>
    @endif
</div>
