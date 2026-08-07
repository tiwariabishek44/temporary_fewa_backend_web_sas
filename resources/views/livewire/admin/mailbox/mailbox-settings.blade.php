<div class="space-y-6">
    <form wire:submit.prevent="save" class="space-y-6">
        {{-- Account info --}}
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">
                {{ __('mailbox.settings.account_info') }}
            </h3>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('mailbox.settings.display_name') }}
                    </label>
                    <input type="text" wire:model="displayName"
                        placeholder="{{ __('mailbox.settings.display_name_placeholder') }}"
                        class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                </div>
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('mailbox.settings.email_address') }} <span class="text-status-danger">*</span>
                    </label>
                    <input type="email" wire:model="emailAddress"
                        class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('emailAddress') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        {{-- SMTP configuration --}}
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">
                {{ __('mailbox.settings.smtp_title') }}
            </h3>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('mailbox.settings.host') }} <span class="text-status-danger">*</span>
                    </label>
                    <input type="text" wire:model="smtpHost" placeholder="smtp.example.com"
                        class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('smtpHost') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div class="space-y-2">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('mailbox.settings.port') }} <span class="text-status-danger">*</span>
                        </label>
                        <input type="number" wire:model="smtpPort"
                            class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    </div>
                    <div class="space-y-2">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('mailbox.settings.encryption') }}
                        </label>
                        <x-admin.select wire:model="smtpEncryption"
                            class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            <option value="tls">TLS</option>
                            <option value="ssl">SSL</option>
                            <option value="none">{{ __('mailbox.settings.none') }}</option>
                        </x-admin.select>
                    </div>
                </div>
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('mailbox.settings.username') }} <span class="text-status-danger">*</span>
                    </label>
                    {{-- data-skip-autosave: half of the SMTP credential pair. It is a
                         plain type="text" input and the key `smtpUsername` matches no
                         CONFIDENTIAL_* entry in admin-autosave.js, so it was being
                         written to localStorage in cleartext. --}}
                    <input type="text" wire:model="smtpUsername" data-skip-autosave
                        class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('smtpUsername') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('mailbox.settings.password') }} {{ $hasExistingAccount ? '' : '*' }}
                    </label>
                    {{-- data-skip-autosave: already excluded twice over (type="password"
                         plus the `password` token), but marked explicitly so the guard
                         survives a later switch to a show/hide-password text input. --}}
                    <input type="password" wire:model="smtpPassword" data-skip-autosave
                        placeholder="{{ $hasExistingAccount ? __('mailbox.settings.password_unchanged') : '' }}"
                        class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('smtpPassword') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        {{-- IMAP configuration --}}
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">
                {{ __('mailbox.settings.imap_title') }}
            </h3>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('mailbox.settings.host') }} <span class="text-status-danger">*</span>
                    </label>
                    <input type="text" wire:model="imapHost" placeholder="imap.example.com"
                        class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('imapHost') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div class="space-y-2">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('mailbox.settings.port') }} <span class="text-status-danger">*</span>
                        </label>
                        <input type="number" wire:model="imapPort"
                            class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    </div>
                    <div class="space-y-2">
                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                            {{ __('mailbox.settings.encryption') }}
                        </label>
                        <x-admin.select wire:model="imapEncryption"
                            class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            <option value="ssl">SSL</option>
                            <option value="tls">TLS</option>
                            <option value="none">{{ __('mailbox.settings.none') }}</option>
                        </x-admin.select>
                    </div>
                </div>
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('mailbox.settings.username') }} <span class="text-status-danger">*</span>
                    </label>
                    {{-- data-skip-autosave: half of the IMAP credential pair; same gap as
                         smtpUsername above (type="text", key not on any denylist). --}}
                    <input type="text" wire:model="imapUsername" data-skip-autosave
                        class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('imapUsername') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-2">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('mailbox.settings.password') }} {{ $hasExistingAccount ? '' : '*' }}
                    </label>
                    {{-- data-skip-autosave: defence in depth, as for smtpPassword. --}}
                    <input type="password" wire:model="imapPassword" data-skip-autosave
                        placeholder="{{ $hasExistingAccount ? __('mailbox.settings.password_unchanged') : '' }}"
                        class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('imapPassword') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
            </div>
        </section>

        {{-- Status --}}
        @if ($hasExistingAccount)
            <div class="flex items-center gap-3 px-1">
                @if ($isVerified)
                    <span class="inline-flex items-center gap-1.5 text-sm text-status-success">
                        <span class="h-2.5 w-2.5 rounded-full bg-status-success"></span>
                        {{ __('mailbox.settings.verified') }}
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 text-sm text-status-warning">
                        <span class="h-2.5 w-2.5 rounded-full bg-status-warning"></span>
                        {{ __('mailbox.settings.not_verified') }}
                    </span>
                @endif
            </div>
        @endif

        {{-- Actions --}}
        <div class="flex flex-wrap items-center gap-3">
            <button type="submit"
                class="inline-flex items-center gap-2 bg-brand-primary px-6 py-2.5 text-sm font-medium text-white transition hover:bg-brand-primary-hover focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">{{ __('mailbox.settings.save') }}</span>
                <span wire:loading wire:target="save">{{ __('common.saving') }}...</span>
            </button>

            @if ($hasExistingAccount)
                <button type="button" wire:click="testSmtp"
                    class="inline-flex items-center gap-2 border border-border px-4 py-2.5 text-sm font-medium text-text transition hover:bg-surface"
                    wire:loading.attr="disabled" wire:target="testSmtp">
                    <span wire:loading.remove wire:target="testSmtp">{{ __('mailbox.settings.test_smtp') }}</span>
                    <span wire:loading wire:target="testSmtp">{{ __('mailbox.settings.testing') }}...</span>
                </button>
                <button type="button" wire:click="testImap"
                    class="inline-flex items-center gap-2 border border-border px-4 py-2.5 text-sm font-medium text-text transition hover:bg-surface"
                    wire:loading.attr="disabled" wire:target="testImap">
                    <span wire:loading.remove wire:target="testImap">{{ __('mailbox.settings.test_imap') }}</span>
                    <span wire:loading wire:target="testImap">{{ __('mailbox.settings.testing') }}...</span>
                </button>
                <button type="button" wire:click="testBoth"
                    class="inline-flex items-center gap-2 border border-brand-primary px-4 py-2.5 text-sm font-medium text-brand-primary transition hover:bg-brand-primary/5"
                    wire:loading.attr="disabled" wire:target="testBoth">
                    <span wire:loading.remove wire:target="testBoth">{{ __('mailbox.settings.test_both') }}</span>
                    <span wire:loading wire:target="testBoth">{{ __('mailbox.settings.testing') }}...</span>
                </button>
            @endif
        </div>
    </form>
</div>
