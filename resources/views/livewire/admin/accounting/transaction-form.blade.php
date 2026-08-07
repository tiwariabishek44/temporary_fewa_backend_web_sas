@php
    use App\Models\AccountingTransaction;
    $isEdit = $transaction !== null;
    $headerTitle = $isEdit
        ? __('accounting.transactions.edit_title', ['id' => $transaction->id])
        : ($type === AccountingTransaction::TYPE_EXPENSE
            ? __('accounting.transactions.create_title_expense')
            : __('accounting.transactions.create_title'));
    $r = function (string $name, array $params = []): string {
        return \Illuminate\Support\Facades\Route::has($name) ? route($name, $params) : '#';
    };
@endphp

<div class="flex justify-end">
    {{-- Slide-over: right-aligned panel, list stays visible to the left --}}
    <div class="w-full md:max-w-xl border border-border bg-white shadow-sm">
        {{-- MOBILE (md:hidden): house style --}}
        <x-admin.mobile.header :title="$headerTitle" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />

        <div class="hidden md:flex items-center justify-between border-b border-border px-4 py-3">
            <div>
                <h1 class="text-base font-semibold text-text">{{ $headerTitle }}</h1>
                @if ($isReadOnly && $transaction?->isMirrored())
                    <p class="mt-0.5 text-xs text-text-muted">
                        {{ __('accounting.transactions.mirrored_read_only') }}
                    </p>
                @endif
            </div>
            <a href="{{ $r('admin.accounting.transactions.index') }}"
               class="text-xs font-semibold text-text-muted hover:text-text">
                <i class="ph ph-x text-lg" aria-hidden="true"></i>
                <span class="sr-only">{{ __('accounting.actions.cancel') }}</span>
            </a>
        </div>

        <form wire:submit.prevent="save" class="space-y-4 px-4 py-4">
            {{-- Type toggle (hidden when editing — type follows category) --}}
            @unless ($isEdit)
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('accounting.labels.type') }}
                    </label>
                    <div class="mt-2 inline-flex border border-border" role="radiogroup">
                        <button type="button"
                                wire:click="$set('type', 'income')"
                                aria-pressed="{{ $type === 'income' ? 'true' : 'false' }}"
                                class="px-3 py-1.5 text-xs font-semibold {{ $type === 'income' ? 'bg-brand-primary text-white' : 'bg-surface text-text hover:bg-surface-alt' }}">
                            {{ __('accounting.labels.income') }}
                        </button>
                        <button type="button"
                                wire:click="$set('type', 'expense')"
                                aria-pressed="{{ $type === 'expense' ? 'true' : 'false' }}"
                                class="border-l border-border px-3 py-1.5 text-xs font-semibold {{ $type === 'expense' ? 'bg-brand-primary text-white' : 'bg-surface text-text hover:bg-surface-alt' }}">
                            {{ __('accounting.labels.expense') }}
                        </button>
                    </div>
                </div>
            @endunless

            <div>
                <label for="occurred_on" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('accounting.labels.date') }} <span class="text-status-danger">*</span>
                </label>
                <input type="date" id="occurred_on" wire:model="occurred_on"
                       :disabled="$isReadOnly"
                       class="mt-1 w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 disabled:opacity-60">
                @error('occurred_on') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="category_id" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('accounting.labels.category') }} <span class="text-status-danger">*</span>
                </label>
                <x-admin.select id="category_id" wire:model="category_id"
                        :disabled="$isReadOnly"
                        class="mt-1 w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 disabled:opacity-60">
                    <option value="">{{ __('accounting.transactions.any_category') }}</option>
                    @foreach ($categoryTree as $root)
                        <option value="{{ $root['id'] }}">{{ $root['name_en'] }}</option>
                        @foreach ($root['children'] as $child)
                            <option value="{{ $child['id'] }}">&nbsp;&nbsp;└ {{ $child['name_en'] }}</option>
                        @endforeach
                    @endforeach
                </x-admin.select>
                @error('category_id') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="amount_npr" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('accounting.labels.amount_npr') }} <span class="text-status-danger">*</span>
                </label>
                <input type="number" id="amount_npr" wire:model="amount_npr" step="0.01" min="0.01"
                       :disabled="$isReadOnly"
                       class="mt-1 w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 disabled:opacity-60">
                @error('amount_npr') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="payee_or_payer" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('accounting.labels.payee_or_payer') }}
                    </label>
                    <input type="text" id="payee_or_payer" wire:model="payee_or_payer"
                           :disabled="$isReadOnly"
                           class="mt-1 w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 disabled:opacity-60">
                </div>
                <div>
                    <label for="reference_no" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('accounting.labels.reference_no') }}
                    </label>
                    <input type="text" id="reference_no" wire:model="reference_no"
                           :disabled="$isReadOnly"
                           class="mt-1 w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 disabled:opacity-60">
                </div>
            </div>

            <div>
                <label for="payment_method_id" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('accounting.labels.payment_method') }}
                </label>
                <x-admin.select id="payment_method_id" wire:model="payment_method_id"
                        :disabled="$isReadOnly"
                        class="mt-1 w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 disabled:opacity-60">
                    <option value="">{{ __('accounting.transactions.any_method') }}</option>
                    @foreach ($paymentMethods as $method)
                        <option value="{{ $method->id }}">{{ $method->name_en }}</option>
                    @endforeach
                </x-admin.select>
            </div>

            <div>
                <label for="description" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('accounting.labels.description') }}
                </label>
                <textarea id="description" wire:model="description" rows="2"
                          :disabled="$isReadOnly"
                          class="mt-1 w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 disabled:opacity-60"></textarea>
            </div>

            <div>
                <label for="description_ne" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('accounting.labels.description_ne') }}
                </label>
                <textarea id="description_ne" wire:model="description_ne" rows="2"
                          :disabled="$isReadOnly"
                          class="mt-1 w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 disabled:opacity-60"></textarea>
            </div>

            @unless ($isReadOnly)
                <div>
                    <label for="receipt" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('accounting.labels.receipt') }}
                    </label>
                    <input type="file" id="receipt" wire:model="receipt"
                           accept="image/png,image/jpeg,application/pdf"
                           class="mt-1 w-full border border-border bg-surface px-3 py-1.5 text-sm">
                    @error('receipt') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror

                    @if ($existingReceiptName && ! $receipt)
                        <p class="mt-1 text-xs text-text-muted">
                            <i class="ph ph-paperclip" aria-hidden="true"></i>
                            {{ $existingReceiptName }}
                            <button type="button" wire:click="removeReceipt"
                                    class="ml-2 text-status-danger hover:underline">
                                {{ __('accounting.actions.remove_receipt') }}
                            </button>
                        </p>
                    @endif
                </div>
            @elseif ($transaction?->isMirrored() && $transaction?->source_payment_id)
                <div class="border border-border bg-surface-alt p-3 text-xs text-text-muted">
                    <a href="{{ $r('admin.payments.index') }}"
                       class="font-semibold text-brand-primary hover:underline">
                        {{ __('accounting.transactions.view_source_payment') }} →
                    </a>
                </div>
            @endif

            {{-- Void block (edit mode, non-mirrored, non-voided only) --}}
            @if ($isEdit && ! $isReadOnly)
                <div class="border-t border-border pt-4">
                    @if (! $voiding)
                        <button type="button"
                                wire:click="$set('voiding', true)"
                                class="text-xs font-semibold text-status-danger hover:underline">
                            {{ __('accounting.transactions.void_action') }}
                        </button>
                    @else
                        <div class="space-y-2 border border-status-danger/40 bg-status-danger/5 p-3">
                            <label for="void_reason" class="block text-xs font-semibold uppercase tracking-wide text-status-danger">
                                {{ __('accounting.transactions.void_reason_prompt') }}
                            </label>
                            <input type="text" id="void_reason" wire:model="void_reason"
                                   class="w-full border border-border bg-white px-3 py-1.5 text-sm focus:border-status-danger focus:outline-none focus:ring-2 focus:ring-status-danger/40">
                            @error('void_reason') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                            <div class="flex gap-2">
                                <button type="button" wire:click="void"
                                        class="bg-status-danger px-3 py-1.5 text-xs font-semibold text-white hover:bg-status-danger/90">
                                    {{ __('accounting.actions.void') }}
                                </button>
                                <button type="button" wire:click="$set('voiding', false)"
                                        class="border border-border px-3 py-1.5 text-xs font-semibold text-text hover:bg-surface-alt">
                                    {{ __('accounting.actions.cancel') }}
                                </button>
                            </div>
                        </div>
                    @endif
                </div>
            @endif

            <div class="flex items-center justify-end gap-2 border-t border-border pt-4">
                <a href="{{ $r('admin.accounting.transactions.index') }}"
                   class="border border-border bg-white px-3 py-1.5 text-xs font-semibold text-text hover:bg-surface-alt">
                    {{ __('accounting.actions.cancel') }}
                </a>
                @unless ($isReadOnly)
                    <button type="submit"
                            class="bg-brand-primary px-4 py-1.5 text-xs font-semibold text-white hover:bg-brand-primary/90">
                        {{ __('accounting.transactions.save_entry') }}
                    </button>
                @endunless
            </div>
        </form>
    </div>
</div>
