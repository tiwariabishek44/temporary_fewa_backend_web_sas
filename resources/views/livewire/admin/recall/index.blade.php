{{-- resources/views/livewire/admin/recall/index.blade.php --}}
<div class="space-y-4">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('recall.search_title')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count notice|:count notices', $recalls->total(), ['count' => $recalls->total()]) }}</div>

        @if ($recalls->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($recalls as $mRecall)
                    @php
                        $mStatusVariant = match ($mRecall->status) {
                            'published' => 'success',
                            'withdrawn' => 'danger',
                            'draft'     => 'info',
                            default     => 'muted',
                        };
                        $mStatusLabel = ucfirst($mRecall->status);
                        $mSubtitle = trim(
                            ($mRecall->audience_scope_at_publish ?? '')
                            . (filled($mRecall->published_at) ? ' · ' . $mRecall->published_at->format('Y-m-d') : '')
                        );
                        $mSubtitle = $mSubtitle ?: null;
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.recalls.show', $mRecall)"
                        :title="$mRecall->title_en"
                        :subtitle="$mSubtitle"
                        :status="$mStatusVariant"
                        :status-label="$mStatusLabel" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-warning-circle text-3xl"></i>
                    <p class="text-sm">{{ __('recall.no_recalls_yet') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): original header + filters + table --}}
    <div class="hidden md:block">
        <div class="flex items-center justify-between">
            <h1 class="font-display text-2xl font-semibold text-text">{{ __('recall.recall_notices') }}</h1>
            @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'recall.notices.manage'))
                <a href="{{ route('admin.recalls.create') }}"
                   class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary-600">{{ __('recall.new_recall') }}</a>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-3 mt-4">
            <span wire:loading wire:target="filterStatus,search,gotoPage,nextPage,previousPage" class="text-xs text-text-muted">{{ __('Loading…') }}</span>
            <x-admin.select wire:model.live="filterStatus"
                    class="border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="all">{{ __('recall.all_statuses') }}</option>
                <option value="draft">{{ __('recall.status_draft') }}</option>
                <option value="published">{{ __('recall.status_published') }}</option>
                <option value="withdrawn">{{ __('recall.status_withdrawn') }}</option>
            </x-admin.select>
            <input wire:model.live.debounce.300ms="search" type="text" placeholder="{{ __('recall.search_title') }}"
                   class="flex-1 max-w-md border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"/>
        </div>

        <div class="border border-border bg-white mt-4">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border text-sm">
                    <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                        <tr>
                            <th class="px-4 py-3 text-left">{{ __('recall.col_title') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('recall.col_items') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('recall.col_status') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('recall.col_scope') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('recall.col_published') }}</th>
                            <th class="px-4 py-3 text-left">{{ __('recall.col_reports') }}</th>
                            <th class="px-4 py-3 text-right">{{ __('recall.col_action') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @forelse ($recalls as $r)
                            @php
                                $statusBadge = match ($r->status) {
                                    'draft'     => 'bg-surface-alt text-text-muted',
                                    'published' => 'bg-status-success/10 text-status-success',
                                    'withdrawn' => 'bg-status-danger/10 text-status-danger',
                                    default     => 'bg-surface-alt text-text-muted',
                                };
                            @endphp
                            <tr class="hover:bg-surface-alt/50">
                                <td class="px-4 py-3 text-text">{{ $r->title_en }}</td>
                                <td class="px-4 py-3 text-text-muted">{{ $r->items->count() }}</td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center px-2 py-0.5 text-xs font-semibold {{ $statusBadge }}">
                                        {{ ucfirst($r->status) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-text-muted">{{ $r->audience_scope_at_publish ?? '—' }}</td>
                                <td class="px-4 py-3 text-text-muted">{{ optional($r->published_at)->format('Y-m-d H:i') ?? '—' }}</td>
                                <td class="px-4 py-3 text-text-muted">{{ $r->reports_count }}</td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('admin.recalls.show', $r) }}"
                                       class="text-xs font-semibold text-brand-primary hover:underline">{{ __('recall.view') }}</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-4 py-8 text-center text-text-muted">{{ __('recall.no_recalls_yet') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    @if ($recalls->hasPages())
        <div class="border-t border-border px-4 py-3">{{ $recalls->links() }}</div>
    @endif
</div>
