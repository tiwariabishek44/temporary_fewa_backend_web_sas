<div class="space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('superadmin.domains.index') }}"
            class="rounded-lg p-2 text-gray-400 transition hover:bg-gray-800 hover:text-white">
            <i class="ph ph-arrow-left text-lg"></i>
        </a>
        <div>
            <h1 class="text-2xl font-bold text-white">{{ $editing ? 'Edit Domain' : 'Add Domain' }}</h1>
            <p class="mt-1 text-sm text-gray-400">
                {{ $editing ? 'Update domain configuration' : 'Add a new domain to a tenant' }}
            </p>
        </div>
    </div>

    <form wire:submit="save" class="space-y-6">
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h2 class="mb-4 text-lg font-semibold text-white">Domain Configuration</h2>

            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-1">
                    <label for="tenant_id" class="text-sm font-medium text-gray-300">Tenant *</label>
                    <select id="tenant_id" wire:model="tenant_id" {{ $editing ? 'disabled' : '' }}
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                        <option value="">Select tenant...</option>
                        @foreach ($tenants as $t)
                            <option value="{{ $t->id }}">{{ $t->name }} ({{ $t->slug }})</option>
                        @endforeach
                    </select>
                    @error('tenant_id') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-1">
                    <label class="text-sm font-medium text-gray-300">Domain Type</label>
                    <div class="flex items-center gap-4 pt-1">
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="radio" wire:model="is_subdomain" value="yes"
                                class="h-4 w-4 border-gray-600 bg-gray-700 text-brand-primary focus:ring-brand-primary">
                            <span class="text-sm text-gray-300">Subdomain</span>
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="radio" wire:model="is_subdomain" value="no"
                                class="h-4 w-4 border-gray-600 bg-gray-700 text-brand-primary focus:ring-brand-primary">
                            <span class="text-sm text-gray-300">Custom Domain</span>
                        </label>
                    </div>
                </div>

                <div class="space-y-1">
                    <label for="domain" class="text-sm font-medium text-gray-300">
                        {{ $is_subdomain === 'yes' ? 'Subdomain' : 'Custom Domain' }} *
                    </label>
                    <input type="text" id="domain" wire:model="domain"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
                        placeholder="{{ $is_subdomain === 'yes' ? 'e.g. myorg' : 'e.g. app.myorg.com' }}">
                    @if ($is_subdomain === 'yes' && $domain)
                        <p class="text-xs text-gray-500">{{ $domain }}.{{ config('app.domain', 'fewaoms.com') }}</p>
                    @endif
                    @error('domain') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-3 pt-6">
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="checkbox" wire:model="is_primary"
                            class="h-4 w-4 rounded border-gray-600 bg-gray-700 text-brand-primary focus:ring-brand-primary focus:ring-offset-0">
                        <span class="text-sm text-gray-300">Primary domain</span>
                    </label>
                    @if ($is_subdomain !== 'yes')
                        <label class="flex items-center gap-3 cursor-pointer">
                            <input type="checkbox" wire:model="is_verified"
                                class="h-4 w-4 rounded border-gray-600 bg-gray-700 text-brand-primary focus:ring-brand-primary focus:ring-offset-0">
                            <span class="text-sm text-gray-300">DNS Verified</span>
                        </label>
                    @endif
                </div>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('superadmin.domains.index') }}"
                class="rounded-lg border border-gray-700 px-4 py-2 text-sm font-medium text-gray-300 transition hover:bg-gray-800">
                Cancel
            </a>
            <button type="submit"
                class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-6 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <i class="ph ph-floppy-disk text-base"></i>
                {{ $editing ? 'Update Domain' : 'Add Domain' }}
            </button>
        </div>
    </form>
</div>
