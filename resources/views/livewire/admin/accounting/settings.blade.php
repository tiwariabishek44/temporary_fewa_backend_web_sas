<div class="space-y-4">
    <div class="border border-border bg-white shadow-sm">
        <div class="px-4 py-3">
            <h1 class="text-base font-semibold text-text">{{ __('accounting.settings.title') }}</h1>
        </div>
    </div>

    <form wire:submit.prevent="save" class="space-y-4">
        {{-- Fiscal year --}}
        <div class="border border-border bg-white shadow-sm">
            <div class="border-b border-border px-4 py-2.5">
                <h2 class="text-sm font-semibold text-text">{{ __('accounting.settings.fiscal_year_section') }}</h2>
            </div>
            <div class="px-4 py-4">
                <label for="fiscal_year_start_month" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('accounting.settings.fiscal_year_start_month') }}
                </label>
                <x-admin.select id="fiscal_year_start_month" wire:model="fiscal_year_start_month"
                        class="mt-1 w-full max-w-md border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @foreach ($monthOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-admin.select>
                <p class="mt-1 text-xs text-text-muted">{{ __('accounting.settings.fiscal_month_help') }}</p>
                @error('fiscal_year_start_month') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
        </div>

        {{-- Mirror --}}
        <div class="border border-border bg-white shadow-sm">
            <div class="border-b border-border px-4 py-2.5">
                <h2 class="text-sm font-semibold text-text">{{ __('accounting.settings.mirror_section') }}</h2>
            </div>
            <div class="space-y-3 px-4 py-4">
                <label class="inline-flex items-start gap-2 text-sm text-text">
                    <input type="checkbox" wire:model="include_membership_income"
                           class="mt-0.5 h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                    <span>{{ __('accounting.settings.include_membership_income') }}</span>
                </label>
                <p class="text-xs text-text-muted">{{ __('accounting.settings.mirror_description') }}</p>
                <div class="flex flex-wrap items-center gap-3 border-t border-border pt-3 text-xs">
                    <span class="text-text-muted">
                        {!! __('accounting.settings.currently_mirroring', ['count' => '<strong class="text-text">'.number_format($mirroredCount).'</strong>']) !!}
                    </span>
                    <button type="button" wire:click="rerunBackfill"
                            wire:loading.attr="disabled"
                            class="border border-border bg-white px-3 py-1.5 text-xs font-semibold text-text hover:bg-surface-alt">
                        <span wire:loading.remove wire:target="rerunBackfill">
                            <i class="ph ph-arrows-clockwise" aria-hidden="true"></i>
                            {{ __('accounting.settings.rerun_backfill') }}
                        </span>
                        <span wire:loading wire:target="rerunBackfill">
                            <i class="ph ph-circle-notch animate-spin" aria-hidden="true"></i>
                            {{ __('accounting.settings.backfill_running') }}
                        </span>
                    </button>
                </div>
                @if ($backfillReport)
                    <pre class="border border-border bg-surface-alt p-3 text-[11px] text-text-muted">{{ $backfillReport }}</pre>
                @endif
            </div>
        </div>

        {{-- Dashboard --}}
        <div class="border border-border bg-white shadow-sm">
            <div class="border-b border-border px-4 py-2.5">
                <h2 class="text-sm font-semibold text-text">{{ __('accounting.settings.dashboard_section') }}</h2>
            </div>
            <div class="px-4 py-4">
                <label for="dashboard_chart_months" class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('accounting.settings.dashboard_chart_months') }}
                </label>
                <x-admin.select id="dashboard_chart_months" wire:model="dashboard_chart_months"
                        class="mt-1 w-full max-w-xs border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @foreach ($chartMonthOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-admin.select>
                @error('dashboard_chart_months') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
        </div>

        {{-- Receipts --}}
        <div class="border border-border bg-white shadow-sm">
            <div class="border-b border-border px-4 py-2.5">
                <h2 class="text-sm font-semibold text-text">{{ __('accounting.settings.receipts_section') }}</h2>
            </div>
            <div class="space-y-2 px-4 py-4">
                <label class="inline-flex items-center gap-2 text-sm text-text">
                    <input type="checkbox" wire:model.live="require_receipt_enabled"
                           class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                    <span>{{ __('accounting.settings.receipt_threshold_label') }}</span>
                </label>
                <div class="flex items-center gap-2">
                    <input type="number" min="0" wire:model="receipt_threshold_npr"
                           @disabled(! $require_receipt_enabled)
                           class="w-32 border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 disabled:opacity-60">
                    <span class="text-xs text-text-muted">NPR</span>
                </div>
                @error('receipt_threshold_npr') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit"
                    class="bg-brand-primary px-4 py-1.5 text-xs font-semibold text-white hover:bg-brand-primary/90">
                {{ __('accounting.actions.save') }}
            </button>
        </div>
    </form>
</div>
