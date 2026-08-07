<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.header :title="__('Contact Messages')" :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('cms.contact_messages.search_placeholder')" class="mt-3 mb-3" />

        <div class="am-caption">{{ trans_choice(':count message|:count messages', $messages->total(), ['count' => $messages->total()]) }}</div>

        @if ($messages->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($messages as $message)
                    <x-admin.mobile.list-row
                        :title="$message->name"
                        :subtitle="$message->email"
                        :chevron="false">
                        <span class="am-row__sub shrink-0 text-right text-[11px]">{{ optional($message->submitted_at)->format('Y-m-d') }}</span>
                    </x-admin.mobile.list-row>
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-envelope text-3xl"></i>
                    <p class="text-sm">{{ __('cms.contact_messages.empty') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    <div class="hidden md:block border border-border bg-white shadow-sm">
        {{-- Header: Title --}}
        <div class="flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div class="flex items-center gap-4">
                <span class="inline-flex items-center px-1 py-1.5 text-sm font-semibold border-b-2 border-brand-primary text-brand-primary">
                    {{ __('Contact Messages') }}
                </span>
            </div>
            <div class="flex items-center gap-2">
                <span class="invisible inline-flex items-center px-3 py-1.5 text-sm">&nbsp;</span>
            </div>
        </div>

        <div class="border-t border-border"></div>

        {{-- Search --}}
        <div class="admin-toolbar flex flex-wrap items-center justify-end gap-3 px-3 py-2">
            <input type="search" wire:model.live.debounce.300ms="search"
                placeholder="{{ __('cms.contact_messages.search_placeholder') }}"
                class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-64">
        </div>

        <div class="border-t border-border"></div>

        {{-- Table --}}
        <div class="relative overflow-x-auto">
            <div wire:loading.flex wire:target="search,gotoPage,nextPage,previousPage" class="absolute inset-0 z-10 items-center justify-center bg-white/60">
                <svg class="h-5 w-5 animate-spin text-brand-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                </svg>
            </div>
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('cms.contact_messages.columns.name') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('cms.contact_messages.columns.email') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('cms.contact_messages.columns.message') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('cms.contact_messages.columns.submitted_at') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($messages as $message)
                        <tr class="hover:bg-surface-alt/50">
                            <td data-label="{{ __('cms.contact_messages.columns.name') }}" class="px-4 py-3 align-top font-medium text-text">{{ $message->name }}</td>
                            <td data-label="{{ __('cms.contact_messages.columns.email') }}" class="px-4 py-3 align-top text-text">
                                <a href="mailto:{{ $message->email }}" class="text-brand-primary hover:underline">{{ $message->email }}</a>
                            </td>
                            <td data-label="{{ __('cms.contact_messages.columns.message') }}" class="px-4 py-3 align-top text-text-muted">
                                {{ \Illuminate\Support\Str::limit($message->message, 120) }}
                            </td>
                            <td data-label="{{ __('cms.contact_messages.columns.submitted_at') }}" class="px-4 py-3 align-top text-right text-text-muted">{{ optional($message->submitted_at)->format('Y-m-d H:i') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">
                                <x-admin.empty-state icon="ph-envelope" title="{{ __('cms.contact_messages.empty') }}" description="{{ __('No messages have been submitted yet.') }}" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-border">
            <x-pagination.summary :paginator="$messages" class="px-4 py-3" />
        </div>
    </div>
</div>
