@php
    $canManageLegal = \App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'legal.manage');
@endphp
<div class="space-y-4">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <div class="am-caption">{{ trans_choice(':count document|:count documents', $documents->total(), ['count' => $documents->total()]) }}</div>
        @if ($documents->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($documents as $mDoc)
                    @php
                        $mStatus = $mDoc->status;
                        $mVariant = $mStatus === 'published' ? 'success' : 'info';
                        $mCat = $mDoc->category?->name_en;
                        $mHref = ($canManageLegal && \Route::has('admin.legal.documents.edit'))
                            ? route('admin.legal.documents.edit', $mDoc)
                            : null;
                    @endphp
                    <x-admin.mobile.list-row
                        :href="$mHref"
                        :title="$mDoc->title_en"
                        :subtitle="$mCat ?: null"
                        :status="$mVariant"
                        :status-label="__('legal.admin.status.'.$mStatus)" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-file-text text-3xl"></i>
                    <p class="text-sm">{{ __('legal.admin.empty.documents') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): filters + table --}}
    <div class="hidden md:block space-y-4">
    {{-- Filters --}}
    <div class="admin-toolbar flex flex-col gap-3 sm:flex-row sm:items-center">
        <span wire:loading wire:target="statusFilter,categoryFilter,gotoPage,nextPage,previousPage" class="text-xs text-text-muted sm:self-center">{{ __('Loading…') }}</span>
        <x-admin.select wire:model.live="statusFilter"
            class="rounded-lg border border-border bg-white px-4 py-2.5 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary">
            <option value="">{{ __('legal.admin.filters.all_statuses') }}</option>
            <option value="draft">{{ __('legal.admin.status.draft') }}</option>
            <option value="published">{{ __('legal.admin.status.published') }}</option>
        </x-admin.select>

        <x-admin.select wire:model.live="categoryFilter"
            class="rounded-lg border border-border bg-white px-4 py-2.5 text-sm focus:border-brand-primary focus:ring-1 focus:ring-brand-primary">
            <option value="">{{ __('legal.admin.filters.all_categories') }}</option>
            @foreach ($categories as $cat)
                <option value="{{ $cat->id }}">{{ $cat->name_en }}</option>
            @endforeach
        </x-admin.select>
    </div>

    {{-- Table --}}
    <div class="overflow-hidden rounded-lg border border-border bg-white shadow-sm">
        <table class="admin-table--cards min-w-full divide-y divide-border">
            <thead class="bg-surface">
                <tr>
                    <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('legal.admin.fields.title_en') }}</th>
                    <th class="hidden px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted sm:table-cell">{{ __('legal.admin.fields.category') }}</th>
                    <th class="px-4 py-3 text-center text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('legal.admin.fields.status') }}</th>
                    <th class="hidden px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted md:table-cell">{{ __('legal.admin.table.updated') }}</th>
                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('legal.admin.table.actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                @forelse ($documents as $doc)
                    <tr class="hover:bg-surface/50 transition">
                        <td data-label="{{ __('legal.admin.fields.title_en') }}" class="px-4 py-3">
                            <div class="text-sm font-semibold text-text">{{ $doc->title_en }}</div>
                            @if ($doc->title_ne)
                                <div class="text-xs text-text-muted">{{ $doc->title_ne }}</div>
                            @endif
                        </td>
                        <td class="hidden px-4 py-3 sm:table-cell">
                            <span class="text-sm text-text-muted">{{ $doc->category?->name_en ?? '—' }}</span>
                        </td>
                        <td data-label="{{ __('legal.admin.fields.status') }}" class="px-4 py-3 text-center">
                            @if ($doc->status === 'published')
                                <span class="inline-flex items-center rounded-full bg-status-success/10 px-2.5 py-0.5 text-xs font-medium text-status-success">{{ __('legal.admin.status.published') }}</span>
                            @else
                                <span class="inline-flex items-center rounded-full bg-status-warning/10 px-2.5 py-0.5 text-xs font-medium text-status-warning">{{ __('legal.admin.status.draft') }}</span>
                            @endif
                        </td>
                        <td class="hidden px-4 py-3 md:table-cell">
                            <span class="text-sm text-text-muted">{{ $doc->updated_at->diffForHumans() }}</span>
                        </td>
                        <td data-actions class="px-4 py-3 text-right">
                            @if ($canManageLegal)
                            <div class="flex items-center justify-end gap-1">
                                @if (\Route::has('admin.legal.documents.edit'))
                                    <a href="{{ route('admin.legal.documents.edit', $doc) }}"
                                       class="rounded p-1.5 text-text-muted transition hover:bg-surface hover:text-brand-primary"
                                       title="{{ __('legal.admin.actions.edit') }}"
                                       wire:navigate>
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                        </svg>
                                    </a>
                                @endif
                                <button type="button" wire:click="delete({{ $doc->id }})"
                                    wire:confirm="{{ __('legal.admin.confirm.delete_document') }}"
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
                            <x-admin.empty-state icon="ph-file-text" :title="__('legal.admin.empty.documents')" description="Upload your first legal document." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    </div>{{-- /desktop (hidden md:block) --}}

    @if ($documents->hasPages())
        <div class="mt-4">
            {{ $documents->links() }}
        </div>
    @endif
</div>
