<div class="space-y-4">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.header
            :title="__('remittance.providers')"
            :eyebrow="__('remittance.hub_title')"
            :eyebrow-href="route('admin.remittance.index')" />

        <div class="am-caption">{{ trans_choice(':count provider|:count providers', $entries->total(), ['count' => $entries->total()]) }}</div>

        @if ($entries->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($entries as $mEntry)
                    @php
                        $mTitle = $mEntry->displayTitle();
                        $mStatusVariant = $mEntry->is_active ? 'success' : 'muted';
                        $mStatusLabel = $mEntry->is_active ? __('remittance.yes') : __('remittance.no');
                        $mLogo = $mEntry->custom_fields['logo'] ?? null;
                        $mLogoUrl = (is_string($mLogo) && $mLogo !== '') ? \Illuminate\Support\Facades\Storage::disk('public')->url($mLogo) : null;
                    @endphp
                    @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'remittance.manage'))
                        <x-admin.mobile.list-row
                            :href="route('admin.remittance.entries.edit', $mEntry->id)"
                            :title="$mTitle"
                            :avatar-url="$mLogoUrl"
                            :avatar-contain="true"
                            :status="$mStatusVariant"
                            :status-label="$mStatusLabel" />
                    @else
                        <x-admin.mobile.list-row
                            :title="$mTitle"
                            :avatar-url="$mLogoUrl"
                            :avatar-contain="true"
                            :status="$mStatusVariant"
                            :status-label="$mStatusLabel"
                            :chevron="false" />
                    @endif
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-list text-3xl"></i>
                    <p class="text-sm">{{ __('remittance.no_providers') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'remittance.manage'))
        <x-admin.mobile.fab :href="route('admin.remittance.entries.create')" icon="plus" :label="__('remittance.add_provider')" class="md:hidden" />
    @endif

    {{-- DESKTOP (md+): header + table --}}

    {{-- Back to hub --}}
    <a href="{{ route('admin.remittance.index') }}"
       class="hidden md:inline-flex items-center gap-1 text-sm text-text-muted hover:text-brand-primary">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M11 17l-5-5m0 0l5-5m-5 5h12"/>
        </svg>
        {{ __('remittance.back_to_remittance') }}
    </a>

    {{-- Header --}}
    <div class="hidden md:flex items-center justify-between">
        <h1 class="text-xl font-semibold text-text">{{ __('remittance.providers') }}</h1>
        @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'remittance.manage'))
            <a href="{{ route('admin.remittance.entries.create') }}"
               class="bg-brand-primary px-4 py-1.5 text-sm text-white hover:bg-brand-primary/90">
                + {{ __('remittance.add_provider') }}
            </a>
        @endif
    </div>

    {{-- Table --}}
    <div class="hidden md:block border border-border bg-surface">
        <table class="w-full text-sm text-text">
            <thead class="border-b border-border">
                <tr class="text-left">
                    <th class="px-6 py-2">{{ __('remittance.col_name') }}</th>
                    <th class="px-3 py-2">{{ __('remittance.col_status') }}</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($entries as $entry)
                    @php $cf = $entry->custom_fields ?? []; @endphp
                    <tr class="border-b border-border">
                        <td class="px-6 py-2">
                            <span class="inline-flex items-center gap-2">
                                @if (! empty($cf['logo']))
                                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($cf['logo']) }}"
                                         alt="{{ $entry->displayTitle() }}"
                                         class="h-8 w-8 shrink-0 rounded border border-border bg-white object-contain" />
                                @elseif (! empty($cf['badge_color']) && ! empty($cf['badge_short_name']))
                                    <span class="inline-flex items-center rounded px-2 py-0.5 text-xs font-semibold text-white"
                                          style="background-color: {{ $cf['badge_color'] }};">{{ $cf['badge_short_name'] }}</span>
                                @endif
                                {{ $entry->displayTitle() }}
                            </span>
                            @if ($entry->is_example)
                                <span class="ml-1 border border-border px-1 py-0.5 text-xs text-text-muted">[{{ __('remittance.example') }}]</span>
                            @endif
                        </td>
                        <td class="px-3 py-2">
                            {{ $entry->is_active ? __('remittance.yes') : __('remittance.no') }}
                        </td>
                        <td class="px-3 py-2">
                            <div class="flex items-center gap-3">
                                @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'remittance.manage'))
                                    <a href="{{ route('admin.remittance.entries.edit', $entry->id) }}"
                                       class="text-xs text-text-muted hover:text-text">{{ __('remittance.edit') }}</a>
                                    <button wire:click="delete({{ $entry->id }})"
                                            wire:confirm="{{ __('remittance.confirm_delete_provider') }}"
                                            class="text-xs text-status-danger">{{ __('remittance.delete') }}</button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="px-6 py-8 text-center text-text-muted">
                            {{ __('remittance.no_providers') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($entries->hasPages())
        <div class="border-t border-border px-6 py-3">
            {{ $entries->links() }}
        </div>
    @endif
</div>
