<div class="space-y-4">
    {{-- MOBILE (md:hidden): house style search + grouped list --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.400ms="q" :placeholder="__('professionals.search_name_or_license')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count professional|:count professionals', $professionals->total(), ['count' => $professionals->total()]) }}</div>

        @if ($professionals->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($professionals as $p)
                    @php
                        $mSub = trim(($p->category->name_en ?? '').' · '.($p->license_number ?? ''), ' ·');
                        $mVariant = match ($p->status) {
                            'approved' => 'success',
                            'rejected' => 'danger',
                            default => 'info',
                        };
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.professionals.show', $p->id)"
                        :title="$p->full_name"
                        :subtitle="$mSub"
                        :status="$mVariant"
                        :status-label="ucfirst($p->status)" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-briefcase text-3xl"></i>
                    <p class="text-sm">{{ __('professionals.no_professionals_found') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): filters + table --}}
    <div class="hidden md:block space-y-4">
    <div class="admin-toolbar flex gap-3 border-b border-border pb-3">
        <x-admin.select wire:model.live="status" class="border border-border px-3 py-1.5 text-sm">
            <option value="">{{ __('professionals.all_statuses') }}</option>
            <option value="pending">{{ __('professionals.status_pending') }}</option>
            <option value="approved">{{ __('professionals.status_approved') }}</option>
            <option value="rejected">{{ __('professionals.status_rejected') }}</option>
        </x-admin.select>
        <x-admin.select wire:model.live="categoryId" class="border border-border px-3 py-1.5 text-sm">
            <option value="">{{ __('professionals.all_categories') }}</option>
            @foreach ($categories as $cat)
                <option value="{{ $cat->id }}">{{ $cat->name_en }}</option>
            @endforeach
        </x-admin.select>
        <input wire:model.live.debounce.400ms="q" type="search" placeholder="{{ __('professionals.search_name_or_license') }}"
               class="border border-border px-3 py-1.5 text-sm w-72">
    </div>

    <div wire:loading.delay class="flex items-center gap-2 py-2 text-xs text-text-muted">
        <i class="ph ph-circle-notch animate-spin"></i>
        {{ __('Loading…') }}
    </div>

    <table class="admin-table--cards w-full text-sm text-text">
        <thead class="border-b border-border">
            <tr class="text-left">
                <th class="py-2">{{ __('professionals.col_name') }}</th>
                <th>{{ __('professionals.col_category') }}</th>
                <th>{{ __('professionals.col_license') }}</th>
                <th>{{ __('professionals.col_status') }}</th>
                <th>{{ __('professionals.col_actions') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($professionals as $p)
                <tr class="border-b border-border">
                    <td data-label="{{ __('professionals.col_name') }}" class="py-2">{{ $p->full_name }}</td>
                    <td data-label="{{ __('professionals.col_category') }}">{{ $p->category->name_en }}</td>
                    <td data-label="{{ __('professionals.col_license') }}">{{ $p->license_number }}</td>
                    <td data-label="{{ __('professionals.col_status') }}" class="capitalize">{{ $p->status }}</td>
                    <td data-actions>
                        <a href="{{ route('admin.professionals.show', $p->id) }}" class="text-text-muted hover:text-text">{{ __('professionals.view') }}</a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5">
                        <x-admin.empty-state icon="ph-briefcase" :title="__('professionals.no_professionals_found')" description="Try adjusting your search or invite a new professional." />
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
    </div>{{-- /desktop --}}

    {{ $professionals->links() }}
</div>
