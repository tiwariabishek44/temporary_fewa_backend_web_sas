<div class="space-y-6">
    <section class="border border-border bg-white p-6 shadow-sm">
        <div class="flex items-start justify-between gap-4">
            <div>
                <h2 class="text-lg font-semibold text-text">{{ __('mail_settings.page.heading') }}</h2>
                <p class="mt-1 text-sm text-text-muted">{{ __('mail_settings.page.subheading') }}</p>
            </div>
            <span class="inline-flex items-center gap-1 border border-border bg-surface-alt px-2 py-1 text-xs font-semibold uppercase tracking-wide text-text-muted">
                {{ __('mail_settings.page.fallback_notice') }}
            </span>
        </div>
    </section>

    <form wire:submit.prevent="save" class="space-y-6">
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">{{ __('mail_settings.sections.transport') }}</h3>
            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('mail_settings.fields.mailer') }} <span class="text-status-danger">*</span></label>
                    <x-admin.select wire:model="mailer"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @foreach ($mailerOptions as $option)
                            <option value="{{ $option }}">{{ __('mail_settings.options.mailer.'.$option) }}</option>
                        @endforeach
                    </x-admin.select>
                    @error('mailer') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('mail_settings.fields.host') }}</label>
                    <input type="text" wire:model="host" placeholder="mail.example.com"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('host') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('mail_settings.fields.port') }} <span class="text-status-danger">*</span></label>
                    <input type="number" wire:model="port" min="1" max="65535"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('port') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('mail_settings.fields.encryption') }} <span class="text-status-danger">*</span></label>
                    <x-admin.select wire:model="encryption"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @foreach ($encryptionOptions as $option)
                            <option value="{{ $option }}">{{ __('mail_settings.options.encryption.'.$option) }}</option>
                        @endforeach
                    </x-admin.select>
                    @error('encryption') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">{{ __('mail_settings.sections.credentials') }}</h3>
            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('mail_settings.fields.username') }}</label>
                    {{-- data-skip-autosave: the SMTP account name (persisted as
                         `mail.username`). A plain type="text" input whose key matches no
                         CONFIDENTIAL_* entry in admin-autosave.js, so it was being
                         written to localStorage in cleartext alongside the transport
                         host/port — i.e. everything but the password. --}}
                    <input type="text" wire:model="username" autocomplete="off" data-skip-autosave
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('username') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                <div class="space-y-2">
                    <label class="flex items-center justify-between text-xs font-semibold uppercase tracking-wide text-text-muted">
                        <span>{{ __('mail_settings.fields.password') }}</span>
                        @if ($passwordConfigured)
                            <span class="inline-flex items-center gap-1 border border-status-success/40 bg-status-success/10 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-status-success">
                                {{ __('mail_settings.badges.password_set') }}
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1 border border-status-warning/40 bg-status-warning/10 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-status-warning">
                                {{ __('mail_settings.badges.password_missing') }}
                            </span>
                        @endif
                    </label>
                    {{-- data-skip-autosave: already excluded by type and by key; marked
                         explicitly so the guard survives a later input-type change. --}}
                    <input type="password" wire:model="password" autocomplete="new-password" data-skip-autosave
                        placeholder="{{ $passwordConfigured ? __('mail_settings.placeholders.password_keep') : __('mail_settings.placeholders.password_new') }}"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <p class="text-xs text-text-muted">{{ __('mail_settings.help.password') }}</p>
                    @error('password') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">{{ __('mail_settings.sections.from') }}</h3>
            <div class="grid gap-4 md:grid-cols-2">
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('mail_settings.fields.from_address') }} <span class="text-status-danger">*</span></label>
                    <input type="email" wire:model="fromAddress"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('fromAddress') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('mail_settings.fields.from_name') }} <span class="text-status-danger">*</span></label>
                    <input type="text" wire:model="fromName"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('fromName') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        <div class="flex flex-wrap items-center justify-between gap-3">
            <button type="button"
                wire:click="resetSettings"
                wire:confirm="{{ __('mail_settings.confirm.reset') }}"
                class="border border-border bg-white px-4 py-2 text-sm font-semibold text-status-danger hover:bg-status-danger hover:text-white">
                {{ __('mail_settings.actions.reset') }}
            </button>
            <button type="submit"
                class="btn-primary"
                wire:loading.attr="disabled"
                wire:loading.class="opacity-75 cursor-wait">
                {{ __('mail_settings.actions.save') }}
            </button>
        </div>
    </form>

    <section class="border border-border bg-white p-6 shadow-sm space-y-4">
        <div>
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">{{ __('mail_settings.sections.test') }}</h3>
            <p class="mt-1 text-sm text-text-muted">{{ __('mail_settings.help.test') }}</p>
        </div>
        <div class="grid gap-3 md:grid-cols-[1fr_auto] md:items-end">
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('mail_settings.fields.test_recipient') }}</label>
                <input type="email" wire:model="testEmail"
                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('testEmail') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            <button type="button"
                wire:click="sendTest"
                wire:loading.attr="disabled"
                wire:loading.class="opacity-75 cursor-wait"
                class="btn-primary md:w-auto">
                {{ __('mail_settings.actions.send_test') }}
            </button>
        </div>
    </section>
</div>
