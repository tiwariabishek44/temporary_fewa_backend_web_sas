<form wire:submit.prevent="saveDraft" class="space-y-8">
    <header class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
        <div></div>
        <div class="flex flex-wrap gap-2">
            <button type="button" wire:click="saveDraft" class="btn border border-border bg-white text-sm font-semibold text-text hover:border-brand-primary hover:text-brand-primary" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">
                {{ __('notices.admin.actions.save_draft') }}
            </button>
            <button type="button" wire:click="savePublished" class="btn-primary text-sm" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">
                {{ __('notices.admin.actions.publish_now') }}
            </button>
            @if ($isEdit)
                <button type="button" wire:click="saveArchived" class="btn border border-status-warning bg-white text-sm font-semibold text-status-warning hover:bg-status-warning/10" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">
                    {{ __('notices.admin.actions.archive') }}
                </button>
            @endif
        </div>
    </header>

    <section class=" border border-border bg-white p-6 shadow-sm">
        <div class="grid gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2 space-y-6">
                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.title_en') }} <span class="text-status-danger">*</span></label>
                        <input type="text" wire:model.lazy="titleEn" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('titleEn') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.title_ne') }}</label>
                        <input type="text" wire:model.lazy="titleNe" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('titleNe') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    @if ($koActive)
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.title_ko') }}</label>
                        <input type="text" wire:model.lazy="titleKo" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('titleKo') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    @endif
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.valid_from') }}</label>
                        <input type="datetime-local" wire:model.lazy="validFrom" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('validFrom') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.valid_to') }}</label>
                        <input type="datetime-local" wire:model.lazy="validTo" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        @error('validTo') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.delivery_timing') }} <span class="text-status-danger">*</span></label>
                        <div class="mt-2 space-y-2">
                            <label class="flex items-center gap-2 text-sm text-text">
                                <input type="radio" value="now" wire:model="deliveryTiming" class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary/40">
                                <span>{{ __('notices.admin.fields.delivery_now') }}</span>
                            </label>
                            <label class="flex items-center gap-2 text-sm text-text">
                                <input type="radio" value="schedule" wire:model="deliveryTiming" class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary/40">
                                <span>{{ __('notices.admin.fields.delivery_schedule') }}</span>
                            </label>
                            @if ($deliveryTiming === 'schedule')
                                <div class="mt-3">
                                    <input type="datetime-local" wire:model="scheduledFor" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    @error('scheduledFor') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                                </div>
                            @endif
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.priority') }} <span class="text-status-danger">*</span></label>
                        <x-admin.select wire:model="priority" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            <option value="normal">{{ __('notices.admin.priority.normal') }}</option>
                            <option value="high">{{ __('notices.admin.priority.high') }}</option>
                            <option value="critical">{{ __('notices.admin.priority.critical') }}</option>
                        </x-admin.select>
                        @error('priority') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                </div>

                <div class="grid gap-4 md:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.body_en') }}</label>
                        <textarea wire:model.lazy="bodyEn" rows="8" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        @error('bodyEn') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.body_ne') }}</label>
                        <textarea wire:model.lazy="bodyNe" rows="8" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        @error('bodyNe') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    @if ($koActive)
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.body_ko') }}</label>
                        <textarea wire:model.lazy="bodyKo" rows="8" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                        @error('bodyKo') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    @endif
                </div>
            </div>

            <div class="space-y-6">
                @if ($suborgsEnabled)
                    <x-admin.suborg-share-scope
                        :share-scope="$shareScope"
                        :share-targets="$shareTargets"
                        :is-master-admin="$isMasterAdmin"
                        :scope-options="$shareScopeOptions"
                        :target-options="$shareTargetOptions"
                    />
                @endif

                <div class=" border border-border bg-surface p-4">
                    <span class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.channel_heading') }}</span>
                    <div class="mt-3 space-y-2 text-sm text-text">
                        <label class="flex items-center gap-2">
                            <input type="checkbox" wire:model="channelInApp" class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary/40">
                            <span>{{ __('notices.admin.fields.channel_in_app') }}</span>
                        </label>
                        <label class="flex items-center gap-2">
                            <input type="checkbox" wire:model="channelPush" class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary/40">
                            <span>{{ __('notices.admin.fields.channel_push') }}</span>
                        </label>
                        <label class="flex items-center gap-2">
                            <input type="checkbox" wire:model="channelSms" class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary/40">
                            <span>{{ __('notices.admin.fields.channel_sms') }}</span>
                        </label>
                        <label class="flex items-center gap-2">
                            <input type="checkbox" wire:model="channelEmail" class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary/40">
                            <span>{{ __('notices.admin.fields.channel_email') }}</span>
                        </label>
                    </div>
                    <div class="mt-4">
                        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.delivery_environment') }}</label>
                        <x-admin.select wire:model="deliveryEnvironment" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            <option value="production">{{ __('notices.admin.environments.production') }}</option>
                            <option value="staging">{{ __('notices.admin.environments.staging') }}</option>
                            <option value="development">{{ __('notices.admin.environments.development') }}</option>
                        </x-admin.select>
                        <p class="mt-1 text-[11px] text-text-muted">{{ __('notices.admin.fields.delivery_environment_hint') }}</p>
                        @error('deliveryEnvironment') <span class="mt-1 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    </div>
                    @error('channelInApp') <span class="mt-2 block text-xs text-status-danger">{{ $message }}</span> @enderror
                    @error('channelEmail') <span class="mt-2 block text-xs text-status-danger">{{ $message }}</span> @enderror
                </div>

                <div class=" border border-border bg-surface p-4">
                    <span class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.audience_heading') }}</span>
                    <div class="mt-3 space-y-3 text-sm text-text">
                        <label class="flex items-center gap-2">
                            <input type="checkbox" wire:model="broadcastAll" class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary/40">
                            <span>{{ __('notices.admin.fields.audience_broadcast') }}</span>
                        </label>
                        <p class="text-xs text-text-muted">{{ __('notices.admin.fields.audience_broadcast_hint') }}</p>

                        @if (! $broadcastAll)
                            <div class="space-y-4">
                                <div>
                                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.audience_membership_status') }}</label>
                                    <x-admin.multiselect wire:model="audienceMembershipStatuses" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                        @foreach ($availableMembershipStatuses as $status)
                                            <option value="{{ $status }}">{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
                                        @endforeach
                                    </x-admin.multiselect>
                                    <p class="mt-1 text-[11px] text-text-muted">{{ __('notices.admin.fields.audience_multi_select_hint') }}</p>
                                    @error('audienceMembershipStatuses') <span class="mt-1 block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                                    @error('audienceMembershipStatuses.*') <span class="mt-1 block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.audience_membership_type') }}</label>
                                    <x-admin.multiselect wire:model="audienceMembershipTypeIds" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                        @foreach ($membershipTypeOptions as $type)
                                            <option value="{{ $type['id'] }}">{{ $type['name'] }}</option>
                                        @endforeach
                                    </x-admin.multiselect>
                                    <p class="mt-1 text-[11px] text-text-muted">{{ __('notices.admin.fields.audience_multi_select_hint') }}</p>
                                    @error('audienceMembershipTypeIds') <span class="mt-1 block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                                    @error('audienceMembershipTypeIds.*') <span class="mt-1 block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.audience_account_source') }}</label>
                                    <x-admin.multiselect wire:model="audienceAccountSources" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                        @foreach ($availableAccountSources as $source)
                                            <option value="{{ $source }}">{{ __('notices.admin.fields.account_source_options.' . $source) }}</option>
                                        @endforeach
                                    </x-admin.multiselect>
                                    <p class="mt-1 text-[11px] text-text-muted">{{ __('notices.admin.fields.audience_multi_select_hint') }}</p>
                                    @error('audienceAccountSources') <span class="mt-1 block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                                    @error('audienceAccountSources.*') <span class="mt-1 block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                                </div>


                                <div>
                                    <span class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.audience_active_state') }}</span>
                                    <div class="mt-2 flex flex-wrap gap-3 text-sm text-text">
                                        <label class="flex items-center gap-2">
                                            <input type="radio" value="any" wire:model="audienceActiveState" class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary/40">
                                            <span>{{ __('notices.admin.fields.audience_active_any') }}</span>
                                        </label>
                                        <label class="flex items-center gap-2">
                                            <input type="radio" value="active" wire:model="audienceActiveState" class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary/40">
                                            <span>{{ __('notices.admin.fields.audience_active_only') }}</span>
                                        </label>
                                        <label class="flex items-center gap-2">
                                            <input type="radio" value="inactive" wire:model="audienceActiveState" class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary/40">
                                            <span>{{ __('notices.admin.fields.audience_inactive_only') }}</span>
                                        </label>
                                    </div>
                                    @error('audienceActiveState') <span class="mt-1 block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                                </div>

                                <div>
                                    <span class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.audience_lifetime') }}</span>
                                    <div class="mt-2 flex flex-wrap gap-3 text-sm text-text">
                                        <label class="flex items-center gap-2">
                                            <input type="radio" value="any" wire:model="audienceLifetime" class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary/40">
                                            <span>{{ __('notices.admin.fields.audience_lifetime_any') }}</span>
                                        </label>
                                        <label class="flex items-center gap-2">
                                            <input type="radio" value="lifetime" wire:model="audienceLifetime" class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary/40">
                                            <span>{{ __('notices.admin.fields.audience_lifetime_only') }}</span>
                                        </label>
                                        <label class="flex items-center gap-2">
                                            <input type="radio" value="non_lifetime" wire:model="audienceLifetime" class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary/40">
                                            <span>{{ __('notices.admin.fields.audience_non_lifetime_only') }}</span>
                                        </label>
                                    </div>
                                    @error('audienceLifetime') <span class="mt-1 block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                                </div>

                                <div>
                                    <span class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.audience_locales') }}</span>
                                    <div class="mt-2 flex flex-wrap gap-2 text-sm text-text">
                                        @foreach ($availableLocales as $locale)
                                            <label class="inline-flex items-center gap-2 bg-surface-2 px-3 py-1 text-xs text-text">
                                                <input type="checkbox" value="{{ $locale }}" wire:model="audienceLocales" class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary/40">
                                                <span>{{ __('notices.admin.fields.locale_options.' . $locale) }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    @error('audienceLocales') <span class="mt-1 block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                                    @error('audienceLocales.*') <span class="mt-1 block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.audience_expiring_window') }}</label>
                                    <x-admin.select wire:model="audienceExpiringWindow" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                        <option value="">{{ __('notices.admin.fields.audience_expiring_any') }}</option>
                                        @foreach ($availableExpiryWindows as $window)
                                            <option value="{{ $window }}">{{ __('notices.admin.fields.audience_expiring_option', ['days' => $window]) }}</option>
                                        @endforeach
                                    </x-admin.select>
                                    @error('audienceExpiringWindow') <span class="mt-1 block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                                </div>

                                <div class="flex items-center justify-between border border-border bg-white px-3 py-2">
                                    <div>
                                        <span class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.audience_missing_documents') }}</span>
                                        <p class="text-[11px] text-text-muted">{{ __('notices.admin.fields.audience_missing_documents_hint') }}</p>
                                    </div>
                                    <label class="inline-flex items-center gap-2">
                                        <input type="checkbox" wire:model="audienceMissingDocuments" class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary/40">
                                        <span class="text-sm text-text">{{ __('notices.admin.fields.audience_missing_documents_label') }}</span>
                                    </label>
                                </div>

                                <div class="flex items-center justify-between border border-border bg-white px-3 py-2">
                                    <div>
                                        <span class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.audience_include_admins') }}</span>
                                        <p class="text-[11px] text-text-muted">{{ __('notices.admin.fields.audience_include_admins_hint') }}</p>
                                    </div>
                                    <label class="inline-flex items-center gap-2">
                                        <input type="checkbox" wire:model="includeAdmins" class="h-4 w-4 border border-border text-brand-primary focus:ring-brand-primary/40">
                                        <span class="text-sm text-text">{{ __('notices.admin.fields.audience_include_admins_label') }}</span>
                                    </label>
                                </div>

                                <div class="space-y-2">
                                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.audience_user_search') }}</label>
                                    <input type="search" wire:model.live.debounce.300ms="userSearch" placeholder="{{ __('notices.admin.fields.audience_user_search_placeholder') }}" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    @if ($userSearch !== '' && empty($userSearchResults))
                                        <p class="text-[11px] text-text-muted">{{ __('notices.admin.fields.audience_user_search_empty') }}</p>
                                    @endif
                                    @if (! empty($userSearchResults))
                                        <ul class="divide-y divide-border border border-border bg-white text-sm">
                                            @foreach ($userSearchResults as $result)
                                                <li class="flex items-center justify-between px-3 py-2">
                                                    <div>
                                                        <p class="font-semibold text-text">{{ $result['name'] }}</p>
                                                        <p class="text-xs text-text-muted">
                                                            {{ $result['email'] ?? __('notices.admin.fields.user_email_missing') }}
                                                            @if(! empty($result['member_code']))
                                                                • {{ __('notices.admin.fields.member_code_label', ['code' => $result['member_code']]) }}
                                                            @endif
                                                        </p>
                                                    </div>
                                                    <button type="button" wire:click="addAudienceUser({{ $result['id'] }})" class="btn text-xs font-semibold text-brand-primary">{{ __('notices.admin.fields.audience_user_add') }}</button>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>

                                @if (! empty($selectedUsers))
                                    <div>
                                        <span class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.audience_users') }}</span>
                                        <div class="mt-2 flex flex-wrap gap-2">
                                            @foreach ($selectedUsers as $user)
                                                <span class="inline-flex items-center gap-2 bg-brand-primary/10 px-3 py-1 text-xs text-brand-primary">
                                                    <span>{{ $user['name'] }}</span>
                                                    <button type="button" wire:confirm="Are you sure you want to remove this user?" wire:click="removeAudienceUser({{ $user['id'] }})" class="text-[11px] font-semibold uppercase tracking-wide">{{ __('notices.admin.fields.audience_user_remove') }}</button>
                                                </span>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif

                                @error('audienceUserIds') <span class="block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                                @error('audienceUserIds.*') <span class="block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                            </div>
                        @endif
                    </div>
                </div>

                <div class="space-y-4 border border-border bg-surface p-4">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-semibold text-text">{{ __('notices.admin.attachments.heading') }}</h2>
                        <button type="button" wire:click="addAttachment" class="text-xs font-semibold text-brand-primary hover:underline">
                            {{ __('notices.admin.attachments.add') }}
                        </button>
                    </div>

                    @forelse ($attachments as $index => $attachment)
                        <div class=" border border-border bg-white p-3">
                            <div class="flex items-start justify-between gap-3">
                                <div class="space-y-3 flex-1 min-w-0">
                                    <div>
                                        <label class="block text-[11px] font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.attachment_caption_en') }}</label>
                                        <input type="text" wire:model.defer="attachments.{{ $index }}.caption_en" class="mt-1 w-full border border-border px-3 py-2 text-xs focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.attachment_caption_ne') }}</label>
                                        <input type="text" wire:model.defer="attachments.{{ $index }}.caption_ne" class="mt-1 w-full border border-border px-3 py-2 text-xs focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-semibold uppercase tracking-wide text-text-muted">{{ __('notices.admin.fields.attachment_file') }}</label>
                                        <input type="file" wire:model="attachments.{{ $index }}.upload" class="w-full max-w-full text-xs text-text">
                                    </div>
                                    @if ($attachment['preview_url'])
                                        <div class=" border border-border bg-surface/60 p-2 text-xs text-text-muted">
                                            <a href="{{ $attachment['preview_url'] }}" target="_blank" rel="noopener" class="text-brand-primary hover:underline">
                                                {{ __('notices.admin.attachments.preview') }}
                                            </a>
                                        </div>
                                    @endif
                                </div>
                                <button type="button" wire:confirm="Are you sure you want to remove this attachment?" wire:click="removeAttachment({{ $index }})" class="flex-shrink-0 text-xs font-semibold text-status-danger hover:underline">
                                    {{ __('notices.admin.attachments.remove') }}
                                </button>
                            </div>
                            @error('attachments.'.$index.'.caption_en') <span class="mt-1 block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                            @error('attachments.'.$index.'.caption_ne') <span class="mt-1 block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                            @error('attachments.'.$index.'.upload') <span class="mt-1 block text-[11px] text-status-danger">{{ $message }}</span> @enderror
                        </div>
                    @empty
                        <p class=" border border-dashed border-border bg-white p-4 text-xs text-text-muted">
                            {{ __('notices.admin.attachments.empty') }}
                        </p>
                    @endforelse
                </div>
            </div>
        </div>
    </section>
</form>
