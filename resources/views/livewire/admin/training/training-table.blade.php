<div class="space-y-4">
    {{-- MOBILE (md:hidden): house style search + grouped list --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('Search title...')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count program|:count programs', $trainings->total(), ['count' => $trainings->total()]) }}</div>

        @if ($trainings->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($trainings as $t)
                    @php
                        $mSub = trim(($t->category?->name_en ?? '').' · '.ucfirst($t->access_tier), ' ·');
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.training.edit', $t)"
                        :title="$t->title_en"
                        :subtitle="$mSub"
                        :status="$t->is_published ? 'success' : 'muted'"
                        :status-label="$t->is_published ? __('Published') : __('Draft')" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-chalkboard-teacher text-3xl"></i>
                    <p class="text-sm">{{ __('No trainings yet') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): header, toolbar, table --}}
    <div class="hidden md:block space-y-4">
    <div class="flex items-center justify-between">
        <h1 class="font-display text-2xl font-semibold text-text">Trainings</h1>
        <a href="{{ route('admin.training.create') }}"
           class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary-600">+ New Training</a>
    </div>

    <div class="admin-toolbar flex items-center gap-3">
        <input wire:model.live.debounce.300ms="search" placeholder="Search title..."
               class="w-full max-w-sm border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
        <span wire:loading wire:target="search,gotoPage,nextPage,previousPage" class="text-xs text-text-muted">Loading…</span>
    </div>

    <div class="border border-border bg-white">
        <div class="overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">Title</th>
                        <th class="px-4 py-3 text-left">Category</th>
                        <th class="px-4 py-3 text-left">Tier</th>
                        <th class="px-4 py-3 text-left">Published</th>
                        <th class="px-4 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse($trainings as $t)
                        <tr class="hover:bg-surface-alt/50">
                            <td data-label="Title" class="px-4 py-3 text-text">{{ $t->title_en }}</td>
                            <td data-label="Category" class="px-4 py-3 text-text-muted">{{ $t->category?->name_en }}</td>
                            <td data-label="Tier" class="px-4 py-3 text-text-muted">{{ ucfirst($t->access_tier) }}</td>
                            <td data-label="Published" class="px-4 py-3 text-text-muted">{{ $t->is_published ? 'Yes' : 'No' }}</td>
                            <td data-actions class="px-4 py-3 text-right">
                                <a href="{{ route('admin.training.edit', $t) }}" class="text-xs font-semibold text-brand-primary hover:underline">Edit</a>
                                <a href="{{ route('admin.training.enrollments', $t) }}" class="ml-3 text-xs font-semibold text-brand-primary hover:underline">Enrollments</a>
                                <button wire:click="deleteTraining({{ $t->id }})" wire:confirm="Delete?" class="ml-3 text-xs font-semibold text-status-danger hover:underline">Delete</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <x-admin.empty-state icon="ph-chalkboard-teacher" title="No trainings yet" description="Create your first training session." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    </div>{{-- /desktop --}}

    @if ($trainings->hasPages())
        <div class="border-t border-border px-4 py-3">{{ $trainings->links() }}</div>
    @endif
</div>
