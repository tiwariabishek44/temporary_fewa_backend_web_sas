<div class="relative space-y-4">
    {{-- Loading overlay shown while the table refreshes (search / filter / paginate) --}}
    <div wire:loading.flex class="absolute inset-0 z-10 items-center justify-center bg-white/60">
        <svg class="h-5 w-5 animate-spin text-brand-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
        </svg>
    </div>

    {{-- MOBILE (md:hidden): house style grouped list --}}
    <div class="md:hidden">
        <div class="am-caption">{{ trans_choice(':count category|:count categories', $categories->total(), ['count' => $categories->total()]) }}</div>

        @if ($categories->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($categories as $cat)
                    @php
                        $mCount = $cat->trainings()->count();
                        $mSub = trim(($cat->slug ?? '').' · '.trans_choice(':count training|:count trainings', $mCount, ['count' => $mCount]), ' ·');
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.training.categories.edit', $cat)"
                        :title="$cat->name_en"
                        :subtitle="$mSub"
                        :status="$cat->is_active ? 'success' : 'muted'"
                        :status-label="$cat->is_active ? __('Active') : __('Inactive')" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-tag text-3xl"></i>
                    <p class="text-sm">{{ __('No categories yet') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): header + table --}}
    <div class="hidden md:block space-y-4">
    <div class="admin-toolbar flex items-center justify-between">
        <h1 class="font-display text-2xl font-semibold text-text">Training Categories</h1>
        <a href="{{ route('admin.training.categories.create') }}"
           class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary-600">+ New Category</a>
    </div>

    <div class="border border-border bg-white">
        <div class="overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">Name</th>
                        <th class="px-4 py-3 text-left">Slug</th>
                        <th class="px-4 py-3 text-left">Active</th>
                        <th class="px-4 py-3 text-left">Trainings</th>
                        <th class="px-4 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse($categories as $cat)
                        <tr class="hover:bg-surface-alt/50">
                            <td data-label="Name" class="px-4 py-3 text-text">{{ $cat->name_en }}</td>
                            <td data-label="Slug" class="px-4 py-3 text-text-muted">{{ $cat->slug }}</td>
                            <td data-label="Active" class="px-4 py-3 text-text-muted">{{ $cat->is_active ? 'Yes' : 'No' }}</td>
                            <td data-label="Trainings" class="px-4 py-3 text-text-muted">{{ $cat->trainings()->count() }}</td>
                            <td data-actions class="px-4 py-3 text-right">
                                <a href="{{ route('admin.training.categories.edit', $cat) }}"
                                   class="text-xs font-semibold text-brand-primary hover:underline">Edit</a>
                                <button wire:click="deleteCategory({{ $cat->id }})"
                                        wire:confirm="Delete this category?"
                                        class="ml-3 text-xs font-semibold text-status-danger hover:underline">Delete</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <x-admin.empty-state icon="ph-tag" title="No categories yet" description="Create your first training category." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    </div>{{-- /desktop --}}

    @if ($categories->hasPages())
        <div class="border-t border-border px-4 py-3">{{ $categories->links() }}</div>
    @endif
</div>
