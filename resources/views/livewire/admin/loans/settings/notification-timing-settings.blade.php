<div>
    {{-- MOBILE (md:hidden): house style header --}}
    <x-admin.mobile.header :title="__('loans.settings.timing.page_title')"
        :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" class="mb-4" />

    <div class="md:border md:border-border md:bg-white p-0 md:p-6 md:shadow-sm">
        <div class="hidden md:block">
            <h1 class="text-lg font-semibold text-text">{{ __('loans.settings.timing.page_title') }}</h1>
            <p class="mt-1 text-sm text-text-muted">{{ __('loans.settings.timing.page_subtitle') }}</p>
        </div>

        <div class="mt-6 grid gap-4 md:grid-cols-2">
            <div>
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.settings.timing.hour_label') }}</label>
                <x-admin.select wire:model.defer="notificationHour"
                    class="mt-1 w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @foreach ($hours as $h)
                        <option value="{{ $h }}">{{ str_pad((string) $h, 2, '0', STR_PAD_LEFT) }}:00</option>
                    @endforeach
                </x-admin.select>
                <p class="mt-1 text-xs text-text-muted">{{ __('loans.settings.timing.hour_help') }}</p>
                @error('notificationHour') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('loans.settings.timing.timezone_label') }}</label>
                <x-admin.select wire:model.defer="notificationTimezone"
                    class="mt-1 w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @foreach ($timezones as $tz)
                        <option value="{{ $tz }}">{{ $tz }}</option>
                    @endforeach
                </x-admin.select>
                @error('notificationTimezone') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="mt-6">
            <button type="button" wire:click="save"
                class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary/90">
                <i class="ph ph-check"></i> {{ __('loans.settings.save') }}
            </button>
        </div>
    </div>
</div>
