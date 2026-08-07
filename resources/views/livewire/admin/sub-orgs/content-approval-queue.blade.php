<div class="space-y-4">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.header
            :title="__('suborgs.approvals_title')"
            :eyebrow="__('suborgs.title')"
            :eyebrow-href="route('admin.sub-orgs.index')" />

        @if ($items->isNotEmpty())
            <div class="space-y-2">
                @foreach ($items as $item)
                    <div class="space-y-2 rounded-2xl bg-white p-3.5 shadow-sm" wire:key="mobile-approval-{{ $item['module'] }}-{{ $item['id'] }}">
                        <div class="text-xs uppercase tracking-wide text-text-muted">{{ __('suborgs.module_labels.'.$item['module']) }}</div>
                        <div class="font-medium text-text">{{ $item['title'] }}</div>
                        <div class="text-xs text-text-muted">{{ $item['sub_org_name'] }}</div>
                        <div class="flex items-center gap-3">
                            <button wire:click="approve('{{ $item['module'] }}', {{ $item['id'] }})"
                                    class="text-xs text-status-success">{{ __('suborgs.approve') }}</button>
                            <button wire:click="reject('{{ $item['module'] }}', {{ $item['id'] }})"
                                    wire:confirm="{{ __('suborgs.reject') }}?"
                                    class="text-xs text-status-danger">{{ __('suborgs.reject') }}</button>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-check-circle text-3xl"></i>
                    <p class="text-sm">{{ __('suborgs.no_pending_approvals') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): header + table --}}
    <div class="hidden md:flex items-center justify-between">
        <h1 class="text-xl font-semibold text-text">{{ __('suborgs.approvals_title') }}</h1>
        <a href="{{ route('admin.sub-orgs.index') }}"
           class="border border-border px-4 py-1.5 text-sm text-text-muted hover:text-text">
            {{ __('suborgs.back_to_list') }}
        </a>
    </div>

    <p class="hidden md:block text-sm text-text-muted">{{ __('suborgs.approvals_help') }}</p>

    <div class="hidden md:block overflow-x-auto border border-border bg-surface">
        <table class="w-full min-w-[640px] text-sm text-text">
            <thead class="border-b border-border">
                <tr class="text-left">
                    <th class="px-6 py-2">{{ __('suborgs.col_module') }}</th>
                    <th class="px-3 py-2">{{ __('suborgs.col_title') }}</th>
                    <th class="px-3 py-2">{{ __('suborgs.col_suborg') }}</th>
                    <th class="px-3 py-2">{{ __('suborgs.col_submitted') }}</th>
                    <th class="px-3 py-2"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($items as $item)
                    <tr class="border-b border-border" wire:key="approval-{{ $item['module'] }}-{{ $item['id'] }}">
                        <td class="px-6 py-2">{{ __('suborgs.module_labels.'.$item['module']) }}</td>
                        <td class="px-3 py-2">{{ $item['title'] }}</td>
                        <td class="px-3 py-2 text-text-muted">{{ $item['sub_org_name'] }}</td>
                        <td class="px-3 py-2 text-text-muted">{{ $item['created_at']?->diffForHumans() }}</td>
                        <td class="px-3 py-2">
                            <div class="flex items-center gap-3">
                                <button wire:click="approve('{{ $item['module'] }}', {{ $item['id'] }})"
                                        class="text-xs text-status-success">{{ __('suborgs.approve') }}</button>
                                <button wire:click="reject('{{ $item['module'] }}', {{ $item['id'] }})"
                                        wire:confirm="{{ __('suborgs.reject') }}?"
                                        class="text-xs text-status-danger">{{ __('suborgs.reject') }}</button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-6 py-8 text-center text-text-muted">
                            {{ __('suborgs.no_pending_approvals') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
