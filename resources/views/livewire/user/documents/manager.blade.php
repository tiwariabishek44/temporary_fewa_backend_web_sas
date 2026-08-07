<section class="space-y-6">
    <header></header>

    @if (empty($requirements))
        <div class="rounded-2xl border border-dashed border-border bg-surface px-4 py-12 text-center text-sm text-text-muted">
            {{ __('No document requirements available for your membership yet.') }}
        </div>
    @else
        <div class="overflow-hidden rounded-2xl border border-border">
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-2 text-xs uppercase tracking-wider text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('Document') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('Status') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('Last uploaded') }}</th>
                        <th class="px-4 py-3">{{ __('Upload') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border bg-white">
                    @foreach ($requirements as $index => $requirement)
                        <tr class="align-top">
                            <td data-label="{{ __('Document') }}" class="px-4 py-4">
                                <p class="font-semibold text-text">{{ $requirement['name_en'] }}</p>
                                <p class="text-xs text-text-muted">{{ ucfirst($requirement['requirement']) }}</p>
                                @if ($requirement['remarks_en'])
                                    <p class="mt-2 text-xs text-danger">{{ $requirement['remarks_en'] }}</p>
                                @endif
                                @if ($requirement['file_name'])
                                    <p class="mt-2 text-xs text-text-muted">{{ __('File') }}: {{ $requirement['file_name'] }}</p>
                                @endif
                            </td>
                            <td data-label="{{ __('Status') }}" class="px-4 py-4">
                                @php
                                    $status = $requirement['status'];
                                    $statusColors = [
                                        'approved' => 'bg-success/10 text-success',
                                        'rejected' => 'bg-danger/10 text-danger',
                                        'pending' => 'bg-warning/10 text-warning',
                                    ];
                                    $pillClass = $statusColors[$status] ?? 'bg-surface-2 text-text';
                                @endphp
                                <span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold {{ $pillClass }}">
                                    {{ __('membership.documents.status.' . $status) }}
                                </span>
                            </td>
                            <td data-label="{{ __('Last uploaded') }}" class="px-4 py-4 text-text-muted">
                                {{ $requirement['uploaded_at'] ?? '—' }}
                            </td>
                            <td data-actions class="px-4 py-4">
                                <div class="flex flex-col gap-2 md:flex-row md:items-center">
                                    <input type="file" wire:model="uploads.{{ $index }}" accept=".pdf,.jpg,.jpeg,.png" class="w-full rounded-xl border border-border px-3 py-2 text-xs">
                                    <button type="button" class="btn-primary text-xs" wire:click="submitDocument({{ $requirement['document_type_id'] }})" wire:loading.attr="disabled">
                                        <span wire:loading.remove>{{ __('Upload') }}</span>
                                        <span wire:loading>{{ __('Uploading…') }}</span>
                                    </button>
                                </div>
                                @error('uploads.' . $index)
                                    <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                                @enderror
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
