<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-text">{{ __('messaging.topup.heading') }}</h1>
            <p class="mt-1 text-sm text-text-muted">{{ __('messaging.topup.subheading') }}</p>
        </div>

        @php($balance = $this->balance)
        @if ($balance)
            <div @class([
                'border px-4 py-3 text-sm',
                'border-status-warning/50 bg-status-warning/10 text-text' => $balance->isLow(),
                'border-border bg-surface-2 text-text' => ! $balance->isLow(),
            ])>
                <p class="text-xs uppercase tracking-wide text-text-muted">{{ __('messaging.topup.current_balance') }}</p>
                <p class="text-lg font-semibold">{{ number_format($balance->balancePoints) }} {{ __('messaging.topup.points') }}</p>
                @if ($balance->isLow())
                    <p class="mt-1 text-xs font-semibold text-status-warning">{{ __('messaging.topup.low_balance') }}</p>
                @endif
            </div>
        @endif
    </div>

    <section class="border border-border bg-white p-6 shadow-sm">
        <form wire:submit.prevent="submit" class="space-y-4">
            <h2 class="text-lg font-semibold text-text">{{ __('messaging.topup.sections.request') }}</h2>

            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('messaging.topup.fields.npr_amount') }}</label>
                    <input type="number" min="1" step="0.01" wire:model="nprAmount" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('nprAmount') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('messaging.topup.fields.requested_points') }}</label>
                    <input type="number" min="1" wire:model="requestedPoints" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('requestedPoints') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('messaging.topup.fields.payment_method') }}</label>
                    <select wire:model="paymentMethod" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <option value="bank">{{ __('messaging.topup.methods.bank') }}</option>
                        <option value="wallet">{{ __('messaging.topup.methods.wallet') }}</option>
                        <option value="cash">{{ __('messaging.topup.methods.cash') }}</option>
                        <option value="cheque">{{ __('messaging.topup.methods.cheque') }}</option>
                        <option value="other">{{ __('messaging.topup.methods.other') }}</option>
                    </select>
                    @error('paymentMethod') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('messaging.topup.fields.payment_reference') }}</label>
                    <input type="text" wire:model="paymentReference" class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('paymentReference') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-2 md:col-span-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('messaging.topup.fields.slip') }}</label>
                    <input type="file" wire:model="slip" accept=".jpg,.jpeg,.png,.pdf" class="w-full border border-border bg-white px-3 py-2 text-sm">
                    <p class="text-xs text-text-muted">{{ __('messaging.topup.help.slip') }}</p>
                    <div wire:loading wire:target="slip" class="text-xs text-text-muted">{{ __('messaging.topup.uploading') }}</div>
                    @error('slip') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="submit,slip">
                    {{ __('messaging.topup.actions.submit') }}
                </button>
            </div>
        </form>
    </section>

    <section class="border border-border bg-white p-6 shadow-sm">
        <div class="mb-4 flex items-center justify-between">
            <h2 class="text-lg font-semibold text-text">{{ __('messaging.topup.sections.history') }}</h2>
            <button type="button" class="btn-outline" wire:click="refreshHistory" wire:loading.attr="disabled">
                {{ __('messaging.topup.actions.refresh') }}
            </button>
        </div>

        @if (empty($history))
            <p class="text-sm text-text-muted">{{ __('messaging.topup.history_empty') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-border text-left text-xs uppercase tracking-wide text-text-muted">
                            <th class="px-3 py-2">{{ __('messaging.topup.columns.date') }}</th>
                            <th class="px-3 py-2">{{ __('messaging.topup.columns.npr_amount') }}</th>
                            <th class="px-3 py-2">{{ __('messaging.topup.columns.requested_points') }}</th>
                            <th class="px-3 py-2">{{ __('messaging.topup.columns.method') }}</th>
                            <th class="px-3 py-2">{{ __('messaging.topup.columns.reference') }}</th>
                            <th class="px-3 py-2">{{ __('messaging.topup.columns.status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($history as $row)
                            <tr class="border-b border-border/60">
                                <td class="px-3 py-2 text-text-muted">{{ $row['created_at'] ?? $row['requested_at'] ?? '—' }}</td>
                                <td class="px-3 py-2">{{ $row['npr_amount'] ?? '—' }}</td>
                                <td class="px-3 py-2">{{ $row['requested_points'] ?? '—' }}</td>
                                <td class="px-3 py-2">{{ $row['payment_method'] ?? '—' }}</td>
                                <td class="px-3 py-2">{{ $row['payment_reference'] ?? '—' }}</td>
                                <td class="px-3 py-2">
                                    <span class="inline-flex items-center px-2 py-0.5 text-xs font-medium bg-surface-2 text-text">
                                        {{ $row['status'] ?? '—' }}
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</div>
