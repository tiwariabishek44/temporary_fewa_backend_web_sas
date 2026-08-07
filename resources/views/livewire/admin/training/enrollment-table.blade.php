<div class="relative space-y-4">
    {{-- Loading overlay shown while the table refreshes (search / filter / paginate) --}}
    <div wire:loading.flex class="absolute inset-0 z-10 items-center justify-center bg-white/60">
        <svg class="h-5 w-5 animate-spin text-brand-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
        </svg>
    </div>

    {{-- MOBILE (md:hidden): house style header + segmented filter + grouped list --}}
    <x-admin.mobile.header
        :title="$training->title_en"
        :eyebrow="__('Trainings')"
        :eyebrow-href="route('admin.training.edit', $training)">
        <x-admin.mobile.segmented>
            <button type="button" wire:click="$set('filter', 'all')" @class(['am-seg__btn', 'am-seg__btn--active' => $filter === 'all'])>{{ __('All') }}</button>
            <button type="button" wire:click="$set('filter', 'completed')" @class(['am-seg__btn', 'am-seg__btn--active' => $filter === 'completed'])>{{ __('Completed') }}</button>
            <button type="button" wire:click="$set('filter', 'pending')" @class(['am-seg__btn', 'am-seg__btn--active' => $filter === 'pending'])>{{ __('Pending') }}</button>
        </x-admin.mobile.segmented>
    </x-admin.mobile.header>

    <div class="md:hidden">
        <div class="am-caption">{{ trans_choice(':count enrollment|:count enrollments', $enrollments->total(), ['count' => $enrollments->total()]) }}</div>

        @if ($enrollments->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($enrollments as $e)
                    @php
                        $mDone = $e->completed_at !== null;
                        $mCode = $e->member?->member_code ?? '—';
                        $mEnrolled = $e->enrolled_at?->diffForHumans();
                        $mSub = trim($mCode.($mEnrolled ? ' · '.$mEnrolled : ''), ' ·');
                    @endphp
                    <x-admin.mobile.list-row
                        :title="$e->user?->name ?? '—'"
                        :subtitle="$mSub"
                        :status="$mDone ? 'success' : 'info'"
                        :status-label="$mDone ? __('Completed') : __('Pending')" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-user-list text-3xl"></i>
                    <p class="text-sm">{{ __('No enrollments yet') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): header, filters, table --}}
    <div class="hidden md:block space-y-4">
    <div>
        <h1 class="font-display text-2xl font-semibold text-text">{{ $training->title_en }} — Enrollments</h1>
        <a href="{{ route('admin.training.edit', $training) }}" class="text-sm text-text-muted hover:text-text">&larr; Back to training</a>
    </div>

    <div class="flex flex-wrap gap-2">
        <button wire:click="$set('filter', 'all')"
                class="border border-border px-3 py-1 text-sm {{ $filter === 'all' ? 'bg-brand-primary text-white' : 'bg-white text-text hover:bg-surface' }}">All</button>
        <button wire:click="$set('filter', 'completed')"
                class="border border-border px-3 py-1 text-sm {{ $filter === 'completed' ? 'bg-brand-primary text-white' : 'bg-white text-text hover:bg-surface' }}">Completed</button>
        <button wire:click="$set('filter', 'pending')"
                class="border border-border px-3 py-1 text-sm {{ $filter === 'pending' ? 'bg-brand-primary text-white' : 'bg-white text-text hover:bg-surface' }}">Pending</button>
    </div>

    <div class="border border-border bg-white">
        <div class="overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">User</th>
                        <th class="px-4 py-3 text-left">Member code</th>
                        <th class="px-4 py-3 text-left">Enrolled</th>
                        <th class="px-4 py-3 text-left">Completed</th>
                        <th class="px-4 py-3 text-left">Certificate</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse($enrollments as $e)
                        <tr class="hover:bg-surface-alt/50">
                            <td data-label="User" class="px-4 py-3 text-text">{{ $e->user?->name }}</td>
                            <td data-label="Member code" class="px-4 py-3 text-text-muted">{{ $e->member?->member_code ?? '—' }}</td>
                            <td data-label="Enrolled" class="px-4 py-3 text-text-muted">{{ $e->enrolled_at?->diffForHumans() }}</td>
                            <td data-label="Completed" class="px-4 py-3 text-text-muted">{{ $e->completed_at?->diffForHumans() ?? '—' }}</td>
                            <td data-label="Certificate" class="px-4 py-3">
                                @if($e->certificateIssue?->file)
                                    <a href="{{ route('files.private', ['path' => $e->certificateIssue->file->path]) }}"
                                       class="text-xs font-semibold text-brand-primary hover:underline">Download</a>
                                @else
                                    <span class="text-text-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <x-admin.empty-state icon="ph-user-list" title="No enrollments yet" description="Enrollments will appear here once members register." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    </div>{{-- /desktop --}}

    @if ($enrollments->hasPages())
        <div class="border-t border-border px-4 py-3">{{ $enrollments->links() }}</div>
    @endif
</div>
