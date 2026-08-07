@php
    $settingsTabs = [
        'general'      => __('settings.page.tabs.general'),
        'theme'        => __('settings.page.tabs.theme'),
        'mail'         => __('settings.page.tabs.mail'),
        'integrations' => __('settings.page.tabs.integrations'),
        'membership'   => __('settings.page.tabs.membership'),
        'registration-fields' => __('settings.page.tabs.registration_fields'),
        'security'     => __('settings.page.tabs.security'),
        'configuration' => __('settings.page.tabs.configuration'),
        'guest-access' => __('settings.page.tabs.guest_access'),
        'location' => __('settings.page.tabs.location'),
    ]
      + (\App\Support\Settings\Settings::isModuleEnabled('chats') ? ['chat' => __('settings.page.tabs.chat')] : [])
      + (\App\Support\Settings\Settings::isModuleEnabled('business_directory') ? [
            'business-directory' => __('settings.page.tabs.business_directory'),
            'business-directory-fields' => __('settings.page.tabs.business_directory_fields'),
        ] : [])
      + ['visibility' => __('settings.page.tabs.visibility')]
      + ['date-calendar' => __('settings.date_calendar.tab')]
      + ['renewal-anchor' => __('settings.renewal_anchor.tab')]
      + ['payment' => __('settings.page.tabs.payment')];
@endphp

<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style header + scrollable segmented tabs --}}
    <x-admin.mobile.header :title="$settingsTabs[$activeTab] ?? __('settings.page.tabs.general')"
        :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')">
        <div class="-mx-1 overflow-x-auto px-1 pb-1">
            <div class="am-seg w-max">
                @foreach ($settingsTabs as $tab => $label)
                    <button type="button" wire:click="setTab('{{ $tab }}')"
                        @class(['am-seg__btn flex-none whitespace-nowrap px-3', 'am-seg__btn--active' => $activeTab === $tab])>
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </div>
    </x-admin.mobile.header>

    {{-- Tab Navigation --}}
    <nav class="hidden md:block border-b border-border">
        <div class="admin-tabs flex flex-wrap gap-0 -mb-px">
            @foreach ($settingsTabs as $tab => $label)
                <button
                    type="button"
                    wire:click="setTab('{{ $tab }}')"
                    class="px-5 py-3 text-sm font-medium border-b-2 transition-colors
                        {{ $activeTab === $tab
                            ? 'border-brand-primary text-brand-primary'
                            : 'border-transparent text-text-muted hover:border-border hover:text-text' }}"
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </nav>

    {{-- Tab Content --}}
    <div>
        @if ($activeTab === 'general')
            @livewire('admin.settings.general-settings-form', key('settings-general'))
        @elseif ($activeTab === 'theme')
            @livewire('admin.settings.theme-settings-form', key('settings-theme'))
        @elseif ($activeTab === 'mail')
            @livewire('admin.settings.mail-settings-form', key('settings-mail'))
        @elseif ($activeTab === 'integrations')
            @livewire('admin.settings.integrations-settings-form', key('settings-integrations'))
        @elseif ($activeTab === 'membership')
            @livewire('admin.settings.membership-settings', key('settings-membership'))
        @elseif ($activeTab === 'registration-fields')
            @livewire('admin.settings.registration-field-management', key('settings-registration-fields'))
        @elseif ($activeTab === 'security')
            @livewire('admin.settings.blocked-ip-table', key('settings-security'))
        @elseif ($activeTab === 'configuration')
            @livewire('admin.settings.configuration-settings', key('settings-configuration'))
        @elseif ($activeTab === 'guest-access')
            @livewire('admin.settings.guest-access-settings', key('settings-guest-access'))
        @elseif ($activeTab === 'location')
            @livewire('admin.settings.location-settings', key('settings-location'))
        @elseif ($activeTab === 'chat')
            @livewire('admin.settings.chat-settings', key('settings-chat'))
        @elseif ($activeTab === 'business-directory')
            @livewire('admin.business-directory.settings', key('settings-business-directory'))
        @elseif ($activeTab === 'business-directory-fields')
            @livewire('admin.business-directory.fields-config', key('settings-business-directory-fields'))
        @elseif ($activeTab === 'visibility')
            @livewire('admin.settings.visibility', key('settings-visibility'))
        @elseif ($activeTab === 'date-calendar')
            @livewire('admin.settings.date-calendar-settings', key('settings-date-calendar'))
        @elseif ($activeTab === 'renewal-anchor')
            @livewire('admin.settings.renewal-anchor-settings', key('settings-renewal-anchor'))
        @elseif ($activeTab === 'payment')
            @livewire('admin.settings.payment-settings-form', key('settings-payment'))
        @endif
    </div>
</div>
