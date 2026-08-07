<div class="space-y-6">
    {{-- Stat cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="border border-border bg-white p-5">
            <p class="text-xs uppercase text-text-muted mb-1">{{ __('medicines.stat_medicines') }}</p>
            <p class="text-3xl font-semibold text-text">{{ number_format($counts['medicines']) }}</p>
            <a href="{{ route('admin.medicines.medicines.index') }}"
               class="mt-3 inline-block text-xs font-medium text-brand-primary hover:underline">{{ __('medicines.view_all') }}</a>
        </div>
        <div class="border border-border bg-white p-5">
            <p class="text-xs uppercase text-text-muted mb-1">{{ __('medicines.stat_generics') }}</p>
            <p class="text-3xl font-semibold text-text">{{ number_format($counts['generics']) }}</p>
            {{-- The bare `admin.medicines.generics.index` URL (/admin/medicines/generics) is
                 SHADOWED by the tabbed host `GET /admin/medicines/{tab?}`, which matches first
                 and clamps the sub-tab to `about` (this very overview) — so "view all" looped
                 back here instead of the list. Target the tab route with `subTab=generics` so
                 MedicinesPage lands on the generic list (GenericTable). --}}
            <a href="{{ route('admin.medicines.index', ['tab' => 'generics', 'subTab' => 'generics']) }}"
               class="mt-3 inline-block text-xs font-medium text-brand-primary hover:underline">{{ __('medicines.view_all') }}</a>
        </div>
        <div class="border border-border bg-white p-5">
            <p class="text-xs uppercase text-text-muted mb-1">{{ __('medicines.stat_companies') }}</p>
            <p class="text-3xl font-semibold text-text">{{ number_format($counts['companies']) }}</p>
            <a href="{{ route('admin.medicines.companies.index') }}"
               class="mt-3 inline-block text-xs font-medium text-brand-primary hover:underline">{{ __('medicines.view_all') }}</a>
        </div>
    </div>

    {{-- Recent activity --}}
    <div>
        <h2 class="text-xs uppercase font-semibold text-text-muted mb-3">{{ __('medicines.recently_updated') }}</h2>
        <div class="border border-border bg-white">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border text-sm">
                    <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                        <tr>
                            <th class="px-4 py-3 text-left">{{ __('medicines.col_name') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('medicines.col_strength') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('medicines.col_updated') }}</th>
                            <th class="px-4 py-3 text-right">{{ __('medicines.col_actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @forelse($recent as $m)
                            <tr class="hover:bg-surface-alt/50">
                                <td class="px-4 py-3 text-text">
                                    {{ $m->name }}
                                    @unless ($m->isComplete())
                                        <x-admin.status-badge status="draft" :label="__('medicines.status_incomplete')" class="ml-2" />
                                    @endunless
                                </td>
                                <td class="px-4 py-3 text-text-muted">{{ $m->strength ?: '—' }}</td>
                                <td class="px-4 py-3 text-text-muted">{{ $m->updated_at?->diffForHumans() }}</td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('admin.medicines.medicines.edit', $m->id) }}"
                                       class="text-xs font-semibold text-brand-primary hover:underline">{{ __('medicines.edit') }}</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4">
                                    <x-admin.empty-state icon="ph-pill" :title="__('medicines.no_medicines_yet')" description="No medicines have been added yet." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
