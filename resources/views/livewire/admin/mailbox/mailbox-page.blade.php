<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style header + segmented tabs --}}
    <x-admin.mobile.header :title="__('mailbox.page_title')"
        :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')">
        <div class="-mx-1 overflow-x-auto px-1 pb-1">
            <div class="am-seg w-max">
                @foreach ([
                    'inbox' => __('mailbox.tabs.inbox'),
                    'sent' => __('mailbox.tabs.sent'),
                    'drafts' => __('mailbox.tabs.drafts'),
                    'contacts' => __('mailbox.tabs.contacts'),
                    'settings' => __('mailbox.tabs.settings'),
                ] as $mKey => $mLabel)
                    <button type="button" wire:click="switchTab('{{ $mKey }}')"
                        @if (!$hasMailAccount && $mKey !== 'settings') disabled @endif
                        @class([
                            'am-seg__btn flex-none whitespace-nowrap px-3',
                            'am-seg__btn--active' => $tab === $mKey,
                            'opacity-50' => !$hasMailAccount && $mKey !== 'settings',
                        ])>{{ $mLabel }}</button>
                @endforeach
            </div>
        </div>
    </x-admin.mobile.header>

    @if ($hasMailAccount)
        <x-admin.mobile.fab :href="route('admin.mailbox.compose')" icon="pencil-simple" :label="__('mailbox.composer.compose')" class="md:hidden" />
    @endif

    {{-- Header --}}
    <div class="hidden md:flex items-center justify-between">
        <h1 class="text-xl font-bold text-text">{{ __('mailbox.page_title') }}</h1>
        @if ($hasMailAccount)
            <a href="{{ route('admin.mailbox.compose') }}"
                class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary-hover">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                    <path d="M5.433 13.917l1.262-3.155A4 4 0 017.58 9.42l6.92-6.918a2.121 2.121 0 013 3l-6.92 6.918c-.383.383-.84.685-1.343.886l-3.154 1.262a.5.5 0 01-.65-.65z" />
                    <path d="M3.5 5.75c0-.69.56-1.25 1.25-1.25H10A.75.75 0 0010 3H4.75A2.75 2.75 0 002 5.75v9.5A2.75 2.75 0 004.75 18h9.5A2.75 2.75 0 0017 15.25V10a.75.75 0 00-1.5 0v5.25c0 .69-.56 1.25-1.25 1.25h-9.5c-.69 0-1.25-.56-1.25-1.25v-9.5z" />
                </svg>
                {{ __('mailbox.composer.compose') }}
            </a>
        @endif
    </div>

    {{-- Tabs --}}
    <nav class="hidden md:block border-b border-border">
        <div class="admin-tabs flex flex-wrap gap-0 -mb-px">
            @foreach ([
                'inbox' => __('mailbox.tabs.inbox'),
                'sent' => __('mailbox.tabs.sent'),
                'drafts' => __('mailbox.tabs.drafts'),
                'contacts' => __('mailbox.tabs.contacts'),
                'settings' => __('mailbox.tabs.settings'),
            ] as $key => $label)
                <button type="button"
                    wire:click="switchTab('{{ $key }}')"
                    @if (!$hasMailAccount && $key !== 'settings') disabled @endif
                    class="px-5 py-3 text-sm font-medium border-b-2 transition-colors
                        {{ $tab === $key
                            ? 'border-brand-primary text-brand-primary'
                            : 'border-transparent text-text-muted hover:border-border' }}
                        {{ !$hasMailAccount && $key !== 'settings' ? 'opacity-50 cursor-not-allowed' : '' }}">
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </nav>

    {{-- Setup notice --}}
    @if (!$hasMailAccount)
        <div class="rounded-lg border border-brand-primary/30 bg-brand-primary/10 p-4">
            <div class="flex items-start gap-3">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="mt-0.5 h-5 w-5 flex-shrink-0 text-brand-primary">
                    <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a.75.75 0 000 1.5h.253a.25.25 0 01.244.304l-.459 2.066A1.75 1.75 0 0010.747 15H11a.75.75 0 000-1.5h-.253a.25.25 0 01-.244-.304l.459-2.066A1.75 1.75 0 009.253 9H9z" clip-rule="evenodd" />
                </svg>
                <p class="text-sm text-text">{{ __('mailbox.settings.setup_required') }}</p>
            </div>
        </div>
    @endif

    {{-- Tab content --}}
    <div>
        @if ($tab === 'inbox')
            @livewire('admin.mailbox.mailbox-inbox', ['direction' => 'received'], key('mailbox-inbox'))
        @elseif ($tab === 'sent')
            @livewire('admin.mailbox.mailbox-inbox', ['direction' => 'sent'], key('mailbox-sent'))
        @elseif ($tab === 'drafts')
            @livewire('admin.mailbox.mailbox-inbox', ['direction' => 'draft'], key('mailbox-drafts'))
        @elseif ($tab === 'contacts')
            @livewire('admin.mailbox.mailbox-contacts', key('mailbox-contacts'))
        @elseif ($tab === 'settings')
            @livewire('admin.mailbox.mailbox-settings', key('mailbox-settings'))
        @endif
    </div>
</div>
