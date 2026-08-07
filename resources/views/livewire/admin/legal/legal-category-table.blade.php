@php
    $canManageLegal = \App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'legal.manage');
@endphp
<div class="relative space-y-4">
    {{-- Loading overlay shown while the table refreshes (search / filter / paginate) --}}
    <div wire:loading.flex class="absolute inset-0 z-10 items-center justify-center bg-white/60">
        <svg class="h-5 w-5 animate-spin text-brand-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
        </svg>
    </div>

    @if ($hasLoadError)
        <x-admin.table-error />
    @endif

    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <div class="am-caption">{{ trans_choice(':count category|:count categories', $categories->total(), ['count' => $categories->total()]) }}</div>
        @if ($categories->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($categories as $category)
                    <x-admin.mobile.list-row
                        :href="$canManageLegal && \Route::has('admin.legal.categories.edit') ? route('admin.legal.categories.edit', $category) : null"
                        :title="$category->name_en"
                        :subtitle="trim(($category->slug ?? '').' · '.trans_choice(':count doc|:count docs', $category->documents_count, ['count' => $category->documents_count]), ' ·') ?: null"
                        :status="$category->is_active ? 'success' : 'muted'"
                        :status-label="$category->is_active ? __('legal.admin.status.active') : __('legal.admin.status.inactive')"
                        :chevron="$canManageLegal && \Route::has('admin.legal.categories.edit')" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-folders text-3xl"></i>
                    <p class="text-sm">{{ __('legal.admin.empty.categories') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- Table --}}
    <div class="hidden md:block overflow-hidden rounded-lg border border-border bg-white shadow-sm">
        <table class="admin-table--cards min-w-full divide-y divide-border">
            <thead class="bg-surface">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('legal.admin.fields.name_en') }}</th>
                    <th class="hidden px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted sm:table-cell">{{ __('legal.admin.fields.slug') }}</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('legal.admin.table.documents') }}</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('legal.admin.fields.is_active') }}</th>
                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('legal.admin.table.actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                @forelse ($categories as $category)
                    <tr class="hover:bg-surface/50 transition">
                        <td data-label="{{ __('legal.admin.fields.name_en') }}" class="px-4 py-3">
                            <div class="text-sm font-semibold text-text">{{ $category->name_en }}</div>
                            @if ($category->name_ne)
                                <div class="text-xs text-text-muted">{{ $category->name_ne }}</div>
                            @endif
                        </td>
                        <td class="hidden px-4 py-3 sm:table-cell">
                            <span class="text-sm text-text-muted">{{ $category->slug }}</span>
                        </td>
                        <td data-label="{{ __('legal.admin.table.documents') }}" class="px-4 py-3 text-center">
                            <span class="text-sm text-text-muted">{{ $category->documents_count }}</span>
                        </td>
                        <td data-label="{{ __('legal.admin.fields.is_active') }}" class="px-4 py-3 text-center">
                            @if ($category->is_active)
                                <span class="inline-flex items-center rounded-full bg-status-success/10 px-2.5 py-0.5 text-xs font-medium text-status-success">{{ __('legal.admin.status.active') }}</span>
                            @else
                                <span class="inline-flex items-center rounded-full bg-surface-alt px-2.5 py-0.5 text-xs font-medium text-text-muted">{{ __('legal.admin.status.inactive') }}</span>
                            @endif
                        </td>
                        <td data-actions class="px-4 py-3 text-right">
                            @if ($canManageLegal)
                            <div class="flex items-center justify-end gap-1">
                                @if (\Route::has('admin.legal.categories.edit'))
                                    <a href="{{ route('admin.legal.categories.edit', $category) }}"
                                       class="rounded p-1.5 text-text-muted transition hover:bg-surface hover:text-brand-primary"
                                       title="{{ __('legal.admin.actions.edit') }}"
                                       wire:navigate>
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                        </svg>
                                    </a>
                                @endif
                                <button type="button" wire:click="delete({{ $category->id }})"
                                    wire:confirm="{{ __('legal.admin.confirm.delete_category') }}"
                                    class="rounded p-1.5 text-text-muted transition hover:bg-status-danger/10 hover:text-status-danger"
                                    title="{{ __('legal.admin.actions.delete') }}">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                    </svg>
                                </button>
                            </div>
                            @else
                                <span class="text-sm text-text-muted">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5">
                            <x-admin.empty-state icon="ph-folders" :title="__('legal.admin.empty.categories')" description="Create your first legal category." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($categories->hasPages())
        <div class="mt-4">
            {{ $categories->links() }}
        </div>
    @endif
</div>
