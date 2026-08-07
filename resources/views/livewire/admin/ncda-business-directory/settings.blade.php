<div class="space-y-6 md:max-w-3xl">
    @if (session('ok'))
        <div class="border-l-4 border-status-success bg-status-success/10 px-4 py-3 text-sm text-status-success">
            {{ session('ok') }}
        </div>
    @endif

    <div>
        <h2 class="text-lg font-semibold text-text">
            {{ __('ncda_business_directory.admin.settings_title') }}
        </h2>
        <p class="text-sm text-text-muted">{{ __('ncda_business_directory.admin.settings_subtitle') }}</p>
    </div>

    <form wire:submit.prevent="save" class="space-y-6">
        {{-- General toggles --}}
        <div class="border border-border bg-surface p-5 space-y-4">
            <h3 class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                {{ __('ncda_business_directory.admin.settings_general') }}
            </h3>

            <label class="flex items-start gap-3 cursor-pointer">
                <input type="checkbox" wire:model="gpsEnabled"
                       data-testid="gps-enabled-toggle"
                       class="mt-0.5 h-4 w-4 border-border text-brand-primary focus:ring-2 focus:ring-brand-primary/40">
                <span>
                    <span class="block text-sm font-semibold text-text">
                        {{ __('ncda_business_directory.admin.gps_enabled_label') }}
                    </span>
                    <span class="block text-xs text-text-muted">
                        {{ __('ncda_business_directory.admin.gps_enabled_help') }}
                    </span>
                </span>
            </label>

            <label class="flex items-start gap-3 cursor-pointer">
                <input type="checkbox" wire:model="autoApprove"
                       data-testid="auto-approve-toggle"
                       class="mt-0.5 h-4 w-4 border-border text-brand-primary focus:ring-2 focus:ring-brand-primary/40">
                <span>
                    <span class="block text-sm font-semibold text-text">
                        {{ __('ncda_business_directory.admin.auto_approve_label') }}
                    </span>
                    <span class="block text-xs text-text-muted">
                        {{ __('ncda_business_directory.admin.auto_approve_help') }}
                    </span>
                </span>
            </label>

            <label class="flex items-start gap-3 cursor-pointer">
                <input type="checkbox" wire:model="publicEnabled"
                       data-testid="public-enabled-toggle"
                       class="mt-0.5 h-4 w-4 border-border text-brand-primary focus:ring-2 focus:ring-brand-primary/40">
                <span>
                    <span class="block text-sm font-semibold text-text">
                        {{ __('ncda_business_directory.admin.public_enabled_label') }}
                    </span>
                    <span class="block text-xs text-text-muted">
                        {{ __('ncda_business_directory.admin.public_enabled_help') }}
                    </span>
                </span>
            </label>
        </div>

        {{-- Location depth --}}
        <div class="border border-border bg-surface p-5 space-y-3">
            <h3 class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                {{ __('ncda_business_directory.admin.location_depth_label') }}
            </h3>
            <p class="text-xs text-text-muted">{{ __('ncda_business_directory.admin.location_depth_help') }}</p>

            <div class="space-y-2">
                @foreach (['province', 'district', 'local_level'] as $depth)
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="radio" wire:model="locationDepth" value="{{ $depth }}"
                               data-testid="location-depth-{{ $depth }}"
                               class="h-4 w-4 border-border text-brand-primary focus:ring-2 focus:ring-brand-primary/40">
                        <span class="text-sm text-text">
                            {{ __('ncda_business_directory.admin.location_depth_'.$depth) }}
                        </span>
                    </label>
                @endforeach
            </div>
            @error('locationDepth')
                <span class="text-xs text-status-danger">{{ $message }}</span>
            @enderror
        </div>

        {{-- Registration eligibility --}}
        <div class="border border-border bg-surface p-5 space-y-3">
            <h3 class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                {{ __('ncda_business_directory.admin.eligibility_label') }}
            </h3>
            <p class="text-xs text-text-muted">{{ __('ncda_business_directory.admin.eligibility_help') }}</p>

            <x-admin.select wire:model="registrationEligibility"
                    data-testid="registration-eligibility-select"
                    class="w-full border border-border bg-surface px-3 py-2 text-sm text-text focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="members">{{ __('ncda_business_directory.admin.eligibility_members') }}</option>
                <option value="registered">{{ __('ncda_business_directory.admin.eligibility_registered') }}</option>
                <option value="both">{{ __('ncda_business_directory.admin.eligibility_both') }}</option>
            </x-admin.select>
            @error('registrationEligibility')
                <span class="text-xs text-status-danger">{{ $message }}</span>
            @enderror
        </div>

        <div class="flex justify-end">
            <button type="submit" data-testid="save-button"
                    class="inline-flex items-center gap-1.5 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <i class="ph ph-check"></i>
                {{ __('ncda_business_directory.admin.save') }}
            </button>
        </div>
    </form>
</div>
