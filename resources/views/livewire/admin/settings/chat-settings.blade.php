<div class="space-y-6">
    <form wire:submit.prevent="save" class="space-y-6">
        {{-- Chat Types --}}
        <section class="border border-border bg-white p-6 shadow-sm space-y-1">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted mb-4">
                {{ __('chat.settings.heading') }}
            </h3>

            @foreach ([
                ['field' => 'memberToMember', 'label' => 'chat.settings.member_to_member'],
                ['field' => 'adminToMember', 'label' => 'chat.settings.admin_to_member'],
                ['field' => 'adminToAdmin', 'label' => 'chat.settings.admin_to_admin'],
                ['field' => 'groups', 'label' => 'chat.settings.groups'],
                ['field' => 'allowAttachments', 'label' => 'chat.settings.allow_attachments'],
            ] as $toggle)
                <label class="flex items-center gap-4 rounded-lg border border-border px-5 py-4 transition hover:border-brand-primary/40 hover:bg-surface/50 cursor-pointer">
                    <input type="checkbox"
                        wire:model="{{ $toggle['field'] }}"
                        class="h-5 w-5 rounded border-border text-brand-primary focus:ring-brand-primary/40">
                    <span class="text-sm font-semibold text-text">{{ __($toggle['label']) }}</span>
                </label>
            @endforeach
        </section>

        {{-- Limits --}}
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted mb-4">
                {{ __('chat.settings.limits_heading') }}
            </h3>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <label for="maxGroupMembers" class="block text-sm font-semibold text-text mb-1">
                        {{ __('chat.settings.max_group_members') }}
                    </label>
                    <input type="number" id="maxGroupMembers" wire:model="maxGroupMembers"
                        min="2" max="500"
                        class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-brand-primary/40">
                    @error('maxGroupMembers')
                        <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="messageMaxLength" class="block text-sm font-semibold text-text mb-1">
                        {{ __('chat.settings.message_max_length') }}
                    </label>
                    <input type="number" id="messageMaxLength" wire:model="messageMaxLength"
                        min="100" max="10000"
                        class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:ring-brand-primary/40">
                    @error('messageMaxLength')
                        <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </section>

        <div class="flex justify-end">
            <button type="submit"
                class="inline-flex items-center gap-2 bg-brand-primary px-6 py-2.5 text-sm font-medium text-white transition hover:bg-brand-primary-hover focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="save">{{ __('chat.settings.save') }}</span>
                <span wire:loading wire:target="save">{{ __('common.saving') }}...</span>
            </button>
        </div>
    </form>
</div>
