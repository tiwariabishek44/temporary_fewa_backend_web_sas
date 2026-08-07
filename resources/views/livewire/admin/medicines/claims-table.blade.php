{{--
    Admin → Brands → Claims (§8) — the medicine (SUPPLY) claims list.

    Every label is a DOTTED lang key (`medicines.claims.*`). Never a bare
    capitalized __('Claims') — see the note in submissions-queue.blade.php.
--}}
<div class="space-y-4 p-4">
    <div>
        <h2 class="text-base font-semibold text-text">{{ __('medicines.claims.heading') }}</h2>
        <p class="am-caption mt-1">{{ __('medicines.claims.intro') }}</p>
    </div>

    <div class="admin-toolbar flex flex-wrap items-center gap-3">
        <input wire:model.live.debounce.300ms="search" placeholder="{{ __('medicines.claims.search_placeholder') }}"
               class="w-full max-w-sm border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">

        <x-admin.select wire:model.live="status"
                class="border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            <option value="">{{ __('medicines.claims.filter_status') }}</option>
            @foreach ($statuses as $statusOption)
                <option value="{{ $statusOption }}">{{ __('medicines.claims.status_'.$statusOption) }}</option>
            @endforeach
        </x-admin.select>
    </div>

    <div class="border border-border bg-white" data-medicine-claims-table>
        <div class="overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('medicines.claims.col_medicine') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('medicines.claims.col_business') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('medicines.claims.col_price') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('medicines.claims.col_available') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('medicines.claims.col_status') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('medicines.claims.col_actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($claims as $claim)
                        <tr class="hover:bg-surface-alt/50" wire:key="claim-{{ $claim->id }}">
                            <td data-label="{{ __('medicines.claims.col_medicine') }}" class="px-4 py-3 text-text">
                                {{ $claim->medicine?->name ?? '—' }}
                                <span class="text-xs text-text-muted">{{ $claim->medicine?->strength }}</span>
                            </td>
                            <td data-label="{{ __('medicines.claims.col_business') }}" class="px-4 py-3 text-text-muted">{{ $claim->business_name ?? __('medicines.claims.unknown_business') }}</td>
                            <td data-label="{{ __('medicines.claims.col_price') }}" class="px-4 py-3 text-text-muted">
                                @if ($claim->own_price_npr !== null)
                                    {{ number_format((float) $claim->own_price_npr, 2) }}
                                    @if ($claim->ownPriceTier)
                                        <span class="text-xs text-text-muted">/ {{ $claim->ownPriceTier->label }}</span>
                                    @endif
                                @else
                                    {{ __('medicines.claims.no_price') }}
                                @endif
                            </td>
                            <td data-label="{{ __('medicines.claims.col_available') }}" class="px-4 py-3 text-text-muted">
                                {{ $claim->is_available ? __('medicines.yes') : __('medicines.no') }}
                            </td>
                            <td data-label="{{ __('medicines.claims.col_status') }}" class="px-4 py-3">
                                <x-admin.status-badge :status="$claim->status" :label="__('medicines.claims.status_'.$claim->status)" />
                            </td>
                            <td data-actions class="px-4 py-3 text-right">
                                @if ($actioningId === $claim->id)
                                    <div class="flex flex-col items-end gap-2">
                                        <textarea wire:model="reason" rows="2"
                                                  placeholder="{{ $action === 'revoke' ? __('medicines.claims.revoke_reason') : __('medicines.claims.reject_reason') }}"
                                                  class="w-full max-w-xs border border-border px-2 py-1 text-sm"></textarea>
                                        @error('reason') <span class="text-xs text-danger">{{ $message }}</span> @enderror
                                        <div class="flex gap-2">
                                            <button type="button" wire:click="{{ $action }}({{ $claim->id }})"
                                                    class="text-xs font-semibold text-danger hover:underline">
                                                {{ $action === 'revoke' ? __('medicines.claims.revoke_confirm') : __('medicines.claims.reject_confirm') }}
                                            </button>
                                            <button type="button" wire:click="cancelAction"
                                                    class="text-xs text-text-muted hover:underline">{{ __('medicines.claims.cancel') }}</button>
                                        </div>
                                    </div>
                                @else
                                    <div class="flex justify-end gap-3">
                                        {{-- Only the transitions the model actually has: a pending claim
                                             can be approved/rejected, an approved one revoked. --}}
                                        @if ($claim->status === \App\Models\MedicineClaim::STATUS_PENDING)
                                            <button type="button" wire:click="approve({{ $claim->id }})"
                                                    class="text-xs font-semibold text-brand-primary hover:underline">{{ __('medicines.claims.approve') }}</button>
                                            <button type="button" wire:click="startAction({{ $claim->id }}, 'reject')"
                                                    class="text-xs font-semibold text-danger hover:underline">{{ __('medicines.claims.reject') }}</button>
                                        @elseif ($claim->status === \App\Models\MedicineClaim::STATUS_APPROVED)
                                            <button type="button" wire:click="startAction({{ $claim->id }}, 'revoke')"
                                                    class="text-xs font-semibold text-danger hover:underline">{{ __('medicines.claims.revoke') }}</button>
                                        @else
                                            <span class="text-xs text-text-muted">&mdash;</span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-sm text-text-muted">{{ __('medicines.claims.empty') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div>{{ $claims->links() }}</div>
</div>
