<div class="space-y-6">
    <div class="border border-border bg-white p-6 shadow-sm">
        {{-- Search & Filters --}}
        <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-3">
                <input id="chat-search" type="search" wire:model.live.debounce.300ms="search"
                    placeholder="{{ __('chat.fields.search_members') }}"
                    class="w-56 border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-brand-primary/40">

                <x-admin.select id="chat-type" wire:model.live="typeFilter"
                    class="border border-border px-3 py-2 text-sm">
                    <option value="all">{{ __('chat.filters.all') }}</option>
                    <option value="dm">{{ __('chat.filters.dm') }}</option>
                    <option value="group">{{ __('chat.filters.group') }}</option>
                </x-admin.select>
            </div>

            @if ($groupsEnabled)
                <button type="button" wire:click="openCreateModal"
                    class="inline-flex items-center gap-1.5 bg-brand-primary px-3 py-2 text-sm font-semibold text-white hover:opacity-90"
                    data-testid="create-group-button">
                    <i class="ph ph-plus" aria-hidden="true"></i>
                    {{ __('chat.create_group.button') }}
                </button>
            @endif
        </div>

        {{-- Table --}}
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-2 text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('chat.types.dm') }} / {{ __('chat.types.group') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('chat.labels.participants') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('chat.labels.last_message') }}</th>
                        <th class="px-4 py-3 text-right"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border bg-white">
                    @forelse ($chats as $chat)
                        <tr class="hover:bg-surface/50">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium
                                        {{ $chat->type === 'group' ? 'bg-brand-primary/10 text-brand-primary' : 'bg-surface text-text-muted' }}">
                                        {{ __('chat.types.' . $chat->type) }}
                                    </span>
                                    @if ($chat->name)
                                        <span class="font-semibold text-text">{{ $chat->name }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3 text-text-muted">
                                @foreach ($chat->activeParticipants->take(3) as $participant)
                                    <span class="text-xs">
                                        {{ $participant->participant_type === 'user' ? $participant->user?->name : $participant->adminUser?->name }}{{ ! $loop->last ? ',' : '' }}
                                    </span>
                                @endforeach
                                @if ($chat->activeParticipants->count() > 3)
                                    <span class="text-xs text-text-muted">+{{ $chat->activeParticipants->count() - 3 }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-text-muted">
                                @if ($chat->latestMessage)
                                    <span class="line-clamp-1">{{ \Illuminate\Support\Str::limit($chat->latestMessage->body, 60) }}</span>
                                    <span class="block text-xs text-text-muted/70">{{ optional($chat->last_message_at)->diffForHumans() }}</span>
                                @else
                                    <span class="italic">{{ __('chat.labels.no_messages') }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('admin.chats.show', $chat) }}"
                                    class="text-sm font-semibold text-brand-primary hover:underline">
                                    {{ __('chat.actions.view') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-12 text-center text-sm text-text-muted">
                                {{ __('chat.labels.no_chats') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        <div class="mt-4">
            {{ $chats->links() }}
        </div>
    </div>

    {{-- Create-group modal --}}
    @if ($groupsEnabled && $showCreateModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
            role="dialog" aria-modal="true" aria-labelledby="create-group-title"
            wire:keydown.escape="closeCreateModal">
            <div class="flex max-h-[90vh] w-full max-w-2xl flex-col border border-border bg-white shadow-lg">
                {{-- Header --}}
                <div class="flex items-center justify-between border-b border-border px-5 py-3">
                    <h3 id="create-group-title" class="text-sm font-semibold text-text">
                        {{ __('chat.create_group.title') }}
                    </h3>
                    <button type="button" wire:click="closeCreateModal"
                        class="text-text-muted hover:text-text" aria-label="{{ __('chat.create_group.cancel') }}">
                        <i class="ph ph-x text-lg" aria-hidden="true"></i>
                    </button>
                </div>

                <form wire:submit.prevent="createGroup" class="flex min-h-0 flex-1 flex-col">
                    <div class="min-h-0 flex-1 space-y-4 overflow-y-auto px-5 py-4">
                        {{-- Group name --}}
                        <div>
                            <label for="group-name" class="block text-sm font-medium text-text">
                                {{ __('chat.fields.group_name') }} <span class="text-status-danger">*</span>
                            </label>
                            <input id="group-name" type="text" wire:model.defer="groupName" maxlength="255"
                                class="mt-1 w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            @error('groupName') <p class="mt-1 text-sm text-status-danger">{{ $message }}</p> @enderror
                        </div>

                        {{-- Description --}}
                        <div>
                            <label for="group-description" class="block text-sm font-medium text-text">
                                {{ __('chat.fields.group_description') }}
                            </label>
                            <textarea id="group-description" wire:model.defer="groupDescription" rows="2" maxlength="1000"
                                class="mt-1 w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                            @error('groupDescription') <p class="mt-1 text-sm text-status-danger">{{ $message }}</p> @enderror
                        </div>

                        {{-- Participant picker --}}
                        <div class="border-t border-border pt-4">
                            <div class="flex items-center justify-between">
                                <label class="block text-sm font-medium text-text">
                                    {{ __('chat.create_group.participants') }} <span class="text-status-danger">*</span>
                                </label>
                                <span class="text-xs font-medium text-brand-primary" data-testid="selected-count">
                                    {{ __('chat.create_group.selected_count', ['count' => count($selectedParticipantIds)]) }}
                                </span>
                            </div>

                            {{-- Member filters --}}
                            <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                                <input type="search" wire:model.live.debounce.300ms="memberSearch"
                                    placeholder="{{ __('chat.create_group.search_placeholder') }}"
                                    class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 sm:col-span-2">

                                <x-admin.select wire:model.live="filterStatus">
                                    <option value="">{{ __('chat.create_group.status_all') }}</option>
                                    <option value="active">{{ __('chat.create_group.status_active') }}</option>
                                    <option value="inactive">{{ __('chat.create_group.status_inactive') }}</option>
                                    <option value="suspended">{{ __('chat.create_group.status_suspended') }}</option>
                                </x-admin.select>

                                <x-admin.select wire:model.live="filterMembershipType">
                                    <option value="">{{ __('chat.create_group.membership_type_all') }}</option>
                                    @foreach ($membershipTypes as $type)
                                        <option value="{{ $type->id }}">{{ app()->getLocale() === 'ne' ? ($type->name_ne ?: $type->name_en) : $type->name_en }}</option>
                                    @endforeach
                                </x-admin.select>

                                <x-admin.select wire:model.live="filterProvince">
                                    <option value="">{{ __('chat.create_group.province_all') }}</option>
                                    @foreach ($provinces as $province)
                                        <option value="{{ $province->id }}">{{ app()->getLocale() === 'ne' ? ($province->name_ne ?: $province->name_en) : $province->name_en }}</option>
                                    @endforeach
                                </x-admin.select>

                                <x-admin.select wire:model.live="filterDistrict">
                                    <option value="">{{ __('chat.create_group.district_all') }}</option>
                                    @foreach ($districts as $district)
                                        <option value="{{ $district->id }}">{{ app()->getLocale() === 'ne' ? ($district->name_ne ?: $district->name_en) : $district->name_en }}</option>
                                    @endforeach
                                </x-admin.select>
                            </div>

                            @error('selectedParticipantIds') <p class="mt-2 text-sm text-status-danger">{{ $message }}</p> @enderror

                            {{-- Member checkbox list --}}
                            <div class="mt-2 max-h-64 overflow-y-auto border border-border">
                                @forelse ($candidateMembers as $member)
                                    <label class="flex cursor-pointer items-center gap-3 border-b border-border px-3 py-2 last:border-b-0 hover:bg-surface"
                                        data-testid="member-option-{{ $member->user_id }}">
                                        <input type="checkbox" value="{{ $member->user_id }}"
                                            wire:click="toggleParticipant({{ $member->user_id }})"
                                            @checked(in_array($member->user_id, $selectedParticipantIds, true))
                                            class="size-4 border-border text-brand-primary focus:ring-brand-primary/40">
                                        <span class="min-w-0 flex-1">
                                            <span class="block truncate text-sm font-medium text-text">{{ $member->user?->name }}</span>
                                            <span class="block truncate text-xs text-text-muted">
                                                {{ $member->member_code ?: $member->user?->email }}
                                                @unless ($member->is_active)
                                                    <span class="ml-1 text-status-danger">· {{ __('chat.create_group.status_inactive') }}</span>
                                                @endunless
                                            </span>
                                        </span>
                                    </label>
                                @empty
                                    <div class="px-3 py-6 text-center text-sm text-text-muted">
                                        {{ __('chat.create_group.no_members') }}
                                    </div>
                                @endforelse
                            </div>
                        </div>
                    </div>

                    {{-- Footer --}}
                    <div class="flex justify-end gap-2 border-t border-border px-5 py-3">
                        <button type="button" wire:click="closeCreateModal"
                            class="border border-border bg-surface px-3 py-1.5 text-sm text-text hover:bg-surface-2">
                            {{ __('chat.create_group.cancel') }}
                        </button>
                        <button type="submit"
                            class="bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white hover:opacity-90"
                            data-testid="submit-create-group">
                            {{ __('chat.create_group.submit') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
