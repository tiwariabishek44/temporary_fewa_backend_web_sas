<div class="space-y-6">
    {{-- Batch info header --}}
    <div class="border border-border bg-white p-4">
        <div class="flex items-center justify-between">
            <div>
                <h2 class="text-lg font-semibold text-text">
                    {{ __('Upload Documents — Batch #:id', ['id' => $batch->id]) }}
                </h2>
                <p class="mt-1 text-sm text-text-muted">
                    {{ __('File: :name', ['name' => $batch->source_filename]) }}
                    &middot;
                    {{ __('Imported: :date', ['date' => $batch->processed_at?->format('Y-m-d H:i') ?? __('Processing...')]) }}
                    &middot;
                    {{ __(':success succeeded, :failed failed', ['success' => $batch->success_count, 'failed' => $batch->failure_count]) }}
                </p>
            </div>
            <a href="{{ route('admin.members.import') }}"
                class="inline-flex items-center gap-2 border border-border px-3 py-2 text-xs font-semibold text-text transition hover:border-brand-primary hover:text-brand-primary">
                {{ __('Back to Import') }}
            </a>
        </div>
    </div>

    @if ($members->isEmpty())
        <div class="border border-border bg-white px-4 py-8 text-center text-sm text-text-muted">
            {{ __('No members found for this batch. The import may still be processing.') }}
        </div>
    @else
        {{-- Member list with document uploads --}}
        @foreach ($members as $member)
            @php
                $requirements = $requirementsByType[$member->membership_type_id] ?? collect();
                $existingDocs = $member->latestMembershipRequest?->documents?->keyBy('document_type_id') ?? collect();
            @endphp

            <div class="border border-border bg-white p-4 {{ $member->documents_pending ? 'border-l-4 border-l-status-warning' : 'border-l-4 border-l-status-success' }}">
                <div class="flex items-start justify-between">
                    <div>
                        <h3 class="font-semibold text-text">{{ $member->user->name }}</h3>
                        <p class="text-sm text-text-muted">
                            {{ $member->user->email }}
                            &middot;
                            {{ $member->membershipType?->name_en }}
                            &middot;
                            @if ($member->documents_pending)
                                <span class="font-semibold text-status-warning">{{ __('Documents Pending') }}</span>
                            @else
                                <span class="font-semibold text-status-success">{{ __('Documents Complete') }}</span>
                            @endif
                        </p>
                    </div>
                </div>

                @if ($requirements->isNotEmpty())
                    <div class="mt-4 space-y-3">
                        @foreach ($requirements as $requirement)
                            @php
                                $docTypeId = $requirement['document_type_id'];
                                $existingDoc = $existingDocs->get($docTypeId);
                                $wireKey = $member->id . '.' . $docTypeId;
                            @endphp

                            <div class="flex items-center gap-4 border-t border-border pt-3">
                                <div class="min-w-0 flex-1">
                                    <span class="text-sm font-medium text-text">
                                        {{ $requirement['name_en'] }}
                                    </span>
                                    @if ($requirement['requirement'] === 'required')
                                        <span class="ml-1 text-xs text-status-danger">*</span>
                                    @endif

                                    @if ($existingDoc)
                                        <span class="ml-2 inline-flex items-center gap-1 text-xs text-status-success">
                                            {{ $existingDoc->original_name }}
                                        </span>
                                    @endif
                                </div>

                                <div class="shrink-0">
                                    <input type="file"
                                        wire:model="memberDocuments.{{ $wireKey }}"
                                        class="w-full max-w-xs border border-border bg-white px-2 py-1 text-xs focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                </div>
                            </div>
                        @endforeach

                        <div class="flex justify-end pt-2">
                            <button type="button"
                                wire:click="uploadForMember({{ $member->id }})"
                                wire:loading.attr="disabled"
                                class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                <span wire:loading.remove wire:target="uploadForMember({{ $member->id }})">
                                    {{ __('Upload Documents') }}
                                </span>
                                <span wire:loading wire:target="uploadForMember({{ $member->id }})">
                                    {{ __('Uploading...') }}
                                </span>
                            </button>
                        </div>
                    </div>
                @else
                    <p class="mt-3 text-sm text-text-muted">{{ __('No document requirements for this membership type.') }}</p>
                @endif
            </div>
        @endforeach

        <div class="mt-4">
            {{ $members->links() }}
        </div>
    @endif
</div>
