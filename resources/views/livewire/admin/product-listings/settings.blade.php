<div class="space-y-6">
    <div class="border border-border bg-surface p-6">
        <h2 class="mb-4 text-base font-medium text-text">{{ __('Product Listings Settings') }}</h2>

        <div class="space-y-4">
            <div class="flex items-center gap-3">
                <input type="checkbox" wire:model="autoApprove" id="auto-approve" class="border-border">
                <div>
                    <label for="auto-approve" class="text-sm font-medium text-text">{{ __('Auto-approve products') }}</label>
                    <p class="text-xs text-text-muted">{{ __('New product listings will be approved automatically without admin review.') }}</p>
                </div>
            </div>

            <div class="flex items-center gap-3">
                <input type="checkbox" wire:model="publicEnabled" id="public-enabled" class="border-border">
                <div>
                    <label for="public-enabled" class="text-sm font-medium text-text">{{ __('Public catalog enabled') }}</label>
                    <p class="text-xs text-text-muted">{{ __('Allow visitors to browse the product catalog publicly.') }}</p>
                </div>
            </div>
        </div>

        <div class="mt-6">
            <button wire:click="save" class="bg-brand-primary px-5 py-2 text-sm text-white">
                {{ __('Save Settings') }}
            </button>
        </div>
    </div>
</div>
