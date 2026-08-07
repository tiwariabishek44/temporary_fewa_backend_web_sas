<div class="space-y-4">
    {{-- MOBILE (md:hidden): house style --}}
    <x-admin.mobile.header
        :title="__('suborgs.sharing_title')"
        :eyebrow="__('suborgs.title')"
        :eyebrow-href="route('admin.sub-orgs.index')" />

    {{-- Page header --}}
    <div class="hidden md:flex items-center justify-between">
        <h1 class="text-xl font-semibold text-text">{{ __('suborgs.sharing_title') }}</h1>
        <a href="{{ route('admin.sub-orgs.index') }}"
           class="border border-border px-4 py-1.5 text-sm text-text-muted hover:text-text">
            {{ __('suborgs.back_to_list') }}
        </a>
    </div>

    <p class="text-sm text-text-muted">{{ __('suborgs.sharing_help') }}</p>

    <div class="overflow-x-auto border border-border bg-surface">
        <table class="w-full min-w-[640px] text-sm text-text">
            <thead class="border-b border-border">
                <tr class="text-left">
                    <th class="px-6 py-2">{{ __('suborgs.col_module') }}</th>
                    @foreach (\App\Models\SubOrgSharingPolicy::DIRECTIONS as $direction)
                        <th class="px-3 py-2">{{ __('suborgs.direction_labels.'.$direction) }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($this->modules() as $module)
                    <tr class="border-b border-border" wire:key="sharing-row-{{ $module }}">
                        <td class="px-6 py-2 font-medium">{{ __('suborgs.module_labels.'.$module) }}</td>
                        @foreach (\App\Models\SubOrgSharingPolicy::DIRECTIONS as $direction)
                            <td class="px-3 py-2">
                                <x-admin.select
                                    wire:change="updateMode('{{ $module }}', '{{ $direction }}', $event.target.value)"
                                    class="border border-border bg-surface px-2 py-1 text-xs text-text">
                                    @foreach (\App\Models\SubOrgSharingPolicy::MODES as $mode)
                                        <option value="{{ $mode }}" @selected($modes[$module][$direction] === $mode)>
                                            {{ __('suborgs.mode_labels.'.$mode) }}
                                        </option>
                                    @endforeach
                                </x-admin.select>
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
