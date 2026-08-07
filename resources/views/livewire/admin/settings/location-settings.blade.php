<div class="space-y-6">
    {{-- Sub-tab Navigation --}}
    <nav class="border-b border-border">
        <div class="admin-tabs flex flex-wrap gap-0 -mb-px">
            @foreach ([
                'provinces'    => __('settings.location.tabs.provinces'),
                'districts'    => __('settings.location.tabs.districts'),
                'local-levels' => __('settings.location.tabs.local_levels'),
                'areas'        => __('settings.location.tabs.areas'),
            ] as $tab => $label)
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

    {{-- ============ PROVINCES TAB ============ --}}
    @if ($activeTab === 'provinces')
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.province.add') }}</h3>
            <form wire:submit.prevent="createProvince" class="grid gap-4 md:grid-cols-3 items-end">
                <div class="space-y-1">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.name_en') }}</label>
                    <input type="text" wire:model="provinceName"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('provinceName') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.name_ne') }}</label>
                    <input type="text" wire:model="provinceNameNe"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('provinceNameNe') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <button type="submit"
                        class="inline-flex items-center gap-2 bg-brand-primary px-5 py-2 text-sm font-medium text-white transition hover:bg-brand-primary-hover focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        {{ __('settings.location.actions.add') }}
                    </button>
                </div>
            </form>
        </section>

        <section class="border border-border bg-white shadow-sm overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-surface border-b border-border">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.name_en') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.name_ne') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.districts_count') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.status') }}</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($provinces as $province)
                        <tr class="{{ ! $province->is_active ? 'opacity-50' : '' }}">
                            @if ($editingId === $province->id)
                                <td class="px-4 py-2">
                                    <input type="text" wire:model="editingNameEn" class="w-full border border-border bg-white px-2 py-1 text-sm focus:border-brand-primary focus:outline-none">
                                </td>
                                <td class="px-4 py-2">
                                    <input type="text" wire:model="editingNameNe" class="w-full border border-border bg-white px-2 py-1 text-sm focus:border-brand-primary focus:outline-none">
                                </td>
                                <td class="px-4 py-3 text-text-muted">{{ $province->districts_count }}</td>
                                <td class="px-4 py-3"></td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    <button wire:click="saveEdit" class="text-xs font-medium text-brand-primary hover:underline">{{ __('settings.location.actions.save') }}</button>
                                    <button wire:click="cancelEdit" class="text-xs font-medium text-text-muted hover:underline">{{ __('settings.location.actions.cancel') }}</button>
                                </td>
                            @else
                                <td class="px-4 py-3 font-medium text-text">{{ $province->name_en }}</td>
                                <td class="px-4 py-3 text-text-muted">{{ $province->name_ne ?? '—' }}</td>
                                <td class="px-4 py-3 text-text-muted">{{ $province->districts_count }}</td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium {{ $province->is_active ? 'bg-status-success/10 text-status-success' : 'bg-surface text-text-muted' }}">
                                        {{ $province->is_active ? __('settings.location.status.active') : __('settings.location.status.inactive') }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    <button wire:click="startEdit({{ $province->id }}, '{{ addslashes($province->name_en) }}', '{{ addslashes($province->name_ne ?? '') }}')"
                                        class="text-xs font-medium text-brand-primary hover:underline">{{ __('settings.location.actions.edit') }}</button>
                                    <button wire:click="toggleProvince({{ $province->id }})"
                                        class="text-xs font-medium text-text-muted hover:underline">
                                        {{ $province->is_active ? __('settings.location.actions.deactivate') : __('settings.location.actions.activate') }}
                                    </button>
                                    <button wire:click="deleteProvince({{ $province->id }})"
                                        wire:confirm="{{ __('settings.location.confirm_delete') }}"
                                        class="text-xs font-medium text-status-danger hover:underline">{{ __('settings.location.actions.delete') }}</button>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-sm text-text-muted">{{ __('settings.location.empty') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            @if ($provinces->hasPages())
                <div class="border-t border-border px-4 py-3">
                    {{ $provinces->links() }}
                </div>
            @endif
        </section>

    {{-- ============ DISTRICTS TAB ============ --}}
    @elseif ($activeTab === 'districts')
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.district.add') }}</h3>
            <form wire:submit.prevent="createDistrict" class="grid gap-4 md:grid-cols-4 items-end">
                <div class="space-y-1">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.province') }}</label>
                    <x-admin.select wire:model="districtProvinceId"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <option value="">{{ __('settings.location.placeholders.select_province') }}</option>
                        @foreach ($allProvinces as $p)
                            <option value="{{ $p->id }}">{{ $p->name_en }}</option>
                        @endforeach
                    </x-admin.select>
                    @error('districtProvinceId') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.name_en') }}</label>
                    <input type="text" wire:model="districtName"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('districtName') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.name_ne') }}</label>
                    <input type="text" wire:model="districtNameNe"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                </div>
                <div>
                    <button type="submit"
                        class="inline-flex items-center gap-2 bg-brand-primary px-5 py-2 text-sm font-medium text-white transition hover:bg-brand-primary-hover focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        {{ __('settings.location.actions.add') }}
                    </button>
                </div>
            </form>
        </section>

        {{-- Filter --}}
        <div class="flex items-center gap-3">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.filter_by_province') }}</label>
            <x-admin.select wire:model.live="filterProvinceId"
                class="border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="">{{ __('settings.location.all') }}</option>
                @foreach ($allProvinces as $p)
                    <option value="{{ $p->id }}">{{ $p->name_en }}</option>
                @endforeach
            </x-admin.select>
        </div>

        <section class="border border-border bg-white shadow-sm overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-surface border-b border-border">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.name_en') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.name_ne') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.province') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.status') }}</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($districts as $district)
                        <tr class="{{ ! $district->is_active ? 'opacity-50' : '' }}">
                            @if ($editingId === $district->id)
                                <td class="px-4 py-2">
                                    <input type="text" wire:model="editingNameEn" class="w-full border border-border bg-white px-2 py-1 text-sm focus:border-brand-primary focus:outline-none">
                                </td>
                                <td class="px-4 py-2">
                                    <input type="text" wire:model="editingNameNe" class="w-full border border-border bg-white px-2 py-1 text-sm focus:border-brand-primary focus:outline-none">
                                </td>
                                <td class="px-4 py-3 text-text-muted">{{ $district->province->name_en }}</td>
                                <td class="px-4 py-3"></td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    <button wire:click="saveEdit" class="text-xs font-medium text-brand-primary hover:underline">{{ __('settings.location.actions.save') }}</button>
                                    <button wire:click="cancelEdit" class="text-xs font-medium text-text-muted hover:underline">{{ __('settings.location.actions.cancel') }}</button>
                                </td>
                            @else
                                <td class="px-4 py-3 font-medium text-text">{{ $district->name_en }}</td>
                                <td class="px-4 py-3 text-text-muted">{{ $district->name_ne ?? '—' }}</td>
                                <td class="px-4 py-3 text-text-muted">{{ $district->province->name_en }}</td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium {{ $district->is_active ? 'bg-status-success/10 text-status-success' : 'bg-surface text-text-muted' }}">
                                        {{ $district->is_active ? __('settings.location.status.active') : __('settings.location.status.inactive') }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    <button wire:click="startEdit({{ $district->id }}, '{{ addslashes($district->name_en) }}', '{{ addslashes($district->name_ne ?? '') }}')"
                                        class="text-xs font-medium text-brand-primary hover:underline">{{ __('settings.location.actions.edit') }}</button>
                                    <button wire:click="toggleDistrict({{ $district->id }})"
                                        class="text-xs font-medium text-text-muted hover:underline">
                                        {{ $district->is_active ? __('settings.location.actions.deactivate') : __('settings.location.actions.activate') }}
                                    </button>
                                    <button wire:click="deleteDistrict({{ $district->id }})"
                                        wire:confirm="{{ __('settings.location.confirm_delete') }}"
                                        class="text-xs font-medium text-status-danger hover:underline">{{ __('settings.location.actions.delete') }}</button>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-sm text-text-muted">{{ __('settings.location.empty') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            @if ($districts->hasPages())
                <div class="border-t border-border px-4 py-3">
                    {{ $districts->links() }}
                </div>
            @endif
        </section>

    {{-- ============ LOCAL LEVELS TAB ============ --}}
    @elseif ($activeTab === 'local-levels')
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.local_level.add') }}</h3>
            <form wire:submit.prevent="createLocalLevel" class="grid gap-4 md:grid-cols-5 items-end">
                <div class="space-y-1">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.district') }}</label>
                    <x-admin.select wire:model="localLevelDistrictId"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <option value="">{{ __('settings.location.placeholders.select_district') }}</option>
                        @foreach ($allDistricts as $d)
                            <option value="{{ $d->id }}">{{ $d->name_en }} ({{ $d->province->name_en }})</option>
                        @endforeach
                    </x-admin.select>
                    @error('localLevelDistrictId') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.name_en') }}</label>
                    <input type="text" wire:model="localLevelName"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('localLevelName') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.name_ne') }}</label>
                    <input type="text" wire:model="localLevelNameNe"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.type') }}</label>
                    <x-admin.select wire:model="localLevelType"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <option value="">{{ __('settings.location.placeholders.select_type') }}</option>
                        <option value="metropolitan">{{ __('settings.location.types.metropolitan') }}</option>
                        <option value="sub_metropolitan">{{ __('settings.location.types.sub_metropolitan') }}</option>
                        <option value="municipality">{{ __('settings.location.types.municipality') }}</option>
                        <option value="rural_municipality">{{ __('settings.location.types.rural_municipality') }}</option>
                    </x-admin.select>
                </div>
                <div>
                    <button type="submit"
                        class="inline-flex items-center gap-2 bg-brand-primary px-5 py-2 text-sm font-medium text-white transition hover:bg-brand-primary-hover focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        {{ __('settings.location.actions.add') }}
                    </button>
                </div>
            </form>
        </section>

        {{-- Filter --}}
        <div class="flex items-center gap-3">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.filter_by_district') }}</label>
            <x-admin.select wire:model.live="filterDistrictId"
                class="border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="">{{ __('settings.location.all') }}</option>
                @foreach ($allDistricts as $d)
                    <option value="{{ $d->id }}">{{ $d->name_en }}</option>
                @endforeach
            </x-admin.select>
        </div>

        <section class="border border-border bg-white shadow-sm overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-surface border-b border-border">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.name_en') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.name_ne') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.type') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.district') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.status') }}</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($localLevels as $ll)
                        <tr class="{{ ! $ll->is_active ? 'opacity-50' : '' }}">
                            @if ($editingId === $ll->id)
                                <td class="px-4 py-2">
                                    <input type="text" wire:model="editingNameEn" class="w-full border border-border bg-white px-2 py-1 text-sm focus:border-brand-primary focus:outline-none">
                                </td>
                                <td class="px-4 py-2">
                                    <input type="text" wire:model="editingNameNe" class="w-full border border-border bg-white px-2 py-1 text-sm focus:border-brand-primary focus:outline-none">
                                </td>
                                <td class="px-4 py-3 text-text-muted">{{ $ll->type ? __('settings.location.types.' . $ll->type) : '—' }}</td>
                                <td class="px-4 py-3 text-text-muted">{{ $ll->district->name_en }}</td>
                                <td class="px-4 py-3"></td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    <button wire:click="saveEdit" class="text-xs font-medium text-brand-primary hover:underline">{{ __('settings.location.actions.save') }}</button>
                                    <button wire:click="cancelEdit" class="text-xs font-medium text-text-muted hover:underline">{{ __('settings.location.actions.cancel') }}</button>
                                </td>
                            @else
                                <td class="px-4 py-3 font-medium text-text">{{ $ll->name_en }}</td>
                                <td class="px-4 py-3 text-text-muted">{{ $ll->name_ne ?? '—' }}</td>
                                <td class="px-4 py-3 text-text-muted">{{ $ll->type ? __('settings.location.types.' . $ll->type) : '—' }}</td>
                                <td class="px-4 py-3 text-text-muted">{{ $ll->district->name_en }}</td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium {{ $ll->is_active ? 'bg-status-success/10 text-status-success' : 'bg-surface text-text-muted' }}">
                                        {{ $ll->is_active ? __('settings.location.status.active') : __('settings.location.status.inactive') }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    <button wire:click="startEdit({{ $ll->id }}, '{{ addslashes($ll->name_en) }}', '{{ addslashes($ll->name_ne ?? '') }}')"
                                        class="text-xs font-medium text-brand-primary hover:underline">{{ __('settings.location.actions.edit') }}</button>
                                    <button wire:click="toggleLocalLevel({{ $ll->id }})"
                                        class="text-xs font-medium text-text-muted hover:underline">
                                        {{ $ll->is_active ? __('settings.location.actions.deactivate') : __('settings.location.actions.activate') }}
                                    </button>
                                    <button wire:click="deleteLocalLevel({{ $ll->id }})"
                                        wire:confirm="{{ __('settings.location.confirm_delete') }}"
                                        class="text-xs font-medium text-status-danger hover:underline">{{ __('settings.location.actions.delete') }}</button>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-sm text-text-muted">{{ __('settings.location.empty') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            @if ($localLevels->hasPages())
                <div class="border-t border-border px-4 py-3">
                    {{ $localLevels->links() }}
                </div>
            @endif
        </section>

    {{-- ============ AREAS TAB ============ --}}
    @elseif ($activeTab === 'areas')
        <section class="border border-border bg-white p-6 shadow-sm space-y-4">
            <h3 class="text-sm font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.area.add') }}</h3>
            <p class="text-xs text-text-muted">{{ __('settings.location.area.help') }}</p>
            <form wire:submit.prevent="createArea" class="grid gap-4 md:grid-cols-4 items-end">
                <div class="space-y-1">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.local_level') }}</label>
                    <x-admin.select wire:model="areaLocalLevelId"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        <option value="">{{ __('settings.location.placeholders.select_local_level') }}</option>
                        @foreach ($allLocalLevels as $ll)
                            <option value="{{ $ll->id }}">{{ $ll->name_en }} ({{ $ll->district->name_en }})</option>
                        @endforeach
                    </x-admin.select>
                    @error('areaLocalLevelId') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.name_en') }}</label>
                    <input type="text" wire:model="areaName"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('areaName') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.name_ne') }}</label>
                    <input type="text" wire:model="areaNameNe"
                        class="w-full border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                </div>
                <div>
                    <button type="submit"
                        class="inline-flex items-center gap-2 bg-brand-primary px-5 py-2 text-sm font-medium text-white transition hover:bg-brand-primary-hover focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                        {{ __('settings.location.actions.add') }}
                    </button>
                </div>
            </form>
        </section>

        {{-- Filter --}}
        <div class="flex items-center gap-3">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.filter_by_local_level') }}</label>
            <x-admin.select wire:model.live="filterLocalLevelId"
                class="border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="">{{ __('settings.location.all') }}</option>
                @foreach ($allLocalLevels as $ll)
                    <option value="{{ $ll->id }}">{{ $ll->name_en }}</option>
                @endforeach
            </x-admin.select>
        </div>

        <section class="border border-border bg-white shadow-sm overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-surface border-b border-border">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.name_en') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.name_ne') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.local_level') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.status') }}</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('settings.location.fields.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($areas as $area)
                        <tr class="{{ ! $area->is_active ? 'opacity-50' : '' }}">
                            @if ($editingId === $area->id)
                                <td class="px-4 py-2">
                                    <input type="text" wire:model="editingNameEn" class="w-full border border-border bg-white px-2 py-1 text-sm focus:border-brand-primary focus:outline-none">
                                </td>
                                <td class="px-4 py-2">
                                    <input type="text" wire:model="editingNameNe" class="w-full border border-border bg-white px-2 py-1 text-sm focus:border-brand-primary focus:outline-none">
                                </td>
                                <td class="px-4 py-3 text-text-muted">{{ $area->localLevel->name_en }}</td>
                                <td class="px-4 py-3"></td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    <button wire:click="saveEdit" class="text-xs font-medium text-brand-primary hover:underline">{{ __('settings.location.actions.save') }}</button>
                                    <button wire:click="cancelEdit" class="text-xs font-medium text-text-muted hover:underline">{{ __('settings.location.actions.cancel') }}</button>
                                </td>
                            @else
                                <td class="px-4 py-3 font-medium text-text">{{ $area->name_en }}</td>
                                <td class="px-4 py-3 text-text-muted">{{ $area->name_ne ?? '—' }}</td>
                                <td class="px-4 py-3 text-text-muted">{{ $area->localLevel->name_en }}</td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium {{ $area->is_active ? 'bg-status-success/10 text-status-success' : 'bg-surface text-text-muted' }}">
                                        {{ $area->is_active ? __('settings.location.status.active') : __('settings.location.status.inactive') }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right space-x-2">
                                    <button wire:click="startEdit({{ $area->id }}, '{{ addslashes($area->name_en) }}', '{{ addslashes($area->name_ne ?? '') }}')"
                                        class="text-xs font-medium text-brand-primary hover:underline">{{ __('settings.location.actions.edit') }}</button>
                                    <button wire:click="toggleArea({{ $area->id }})"
                                        class="text-xs font-medium text-text-muted hover:underline">
                                        {{ $area->is_active ? __('settings.location.actions.deactivate') : __('settings.location.actions.activate') }}
                                    </button>
                                    <button wire:click="deleteArea({{ $area->id }})"
                                        wire:confirm="{{ __('settings.location.confirm_delete') }}"
                                        class="text-xs font-medium text-status-danger hover:underline">{{ __('settings.location.actions.delete') }}</button>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-sm text-text-muted">{{ __('settings.location.empty') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            @if ($areas->hasPages())
                <div class="border-t border-border px-4 py-3">
                    {{ $areas->links() }}
                </div>
            @endif
        </section>
    @endif
</div>
