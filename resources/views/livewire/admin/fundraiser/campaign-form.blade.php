<div class="space-y-6">
    <div class="flex items-center justify-between">
        <a href="{{ route('admin.fundraiser.index') }}" class="text-sm text-brand-primary hover:underline">&larr; {{ __('Back to Fundraising') }}</a>
    </div>

    <form wire:submit="save" class="space-y-6">
        <div class="grid gap-6 lg:grid-cols-3">
            {{-- Main Content --}}
            <div class="space-y-6 lg:col-span-2">
                {{-- Basic Info --}}
                <section class="border border-border bg-white p-6 shadow-sm">
                    <h3 class="mb-4 text-sm font-bold uppercase tracking-wide text-text-muted">{{ __('Campaign Details') }}</h3>
                    <div class="grid gap-4 md:grid-cols-2">
                        <div>
                            <label class="block text-sm font-semibold text-text">{{ __('Title (English)') }} <span class="text-status-danger">*</span></label>
                            <input type="text" wire:model="title_en" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('title_en') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-text">{{ __('Title (Nepali)') }}</label>
                            <input type="text" wire:model="title_ne" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('title_ne') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                        </div>
                        @if ($koActive)
                        <div>
                            <label class="block text-sm font-semibold text-text">{{ __('Title (Korean)') }}</label>
                            <input type="text" wire:model="title_ko" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('title_ko') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                        </div>
                        @endif
                        <div>
                            <label class="block text-sm font-semibold text-text">{{ __('Summary (English)') }}</label>
                            <textarea rows="3" wire:model="summary_en" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                            @error('summary_en') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-text">{{ __('Summary (Nepali)') }}</label>
                            <textarea rows="3" wire:model="summary_ne" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                            @error('summary_ne') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                        </div>
                        @if ($koActive)
                        <div class="md:col-span-2">
                            <label class="block text-sm font-semibold text-text">{{ __('Summary (Korean)') }}</label>
                            <textarea rows="3" wire:model="summary_ko" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                            @error('summary_ko') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                        </div>
                        @endif
                        <div class="md:col-span-2">
                            <label class="block text-sm font-semibold text-text">{{ __('Body (English)') }}</label>
                            <textarea rows="6" wire:model="body_en" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                            @error('body_en') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-sm font-semibold text-text">{{ __('Body (Nepali)') }}</label>
                            <textarea rows="6" wire:model="body_ne" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                            @error('body_ne') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                        </div>
                        @if ($koActive)
                        <div class="md:col-span-2">
                            <label class="block text-sm font-semibold text-text">{{ __('Body (Korean)') }}</label>
                            <textarea rows="6" wire:model="body_ko" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                            @error('body_ko') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                        </div>
                        @endif
                    </div>
                </section>

                {{-- Financial Settings --}}
                <section class="border border-border bg-white p-6 shadow-sm">
                    <h3 class="mb-4 text-sm font-bold uppercase tracking-wide text-text-muted">{{ __('Financial') }}</h3>
                    <div class="grid gap-4 md:grid-cols-3">
                        <div>
                            <label class="block text-sm font-semibold text-text">{{ __('Goal Amount (NPR)') }}</label>
                            <input type="number" step="0.01" wire:model="goal_amount_npr" placeholder="{{ __('Optional') }}" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('goal_amount_npr') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-text">{{ __('Min Donation (NPR)') }} <span class="text-status-danger">*</span></label>
                            <input type="number" step="0.01" wire:model="min_donation_npr" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('min_donation_npr') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-text">{{ __('Max Donation (NPR)') }}</label>
                            <input type="number" step="0.01" wire:model="max_donation_npr" placeholder="{{ __('Optional') }}" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('max_donation_npr') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                        </div>
                    </div>
                </section>

                {{-- Tiers --}}
                <section class="border border-border bg-white p-6 shadow-sm">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-sm font-bold uppercase tracking-wide text-text-muted">{{ __('Donation Tiers') }}</h3>
                        <button type="button" wire:click="addTier" class="text-sm font-semibold text-brand-primary hover:underline">+ {{ __('Add Tier') }}</button>
                    </div>
                    @foreach ($tiers as $index => $tier)
                        <div class="mb-4 border border-border p-4 relative">
                            <button type="button" wire:click="removeTier({{ $index }})" class="absolute top-2 right-2 text-status-danger hover:text-status-danger/80 text-xs">&times; {{ __('Remove') }}</button>
                            <div class="grid gap-3 md:grid-cols-3">
                                <div>
                                    <label class="block text-xs font-semibold text-text-muted">{{ __('Label (EN)') }} <span class="text-status-danger">*</span></label>
                                    <input type="text" wire:model="tiers.{{ $index }}.label_en" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    @error("tiers.{$index}.label_en") <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-text-muted">{{ __('Label (NE)') }}</label>
                                    <input type="text" wire:model="tiers.{{ $index }}.label_ne" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    @error("tiers.{$index}.label_ne") <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                                </div>
                                @if ($koActive)
                                <div>
                                    <label class="block text-xs font-semibold text-text-muted">{{ __('Label (KO)') }}</label>
                                    <input type="text" wire:model="tiers.{{ $index }}.label_ko" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    @error("tiers.{$index}.label_ko") <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                                </div>
                                @endif
                                <div>
                                    <label class="block text-xs font-semibold text-text-muted">{{ __('Amount (NPR)') }} <span class="text-status-danger">*</span></label>
                                    <input type="number" step="0.01" wire:model="tiers.{{ $index }}.amount_npr" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    @error("tiers.{$index}.amount_npr") <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                                </div>
                            </div>
                        </div>
                    @endforeach
                    @if (empty($tiers))
                        <p class="text-sm text-text-muted">{{ __('No tiers defined. Donors will enter a custom amount.') }}</p>
                    @endif
                </section>
            </div>

            {{-- Sidebar --}}
            <div class="space-y-6">
                {{-- Schedule --}}
                <section class="border border-border bg-white p-6 shadow-sm">
                    <h3 class="mb-4 text-sm font-bold uppercase tracking-wide text-text-muted">{{ __('Schedule') }}</h3>
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-semibold text-text">{{ __('Starts At') }}</label>
                            <input type="datetime-local" wire:model="starts_at" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('starts_at') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-text">{{ __('Ends At') }}</label>
                            <input type="datetime-local" wire:model="ends_at" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('ends_at') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
                        </div>
                    </div>
                </section>

                {{-- Options --}}
                <section class="border border-border bg-white p-6 shadow-sm">
                    <h3 class="mb-4 text-sm font-bold uppercase tracking-wide text-text-muted">{{ __('Options') }}</h3>
                    <div class="space-y-3">
                        <label class="flex items-center gap-2 text-sm text-text">
                            <input type="checkbox" wire:model="allow_guest_donations" class="border-border text-brand-primary focus:ring-brand-primary/40">
                            {{ __('Allow guest donations') }}
                        </label>
                        <label class="flex items-center gap-2 text-sm text-text">
                            <input type="checkbox" wire:model="show_donor_names" class="border-border text-brand-primary focus:ring-brand-primary/40">
                            {{ __('Show donor names') }}
                        </label>
                        <label class="flex items-center gap-2 text-sm text-text">
                            <input type="checkbox" wire:model="show_progress_bar" class="border-border text-brand-primary focus:ring-brand-primary/40">
                            {{ __('Show progress bar') }}
                        </label>
                        <label class="flex items-center gap-2 text-sm text-text">
                            <input type="checkbox" wire:model="is_featured" class="border-border text-brand-primary focus:ring-brand-primary/40">
                            {{ __('Featured campaign') }}
                        </label>
                    </div>
                </section>

                {{-- Payment Methods --}}
                <section class="border border-border bg-white p-6 shadow-sm">
                    <h3 class="mb-4 text-sm font-bold uppercase tracking-wide text-text-muted">{{ __('Payment Methods') }}</h3>
                    @foreach ($paymentMethods as $pm)
                        <label class="flex items-center gap-2 text-sm text-text mb-2">
                            <input type="checkbox" wire:model="selectedPaymentMethods" value="{{ $pm->id }}" class="border-border text-brand-primary focus:ring-brand-primary/40">
                            {{ $pm->name_en }}
                        </label>
                    @endforeach
                    @if ($paymentMethods->isEmpty())
                        <p class="text-sm text-text-muted">{{ __('No payment methods available.') }}</p>
                    @endif
                </section>

                {{-- Actions --}}
                <div class="flex gap-3">
                    <button type="submit" class="flex-1 bg-brand-primary px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40" wire:loading.attr="disabled">
                        {{ $campaign ? __('Update Campaign') : __('Create Campaign') }}
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
