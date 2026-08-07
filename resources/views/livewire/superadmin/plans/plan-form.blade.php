<div class="space-y-6">
    {{-- Page header --}}
    <div class="flex items-center gap-4">
        <a href="{{ route('superadmin.plans.index') }}"
            class="rounded-lg p-2 text-gray-400 transition hover:bg-gray-800 hover:text-white">
            <i class="ph ph-arrow-left text-lg"></i>
        </a>
        <div>
            <h1 class="text-2xl font-bold text-white">{{ $editing ? 'Edit Plan' : 'Create Plan' }}</h1>
            <p class="mt-1 text-sm text-gray-400">
                {{ $editing ? "Update settings for {$name}" : 'Add a new plan to the catalog' }}
            </p>
        </div>
    </div>

    @if (session()->has('message'))
        <div class="rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-3 text-sm text-status-success">
            {{ session('message') }}
        </div>
    @endif

    <form wire:submit="save" class="space-y-6">
        {{-- Basics --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h2 class="mb-4 text-lg font-semibold text-white">Basics</h2>

            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-1">
                    <label for="name" class="text-sm font-medium text-gray-300">Plan Name *</label>
                    <input type="text" id="name" wire:model.live.debounce.300ms="name"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                        placeholder="e.g. Starter">
                    @error('name') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-1">
                    <label for="slug" class="text-sm font-medium text-gray-300">Slug *</label>
                    <input type="text" id="slug" wire:model.blur="slug"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                        placeholder="starter" {{ $editing ? 'disabled' : '' }}>
                    @error('slug') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="mt-4 space-y-1">
                <label for="description" class="text-sm font-medium text-gray-300">Description</label>
                <textarea id="description" wire:model="description" rows="3"
                    class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                    placeholder="What is this plan for?"></textarea>
                @error('description') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
        </div>

        {{-- Pricing --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h2 class="mb-4 text-lg font-semibold text-white">Pricing</h2>
            <div class="grid gap-4 md:grid-cols-3">
                <div class="space-y-1">
                    <label for="price_monthly" class="text-sm font-medium text-gray-300">Monthly Price *</label>
                    <input type="number" step="0.01" min="0" id="price_monthly" wire:model="price_monthly"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    @error('price_monthly') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label for="price_yearly" class="text-sm font-medium text-gray-300">Yearly Price</label>
                    <input type="number" step="0.01" min="0" id="price_yearly" wire:model="price_yearly"
                        placeholder="leave blank to use 12× monthly"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    @error('price_yearly') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label for="currency" class="text-sm font-medium text-gray-300">Currency</label>
                    <input type="text" maxlength="3" id="currency" wire:model="currency"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm uppercase text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    @error('currency') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        {{-- Limits --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h2 class="mb-1 text-lg font-semibold text-white">Limits</h2>
            <p class="mb-4 text-xs text-gray-500">Leave blank for unlimited.</p>
            <div class="grid gap-4 md:grid-cols-3">
                <div class="space-y-1">
                    <label for="max_members" class="text-sm font-medium text-gray-300">Max Members</label>
                    <input type="number" min="0" id="max_members" wire:model="max_members"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    @error('max_members') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label for="max_admins" class="text-sm font-medium text-gray-300">Max Admins</label>
                    <input type="number" min="0" id="max_admins" wire:model="max_admins"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    @error('max_admins') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label for="max_storage_gb" class="text-sm font-medium text-gray-300">Max Storage (GB)</label>
                    <input type="number" min="0" id="max_storage_gb" wire:model="max_storage_gb"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    @error('max_storage_gb') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        {{-- Quotas & overages --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h2 class="mb-1 text-lg font-semibold text-white">Quotas & Overages</h2>
            <p class="mb-4 text-xs text-gray-500">Monthly included quantities and per-unit charge once exceeded.</p>
            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-1">
                    <label class="text-sm font-medium text-gray-300">SMS — Monthly Quota</label>
                    <input type="number" min="0" wire:model="sms_quota_monthly"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    @error('sms_quota_monthly') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-sm font-medium text-gray-300">SMS — Overage Rate (per msg)</label>
                    <input type="number" step="0.01" min="0" wire:model="sms_overage_rate"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    @error('sms_overage_rate') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-sm font-medium text-gray-300">AI Calls — Monthly Quota</label>
                    <input type="number" min="0" wire:model="ai_calls_monthly"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    @error('ai_calls_monthly') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-sm font-medium text-gray-300">AI — Overage Rate (per call)</label>
                    <input type="number" step="0.01" min="0" wire:model="ai_overage_rate"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    @error('ai_overage_rate') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1 md:col-span-2">
                    <label class="text-sm font-medium text-gray-300">Storage — Overage Rate (per GB)</label>
                    <input type="number" step="0.01" min="0" wire:model="storage_overage_rate"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    @error('storage_overage_rate') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        {{-- Modules --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h2 class="mb-4 text-lg font-semibold text-white">Included Modules</h2>
            <p class="mb-4 text-sm text-gray-400">Modules a tenant on this plan can enable. Tenant admin still chooses which to turn on.</p>

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($availableModules as $key => $label)
                    <label class="flex items-center gap-3 rounded-lg border border-gray-700 bg-gray-800/50 p-3 transition hover:border-gray-600 cursor-pointer">
                        <input type="checkbox" wire:model="included_modules" value="{{ $key }}"
                            class="h-4 w-4 rounded border-gray-600 bg-gray-700 text-brand-primary focus:ring-brand-primary focus:ring-offset-0">
                        <span class="text-sm text-gray-300">{{ $label }}</span>
                    </label>
                @endforeach
            </div>
            @error('included_modules') <p class="mt-2 text-xs text-status-danger">{{ $message }}</p> @enderror
        </div>

        {{-- Public marketing --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h2 class="mb-1 text-lg font-semibold text-white">Public Marketing</h2>
            <p class="mb-4 text-xs text-gray-500">When public, this plan appears on /pricing and self-service signup.</p>
            <div class="grid gap-4 md:grid-cols-2">
                <label class="flex items-center gap-3 rounded-lg border border-gray-700 bg-gray-800/50 p-3 cursor-pointer md:col-span-2">
                    <input type="checkbox" wire:model="is_public" class="h-4 w-4 rounded border-gray-600 bg-gray-700 text-brand-primary focus:ring-brand-primary">
                    <div>
                        <div class="text-sm text-gray-200">Show on public pricing page</div>
                        <div class="text-xs text-gray-500">Visitors can pick this plan during signup.</div>
                    </div>
                </label>
                <div class="space-y-1 md:col-span-2">
                    <label class="text-sm font-medium text-gray-300">Public Sort Order</label>
                    <input type="number" min="0" wire:model="public_sort_order"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary md:w-48">
                    @error('public_sort_order') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-sm font-medium text-gray-300">Marketing Features — English</label>
                    <p class="text-xs text-gray-500">One bullet per line.</p>
                    <textarea wire:model="marketing_features_en_raw" rows="6"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                        placeholder="Up to 500 members&#10;SMS notifications&#10;PDF certificates"></textarea>
                    @error('marketing_features_en_raw') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-sm font-medium text-gray-300">Marketing Features — Nepali</label>
                    <p class="text-xs text-gray-500">प्रत्येक पंक्तिमा एउटा विशेषता।</p>
                    <textarea wire:model="marketing_features_ne_raw" rows="6"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"></textarea>
                    @error('marketing_features_ne_raw') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        {{-- Visibility --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h2 class="mb-4 text-lg font-semibold text-white">Visibility & Defaults</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <label class="flex items-center gap-3 rounded-lg border border-gray-700 bg-gray-800/50 p-3 cursor-pointer">
                    <input type="checkbox" wire:model="is_active" class="h-4 w-4 rounded border-gray-600 bg-gray-700 text-brand-primary focus:ring-brand-primary">
                    <div>
                        <div class="text-sm text-gray-200">Active</div>
                        <div class="text-xs text-gray-500">Available to assign to tenants</div>
                    </div>
                </label>
                <label class="flex items-center gap-3 rounded-lg border border-gray-700 bg-gray-800/50 p-3 cursor-pointer">
                    <input type="checkbox" wire:model="is_featured" class="h-4 w-4 rounded border-gray-600 bg-gray-700 text-brand-primary focus:ring-brand-primary">
                    <div>
                        <div class="text-sm text-gray-200">Featured</div>
                        <div class="text-xs text-gray-500">Highlighted on landing page</div>
                    </div>
                </label>
                <label class="flex items-center gap-3 rounded-lg border border-gray-700 bg-gray-800/50 p-3 cursor-pointer md:col-span-2">
                    <input type="checkbox" wire:model="is_trial_default" class="h-4 w-4 rounded border-gray-600 bg-gray-700 text-brand-primary focus:ring-brand-primary">
                    <div>
                        <div class="text-sm text-gray-200">Default trial plan</div>
                        <div class="text-xs text-gray-500">New tenants are auto-subscribed to this plan in trial mode. Only one plan can hold this flag.</div>
                    </div>
                </label>
                <div class="space-y-1 md:col-span-2">
                    <label for="sort_order" class="text-sm font-medium text-gray-300">Sort Order</label>
                    <input type="number" min="0" id="sort_order" wire:model="sort_order"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary md:w-48">
                    @error('sort_order') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        {{-- Submit --}}
        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('superadmin.plans.index') }}"
                class="rounded-lg border border-gray-700 px-4 py-2 text-sm font-medium text-gray-300 transition hover:bg-gray-800">
                Cancel
            </a>
            <button type="submit"
                class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-6 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                wire:loading.attr="disabled" wire:loading.class="opacity-50 cursor-not-allowed">
                <span wire:loading.remove wire:target="save"><i class="ph ph-floppy-disk text-base"></i></span>
                <span wire:loading wire:target="save"><i class="ph ph-spinner-gap animate-spin text-base"></i></span>
                {{ $editing ? 'Update Plan' : 'Create Plan' }}
            </button>
        </div>
    </form>
</div>
