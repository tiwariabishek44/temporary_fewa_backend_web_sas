<div class="space-y-6">
    <form wire:submit.prevent="save" class="space-y-6">
        <section class=" border border-border bg-white p-6 shadow-sm grid gap-4 md:grid-cols-2">
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.general.fields.name_en') }} <span class="text-status-danger">*</span></label>
                <input type="text" wire:model="nameEn"
                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('nameEn')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.general.fields.name_ne') }} <span class="text-status-danger">*</span></label>
                <input type="text" wire:model="nameNe"
                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('nameNe')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.general.fields.address_en') }}</label>
                <textarea wire:model="addressEn" rows="2"
                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
            </div>
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.general.fields.address_ne') }}</label>
                <textarea wire:model="addressNe" rows="2"
                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
            </div>
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.general.fields.phone_primary') }}</label>
                <input type="text" wire:model="phonePrimary"
                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('phonePrimary')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.general.fields.phone_secondary') }}</label>
                <input type="text" wire:model="phoneSecondary"
                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                    placeholder="{{ __('settings.general.placeholders.phone_secondary') }}">
                @error('phoneSecondary')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.general.fields.email') }}</label>
                <input type="email" wire:model="email"
                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('email')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.general.fields.established_year') }} <span class="text-status-danger">*</span></label>
                <input type="number" wire:model="establishedYear"
                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                @error('establishedYear')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
        </section>

        <section class=" border border-border bg-white p-6 shadow-sm grid gap-4 md:grid-cols-2">
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.general.fields.social_facebook') }}</label>
                <input type="url" wire:model="facebook"
                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                    placeholder="https://facebook.com/your-page">
                @error('facebook')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.general.fields.social_instagram') }}</label>
                <input type="url" wire:model="instagram"
                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                    placeholder="https://instagram.com/your-handle">
                @error('instagram')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.general.fields.social_youtube') }}</label>
                <input type="url" wire:model="youtube"
                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                    placeholder="https://youtube.com/@channel">
                @error('youtube')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.general.fields.social_x') }}</label>
                <input type="url" wire:model="xHandle"
                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                    placeholder="https://x.com/username">
                @error('xHandle')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.general.fields.social_tiktok') }}</label>
                <input type="url" wire:model="tiktok"
                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                    placeholder="https://www.tiktok.com/@username">
                @error('tiktok')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
        </section>

        <section class=" border border-border bg-white p-6 shadow-sm grid gap-4 md:grid-cols-2">
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.general.fields.privacy_url') }} <span class="text-status-danger">*</span></label>
                <input type="text" wire:model="privacyUrl"
                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            </div>
            <div class="space-y-2">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.general.fields.terms_url') }} <span class="text-status-danger">*</span></label>
                <input type="text" wire:model="termsUrl"
                    class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            </div>
        </section>

        <section class=" border border-border bg-white p-6 shadow-sm">
            <h2 class="text-lg font-semibold text-text">{{ __('settings.general.sections.signatures') }}</h2>
            <p class="mt-1 text-sm text-text-muted">{{ __('settings.general.help.signatures_hint') }}</p>
            <div class="mt-4 grid gap-6 md:grid-cols-2">
                <div class="space-y-2">
                    <x-image-cropper
                        name="chiefSecretarySignature"
                        :preview="$chiefSecretarySignaturePreview"
                        :label="__('settings.general.fields.chief_secretary_signature')"
                        preview-class="h-24 w-full object-contain"
                        stacked
                    />
                </div>
                <div class="space-y-2">
                    <x-image-cropper
                        name="presidentSignature"
                        :preview="$presidentSignaturePreview"
                        :label="__('settings.general.fields.president_signature')"
                        preview-class="h-24 w-full object-contain"
                        stacked
                    />
                </div>
            </div>
        </section>

        <section class=" border border-border bg-white p-6 shadow-sm">
            <h2 class="text-lg font-semibold text-text">{{ __('settings.general.sections.features') }}</h2>
            <div class="mt-4 flex flex-col gap-3">
                <label class="flex items-center gap-2 text-sm text-text">
                    <input type="checkbox" wire:model="enablePush" value="1" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                    {{ __('settings.general.fields.enable_push') }}
                </label>
                <label class="flex items-center gap-2 text-sm text-text">
                    <input type="checkbox" wire:model="enableSms" value="1" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                    {{ __('settings.general.fields.enable_sms') }}
                </label>
                <div>
                    <label class="flex items-center gap-2 text-sm text-text">
                        <input type="checkbox" wire:model="autoInvoiceOnRegistration" value="1" class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                        {{ __('settings.general.fields.auto_invoice_on_registration') }}
                    </label>
                    @error('autoInvoiceOnRegistration')
                        <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </section>

        <div class="flex justify-end">
            <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">{{ __('settings.general.actions.save') }}</button>
        </div>
    </form>

    {{-- Sitemap Management Section --}}
    <section class=" border border-border bg-white p-6 shadow-sm">
        <div class="flex flex-col gap-4">
            <div>
                <h2 class="text-lg font-semibold text-text">Sitemap Management</h2>
                <p class="mt-1 text-sm text-text-muted">Generate and manage your website's sitemap.xml for SEO optimization</p>
            </div>

            @if($sitemapInfo['exists'])
                <div class=" border border-border bg-surface-alt p-4">
                    <div class="flex items-center justify-between">
                        <div class="space-y-1">
                            <p class="text-sm font-medium text-text">Sitemap Status: <span class="text-status-success">Generated</span></p>
                            <p class="text-xs text-text-muted">Last updated: {{ $sitemapInfo['lastModified'] }}</p>
                            <a href="{{ $sitemapInfo['url'] }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-xs font-medium text-brand-primary hover:underline">
                                View Sitemap
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3 w-3">
                                    <path fill-rule="evenodd" d="M4.25 5.5a.75.75 0 00-.75.75v8.5c0 .414.336.75.75.75h8.5a.75.75 0 00.75-.75v-4a.75.75 0 011.5 0v4A2.25 2.25 0 0112.75 17h-8.5A2.25 2.25 0 012 14.75v-8.5A2.25 2.25 0 014.25 4h5a.75.75 0 010 1.5h-5z" clip-rule="evenodd" />
                                    <path fill-rule="evenodd" d="M6.194 12.753a.75.75 0 001.06.053L16.5 4.44v2.81a.75.75 0 001.5 0v-4.5a.75.75 0 00-.75-.75h-4.5a.75.75 0 000 1.5h2.553l-9.056 8.194a.75.75 0 00-.053 1.06z" clip-rule="evenodd" />
                                </svg>
                            </a>
                        </div>
                        <button type="button" wire:click="generateSitemap" class="btn border border-border bg-white text-sm font-semibold text-brand-primary hover:bg-brand-primary hover:text-white">
                            Regenerate Sitemap
                        </button>
                    </div>
                </div>
            @else
                <div class=" border border-dashed border-border bg-surface-alt p-6 text-center">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="mx-auto h-12 w-12 text-text-muted">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                    </svg>
                    <p class="mt-2 text-sm font-medium text-text">No sitemap generated yet</p>
                    <p class="mt-1 text-xs text-text-muted">Click the button below to generate your first sitemap</p>
                    <button type="button" wire:click="generateSitemap" class="btn-primary mt-4">
                        Generate Sitemap
                    </button>
                </div>
            @endif

            <div class=" border border-brand-primary/30 bg-brand-primary/5 p-4">
                <div class="flex gap-3">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5 flex-shrink-0 text-brand-primary">
                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a.75.75 0 000 1.5h.253a.25.25 0 01.244.304l-.459 2.066A1.75 1.75 0 0010.747 15H11a.75.75 0 000-1.5h-.253a.25.25 0 01-.244-.304l.459-2.066A1.75 1.75 0 009.253 9H9z" clip-rule="evenodd" />
                    </svg>
                    <div class="text-xs text-text">
                        <p class="font-semibold">Sitemap Best Practices:</p>
                        <ul class="mt-2 list-disc space-y-1 pl-4">
                            <li>Regenerate sitemap after publishing new content (news, notices, media)</li>
                            <li>Submit sitemap to Google Search Console: {{ $sitemapInfo['url'] }}</li>
                            <li>Sitemap automatically includes all published pages, news, notices, and media albums</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>
