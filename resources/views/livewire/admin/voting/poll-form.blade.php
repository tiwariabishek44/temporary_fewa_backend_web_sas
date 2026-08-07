<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header :title="$pollId ? __('voting.edit_heading') : __('voting.create_heading')" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />

    {{-- Header --}}
    <div class="hidden border border-border bg-white shadow-sm md:block">
        <div class="flex items-center gap-3 px-4 py-3">
            <a href="{{ route('admin.voting.index') }}" class="text-text-muted hover:text-brand-primary">
                <i class="ph ph-arrow-left text-lg"></i>
            </a>
            <h1 class="text-base font-semibold text-text">
                {{ $pollId ? __('voting.edit_heading') : __('voting.create_heading') }}
            </h1>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Main column --}}
        <div class="space-y-4 lg:col-span-2">
            {{-- Basics --}}
            <div class="space-y-3 border border-border bg-white p-4 shadow-sm">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('voting.field_title') }}</label>
                    <input type="text" wire:model="title"
                           placeholder="{{ __('voting.field_title_placeholder') }}"
                           class="mt-1 w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('title') <span class="mt-1 block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('voting.field_description') }}</label>
                    <textarea wire:model="description" rows="3"
                              placeholder="{{ __('voting.field_description_placeholder') }}"
                              class="mt-1 w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                </div>
            </div>

            {{-- Options --}}
            <div class="space-y-3 border border-border bg-white p-4 shadow-sm">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-text">{{ __('voting.field_options') }}</h2>
                    <button type="button" wire:click="addOption"
                            class="inline-flex items-center gap-1 text-xs font-semibold text-brand-primary hover:underline">
                        <i class="ph ph-plus"></i> {{ __('voting.add_option') }}
                    </button>
                </div>
                @error('options') <span class="block text-[11px] text-status-danger">{{ $message }}</span> @enderror

                <div class="space-y-2">
                    @foreach ($options as $index => $option)
                        <div class="flex items-center gap-2" wire:key="option-{{ $index }}">
                            <span class="w-6 text-center text-xs text-text-muted">{{ $index + 1 }}</span>
                            <input type="text" wire:model="options.{{ $index }}.label"
                                   placeholder="{{ __('voting.field_option_placeholder') }}"
                                   class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            <button type="button" wire:click="moveOption({{ $index }}, 'up')" @disabled($index === 0)
                                    title="{{ __('voting.move_up') }}"
                                    class="text-text-muted hover:text-brand-primary disabled:opacity-30">
                                <i class="ph ph-arrow-up"></i>
                            </button>
                            <button type="button" wire:click="moveOption({{ $index }}, 'down')" @disabled($index === count($options) - 1)
                                    title="{{ __('voting.move_down') }}"
                                    class="text-text-muted hover:text-brand-primary disabled:opacity-30">
                                <i class="ph ph-arrow-down"></i>
                            </button>
                            <button type="button" wire:click="removeOption({{ $index }})" @disabled(count($options) <= 2)
                                    title="{{ __('voting.remove_option') }}"
                                    class="text-text-muted hover:text-status-danger disabled:opacity-30">
                                <i class="ph ph-trash"></i>
                            </button>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Settings --}}
            <div class="space-y-3 border border-border bg-white p-4 shadow-sm">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('voting.field_max_selections') }}</label>
                    <input type="number" min="1" wire:model="maxSelections"
                           class="mt-1 w-32 border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <p class="mt-1 text-[11px] text-text-muted">{{ __('voting.field_max_selections_hint') }}</p>
                    @error('maxSelections') <span class="mt-1 block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                </div>

                <label class="flex items-center gap-2 text-sm text-text">
                    <input type="checkbox" wire:model="allowRevote" class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary/40">
                    <span>{{ __('voting.field_allow_revote') }}</span>
                </label>
            </div>

            {{-- Schedule --}}
            <div class="space-y-3 border border-border bg-white p-4 shadow-sm">
                <h2 class="text-sm font-semibold text-text">{{ __('voting.field_schedule') }}</h2>
                <p class="text-[11px] text-text-muted">{{ __('voting.field_schedule_hint') }}</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('voting.field_opens_at') }}</label>
                        <input type="datetime-local" wire:model="opensAt"
                               class="mt-1 w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('voting.field_closes_at') }}</label>
                        <input type="datetime-local" wire:model="closesAt"
                               class="mt-1 w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('closesAt') <span class="mt-1 block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                    </div>
                </div>
            </div>
        </div>

        {{-- Sidebar: audience --}}
        <div class="space-y-4">
            <div class="space-y-3 border border-border bg-white p-4 shadow-sm">
                <span class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('voting.audience_heading') }}</span>

                <label class="flex items-center gap-2 text-sm text-text">
                    <input type="checkbox" wire:model.live="broadcastAll" class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary/40">
                    <span>{{ __('voting.audience_broadcast') }}</span>
                </label>
                <p class="text-[11px] text-text-muted">{{ __('voting.audience_broadcast_hint') }}</p>

                @if (! $broadcastAll)
                    <div class="space-y-3 border-t border-border pt-3">
                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('voting.audience_membership_status') }}</label>
                            <x-admin.multiselect wire:model.live="audienceMembershipStatuses"
                                    class="mt-1 w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                @foreach ($availableMembershipStatuses as $statusOption)
                                    <option value="{{ $statusOption }}">{{ ucfirst($statusOption) }}</option>
                                @endforeach
                            </x-admin.multiselect>
                            <p class="mt-1 text-[11px] text-text-muted">{{ __('voting.audience_multi_select_hint') }}</p>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('voting.audience_membership_type') }}</label>
                            <x-admin.multiselect wire:model.live="audienceMembershipTypeIds"
                                    class="mt-1 w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                @foreach ($membershipTypeOptions as $type)
                                    <option value="{{ $type['id'] }}">{{ $type['name'] }}</option>
                                @endforeach
                            </x-admin.multiselect>
                            <p class="mt-1 text-[11px] text-text-muted">{{ __('voting.audience_multi_select_hint') }}</p>
                        </div>

                        <div class="space-y-2">
                            <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('voting.audience_user_search') }}</label>
                            <input type="search" wire:model.live.debounce.300ms="userSearch"
                                   placeholder="{{ __('voting.audience_user_search_placeholder') }}"
                                   class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @if ($userSearch !== '' && empty($userSearchResults))
                                <p class="text-[11px] text-text-muted">{{ __('voting.audience_user_search_empty') }}</p>
                            @endif
                            @if (! empty($userSearchResults))
                                <ul class="divide-y divide-border border border-border bg-white text-sm">
                                    @foreach ($userSearchResults as $result)
                                        <li class="flex items-center justify-between px-3 py-2">
                                            <div>
                                                <p class="font-semibold text-text">{{ $result['name'] }}</p>
                                                <p class="text-xs text-text-muted">
                                                    {{ $result['email'] ?? '—' }}
                                                    @if (! empty($result['member_code']))
                                                        • {{ $result['member_code'] }}
                                                    @endif
                                                </p>
                                            </div>
                                            <button type="button" wire:click="addAudienceUser({{ $result['id'] }})"
                                                    class="text-xs font-semibold text-brand-primary hover:underline">{{ __('voting.audience_user_add') }}</button>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>

                        @if (! empty($selectedUsers))
                            <div>
                                <span class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('voting.audience_users') }}</span>
                                <div class="mt-2 flex flex-wrap gap-2">
                                    @foreach ($selectedUsers as $user)
                                        <span class="inline-flex items-center gap-2 bg-brand-primary/10 px-3 py-1 text-xs text-brand-primary">
                                            <span>{{ $user['name'] }}</span>
                                            <button type="button" wire:click="removeAudienceUser({{ $user['id'] }})"
                                                    class="text-[11px] font-semibold uppercase tracking-wide">{{ __('voting.audience_user_remove') }}</button>
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                @endif

                <div class="border-t border-border pt-3">
                    <p class="text-sm font-semibold text-text">{{ __('voting.eligible_count', ['count' => number_format($eligibleCount)]) }}</p>
                    <p class="text-[11px] text-text-muted">{{ __('voting.eligible_count_hint') }}</p>
                </div>
            </div>

            {{-- Actions --}}
            <div class="space-y-2 border border-border bg-white p-4 shadow-sm">
                <button type="button" wire:click="saveDraft" wire:loading.attr="disabled"
                        class="w-full border border-border bg-white px-3 py-2 text-xs font-semibold text-text hover:bg-surface">
                    {{ $pollId ? __('voting.update_draft') : __('voting.save_draft') }}
                </button>
                <button type="button" wire:click="publish" wire:loading.attr="disabled"
                        wire:confirm="{{ __('voting.confirm_publish') }}"
                        class="w-full bg-brand-primary px-3 py-2 text-xs font-semibold text-white hover:bg-brand-primary/90">
                    {{ __('voting.publish_now') }}
                </button>
            </div>
        </div>
    </div>
</div>
