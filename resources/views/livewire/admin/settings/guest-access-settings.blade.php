<div class="space-y-6">
    <form wire:submit.prevent="save" class="space-y-6">
        {{-- Master Switch --}}
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">
                {{ __('settings.guest_access.sections.master') }}
            </h3>

            <label class="flex items-start gap-4 rounded-lg border-2 px-5 py-4 transition cursor-pointer
                {{ $allowBrowsing ? 'border-brand-primary bg-brand-primary/5' : 'border-border' }}">
                <div class="pt-0.5">
                    <input type="checkbox"
                        wire:model.live="allowBrowsing"
                        class="h-5 w-5 rounded border-border text-brand-primary focus:ring-brand-primary/40">
                </div>
                <div class="flex-1">
                    <span class="text-sm font-semibold text-text">{{ __('settings.guest_access.fields.allow_browsing') }}</span>
                    <p class="mt-0.5 text-xs text-text-muted">{{ __('settings.guest_access.help.allow_browsing') }}</p>
                </div>
                <div class="pt-0.5">
                    @if ($allowBrowsing)
                        <span class="inline-flex items-center rounded-full bg-status-success/10 px-2.5 py-0.5 text-xs font-medium text-status-success">
                            {{ __('settings.modules.status.enabled') }}
                        </span>
                    @else
                        <span class="inline-flex items-center rounded-full bg-status-danger/10 px-2.5 py-0.5 text-xs font-medium text-status-danger">
                            {{ __('settings.modules.status.disabled') }}
                        </span>
                    @endif
                </div>
            </label>
        </section>

        {{-- Per-Feature Access --}}
        <section class="border border-border bg-white p-6 shadow-sm space-y-1 {{ !$allowBrowsing ? 'opacity-50 pointer-events-none' : '' }}">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted mb-4">
                {{ __('settings.guest_access.sections.features') }}
            </h3>

            @foreach ([
                ['field' => 'accessNews', 'label' => 'settings.guest_access.fields.news', 'help' => 'settings.guest_access.help.news'],
                ['field' => 'accessNotices', 'label' => 'settings.guest_access.fields.notices', 'help' => 'settings.guest_access.help.notices'],
                ['field' => 'accessEvents', 'label' => 'settings.guest_access.fields.events', 'help' => 'settings.guest_access.help.events'],
                ['field' => 'accessPressReleases', 'label' => 'settings.guest_access.fields.press_releases', 'help' => 'settings.guest_access.help.press_releases'],
                ['field' => 'accessBoardMembers', 'label' => 'settings.guest_access.fields.board_members', 'help' => 'settings.guest_access.help.board_members'],
                ['field' => 'accessFoundingMembers', 'label' => 'settings.guest_access.fields.founding_members', 'help' => 'settings.guest_access.help.founding_members'],
                ['field' => 'accessMediaGallery', 'label' => 'settings.guest_access.fields.media_gallery', 'help' => 'settings.guest_access.help.media_gallery'],
                ['field' => 'accessDownloads', 'label' => 'settings.guest_access.fields.downloads', 'help' => 'settings.guest_access.help.downloads'],
                ['field' => 'accessFundRaiser', 'label' => 'settings.guest_access.fields.fund_raiser', 'help' => 'settings.guest_access.help.fund_raiser'],
                ['field' => 'accessMembersDirectory', 'label' => 'settings.guest_access.fields.members_directory', 'help' => 'settings.guest_access.help.members_directory'],
                ['field' => 'accessAbout', 'label' => 'settings.guest_access.fields.about', 'help' => 'settings.guest_access.help.about'],
                ['field' => 'accessContact', 'label' => 'settings.guest_access.fields.contact', 'help' => 'settings.guest_access.help.contact'],
                ['field' => 'accessTerms', 'label' => 'settings.guest_access.fields.terms', 'help' => 'settings.guest_access.help.terms'],
                ['field' => 'accessPrivacy', 'label' => 'settings.guest_access.fields.privacy', 'help' => 'settings.guest_access.help.privacy'],
                ['field' => 'accessVision', 'label' => 'settings.guest_access.fields.vision', 'help' => 'settings.guest_access.help.vision'],
            ] as $feature)
                <label class="flex items-start gap-4 rounded-lg border border-border px-5 py-4 transition hover:border-brand-primary/40 hover:bg-surface/50 cursor-pointer">
                    <div class="pt-0.5">
                        <input type="checkbox"
                            wire:model="{{ $feature['field'] }}"
                            class="h-5 w-5 rounded border-border text-brand-primary focus:ring-brand-primary/40"
                            {{ !$allowBrowsing ? 'disabled' : '' }}>
                    </div>
                    <div class="flex-1">
                        <span class="text-sm font-semibold text-text">{{ __($feature['label']) }}</span>
                        <p class="mt-0.5 text-xs text-text-muted">{{ __($feature['help']) }}</p>
                    </div>
                    <div class="pt-0.5">
                        @if ($this->{$feature['field']})
                            <span class="inline-flex items-center rounded-full bg-status-success/10 px-2.5 py-0.5 text-xs font-medium text-status-success">
                                {{ __('settings.modules.status.enabled') }}
                            </span>
                        @else
                            <span class="inline-flex items-center rounded-full bg-status-danger/10 px-2.5 py-0.5 text-xs font-medium text-status-danger">
                                {{ __('settings.modules.status.disabled') }}
                            </span>
                        @endif
                    </div>
                </label>
            @endforeach
        </section>

        {{-- Info Notice --}}
        <div class="rounded-lg border border-brand-primary/30 bg-brand-primary/5 p-4">
            <div class="flex items-start gap-3">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="mt-0.5 h-5 w-5 flex-shrink-0 text-brand-primary">
                    <path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-7-4a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM9 9a.75.75 0 0 0 0 1.5h.253a.25.25 0 0 1 .244.304l-.459 2.066A1.75 1.75 0 0 0 10.747 15H11a.75.75 0 0 0 0-1.5h-.253a.25.25 0 0 1-.244-.304l.459-2.066A1.75 1.75 0 0 0 9.253 9H9Z" clip-rule="evenodd" />
                </svg>
                <p class="text-sm text-text">{{ __('settings.guest_access.help.info') }}</p>
            </div>
        </div>

        {{-- Warning Notice --}}
        <div class="rounded-lg border border-status-warning/30 bg-status-warning/5 p-4">
            <div class="flex items-start gap-3">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="mt-0.5 h-5 w-5 flex-shrink-0 text-status-warning">
                    <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495ZM10 6a.75.75 0 0 1 .75.75v3.5a.75.75 0 0 1-1.5 0v-3.5A.75.75 0 0 1 10 6Zm0 9a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd" />
                </svg>
                <p class="text-sm text-text">{{ __('settings.guest_access.help.warning') }}</p>
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit"
                class="inline-flex items-center gap-2 bg-brand-primary px-6 py-2.5 text-sm font-medium text-white transition hover:bg-brand-primary-hover focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="save">{{ __('settings.guest_access.actions.save') }}</span>
                <span wire:loading wire:target="save">{{ __('common.saving') }}...</span>
            </button>
        </div>
    </form>
</div>
