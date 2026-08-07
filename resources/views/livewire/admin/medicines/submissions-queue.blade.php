{{--
    Admin → Brands → Submissions (§8) — the moderation queue.

    Two queues, one screen: pending member BRANDS and pending COMPANY identity
    claims. Every label is a DOTTED lang key (`medicines.submissions.*`), never a
    bare capitalized word — on a case-insensitive filesystem __('Submissions')
    resolves to the lang GROUP `submissions` and returns an ARRAY, which blade
    then fatals on inside htmlspecialchars(). This repo has been bitten twice.
--}}
<div class="space-y-4 p-4">
    <div>
        <h2 class="text-base font-semibold text-text">{{ __('medicines.submissions.heading') }}</h2>
        <p class="am-caption mt-1">{{ __('medicines.submissions.intro') }}</p>
    </div>

    {{-- Queue switcher. Server-side wire:click, same mechanic as the shell's tabs. --}}
    <div class="flex flex-wrap gap-2 border-b border-border" role="tablist">
        @foreach ([
            \App\Livewire\Admin\Medicines\SubmissionsQueue::QUEUE_BRANDS => ['medicines.submissions.tab_brands', $pendingBrandCount],
            \App\Livewire\Admin\Medicines\SubmissionsQueue::QUEUE_COMPANY_CLAIMS => ['medicines.submissions.tab_company_claims', $pendingClaimCount],
        ] as $queueKey => [$queueLabel, $queueCount])
            <button type="button" wire:click="setQueue('{{ $queueKey }}')" role="tab"
                    aria-selected="{{ $queue === $queueKey ? 'true' : 'false' }}"
                    data-submissions-queue-tab="{{ $queueKey }}"
                    @class([
                        'px-3 py-2 text-sm font-medium border-b-2 -mb-px',
                        'border-brand-primary text-brand-primary' => $queue === $queueKey,
                        'border-transparent text-text-muted hover:text-text' => $queue !== $queueKey,
                    ])>
                {{ __($queueLabel) }}
                <span class="ml-1 rounded-full bg-surface-alt px-1.5 py-0.5 text-xs text-text-muted">{{ $queueCount }}</span>
            </button>
        @endforeach
    </div>

    @if ($queue === \App\Livewire\Admin\Medicines\SubmissionsQueue::QUEUE_BRANDS)
        <div class="border border-border bg-white" data-submissions-brands>
            <div class="overflow-x-auto">
                <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                    <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                        <tr>
                            <th class="px-4 py-3 text-left">{{ __('medicines.submissions.col_brand') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('medicines.submissions.col_company') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('medicines.submissions.col_generic') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('medicines.submissions.col_business') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('medicines.submissions.col_submitted') }}</th>
                            <th class="px-4 py-3 text-right">{{ __('medicines.submissions.col_actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @forelse ($brands as $brand)
                            <tr class="hover:bg-surface-alt/50" wire:key="sub-brand-{{ $brand->id }}">
                                <td data-label="{{ __('medicines.submissions.col_brand') }}" class="px-4 py-3 text-text">
                                    {{ $brand->name }}
                                    <span class="text-xs text-text-muted">{{ $brand->strength }}</span>
                                </td>
                                <td data-label="{{ __('medicines.submissions.col_company') }}" class="px-4 py-3 text-text-muted">{{ $brand->company?->name ?? '—' }}</td>
                                <td data-label="{{ __('medicines.submissions.col_generic') }}" class="px-4 py-3 text-text-muted">{{ $brand->generic?->name ?? '—' }}</td>
                                <td data-label="{{ __('medicines.submissions.col_business') }}" class="px-4 py-3 text-text-muted">
                                    {{-- businessRef() resolves through the source adapter and returns
                                         null when the listing has since been deleted — a real state,
                                         not an error, so it renders as a label rather than blowing up. --}}
                                    {{ $brand->contributingBusiness()?->name ?? __('medicines.submissions.unknown_business') }}
                                </td>
                                <td data-label="{{ __('medicines.submissions.col_submitted') }}" class="px-4 py-3 text-text-muted">{{ $brand->submitted_at?->diffForHumans() ?? '—' }}</td>
                                <td data-actions class="px-4 py-3 text-right">
                                    @if ($rejectingId === $brand->id)
                                        <div class="flex flex-col items-end gap-2">
                                            <textarea wire:model="rejectReason" rows="2"
                                                      placeholder="{{ __('medicines.submissions.reject_reason_placeholder') }}"
                                                      class="w-full max-w-xs border border-border px-2 py-1 text-sm"></textarea>
                                            @error('rejectReason') <span class="text-xs text-danger">{{ $message }}</span> @enderror
                                            <div class="flex gap-2">
                                                <button type="button" wire:click="rejectBrand({{ $brand->id }})"
                                                        class="text-xs font-semibold text-danger hover:underline">{{ __('medicines.submissions.reject_confirm') }}</button>
                                                <button type="button" wire:click="cancelReject"
                                                        class="text-xs text-text-muted hover:underline">{{ __('medicines.submissions.cancel') }}</button>
                                            </div>
                                        </div>
                                    @else
                                        <div class="flex justify-end gap-3">
                                            <button type="button" wire:click="approveBrand({{ $brand->id }})"
                                                    class="text-xs font-semibold text-brand-primary hover:underline">{{ __('medicines.submissions.approve') }}</button>
                                            <button type="button" wire:click="startReject({{ $brand->id }})"
                                                    class="text-xs font-semibold text-danger hover:underline">{{ __('medicines.submissions.reject') }}</button>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-sm text-text-muted">{{ __('medicines.submissions.empty_brands') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div>{{ $brands->links() }}</div>
    @else
        <div class="border border-border bg-white" data-submissions-company-claims>
            <div class="overflow-x-auto">
                <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                    <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                        <tr>
                            <th class="px-4 py-3 text-left">{{ __('medicines.submissions.col_business') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('medicines.submissions.col_claimed_company') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('medicines.submissions.col_submitted') }}</th>
                            <th class="px-4 py-3 text-right">{{ __('medicines.submissions.col_actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @forelse ($claims as $claim)
                            <tr class="hover:bg-surface-alt/50" wire:key="sub-claim-{{ $claim->id }}">
                                <td data-label="{{ __('medicines.submissions.col_business') }}" class="px-4 py-3 text-text">{{ $claim->business_name ?? __('medicines.submissions.unknown_business') }}</td>
                                <td data-label="{{ __('medicines.submissions.col_claimed_company') }}" class="px-4 py-3 text-text-muted">{{ $claim->company?->name ?? '—' }}</td>
                                <td data-label="{{ __('medicines.submissions.col_submitted') }}" class="px-4 py-3 text-text-muted">{{ $claim->submitted_at?->diffForHumans() ?? '—' }}</td>
                                <td data-actions class="px-4 py-3 text-right">
                                    @if ($rejectingId === $claim->id)
                                        <div class="flex flex-col items-end gap-2">
                                            <textarea wire:model="rejectReason" rows="2"
                                                      placeholder="{{ __('medicines.submissions.reject_reason_placeholder') }}"
                                                      class="w-full max-w-xs border border-border px-2 py-1 text-sm"></textarea>
                                            @error('rejectReason') <span class="text-xs text-danger">{{ $message }}</span> @enderror
                                            <div class="flex gap-2">
                                                <button type="button" wire:click="rejectClaim({{ $claim->id }})"
                                                        class="text-xs font-semibold text-danger hover:underline">{{ __('medicines.submissions.reject_confirm') }}</button>
                                                <button type="button" wire:click="cancelReject"
                                                        class="text-xs text-text-muted hover:underline">{{ __('medicines.submissions.cancel') }}</button>
                                            </div>
                                        </div>
                                    @else
                                        <div class="flex justify-end gap-3">
                                            <button type="button" wire:click="approveClaim({{ $claim->id }})"
                                                    class="text-xs font-semibold text-brand-primary hover:underline">{{ __('medicines.submissions.approve') }}</button>
                                            <button type="button" wire:click="startReject({{ $claim->id }})"
                                                    class="text-xs font-semibold text-danger hover:underline">{{ __('medicines.submissions.reject') }}</button>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-8 text-center text-sm text-text-muted">{{ __('medicines.submissions.empty_company_claims') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div>{{ $claims->links() }}</div>
    @endif
</div>
