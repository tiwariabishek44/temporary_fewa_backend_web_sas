<div class="space-y-6">
    <form wire:submit.prevent="save" class="space-y-6">
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">
                {{ __('settings.date_calendar.heading') }}
            </h3>
            <p class="text-xs text-text-muted">
                {{ __('settings.date_calendar.help.intro') }}
            </p>

            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('settings.date_calendar.fields.default_calendar') }}
                    </label>
                    <x-admin.select wire:model="defaultCalendar"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <option value="ad">{{ __('settings.date_calendar.calendar.ad') }}</option>
                        <option value="bs">{{ __('settings.date_calendar.calendar.bs') }}</option>
                    </x-admin.select>
                    <p class="text-xs text-text-muted">
                        {{ __('settings.date_calendar.help.default_calendar') }}
                    </p>
                    @error('defaultCalendar')
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('settings.date_calendar.fields.both_render_mode') }}
                    </label>
                    <x-admin.select wire:model="bothRenderMode"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <option value="toggle">{{ __('settings.date_calendar.render_mode.toggle') }}</option>
                        <option value="side_by_side">{{ __('settings.date_calendar.render_mode.side_by_side') }}</option>
                    </x-admin.select>
                    <p class="text-xs text-text-muted">
                        {{ __('settings.date_calendar.help.both_render_mode') }}
                    </p>
                    @error('bothRenderMode')
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </section>

        <div class="flex justify-end">
            <button type="submit"
                class="inline-flex items-center gap-2 bg-brand-primary px-6 py-2.5 text-sm font-medium text-white transition hover:bg-brand-primary-hover focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="save">{{ __('settings.date_calendar.actions.save') }}</span>
                <span wire:loading wire:target="save">{{ __('common.saving') }}</span>
            </button>
        </div>
    </form>
</div>
