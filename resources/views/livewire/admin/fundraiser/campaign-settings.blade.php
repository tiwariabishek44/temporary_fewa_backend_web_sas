<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style header --}}
    <x-admin.mobile.header :title="__('Fundraiser Settings')"
        :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />

    <section class="border border-border bg-white p-6 shadow-sm">
        <h3 class="mb-4 text-sm font-bold uppercase tracking-wide text-text-muted">{{ __('Fundraiser Settings') }}</h3>
        <form wire:submit="save" class="space-y-4">
            <div class="md:max-w-sm">
                <label class="block text-sm font-semibold text-text">{{ __('Default Minimum Donation (NPR)') }}</label>
                <input type="number" wire:model="defaultMinDonation" min="1"
                    class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('defaultMinDonation') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
            </div>
            <div>
                <button type="submit" class="bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    {{ __('Save Settings') }}
                </button>
            </div>
        </form>
    </section>
</div>
