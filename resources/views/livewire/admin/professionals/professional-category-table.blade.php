<div class="relative space-y-4 max-w-4xl">
    {{-- Loading overlay shown while the table refreshes (search / filter / paginate) --}}
    <div wire:loading.flex class="absolute inset-0 z-10 items-center justify-center bg-white/60">
        <svg class="h-5 w-5 animate-spin text-brand-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
        </svg>
    </div>

    {{-- MOBILE (md:hidden): house style grouped list --}}
    <div class="md:hidden">
        @if ($categories->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($categories as $c)
                    <x-admin.mobile.list-row
                        :href="route('admin.professionals.categories.edit', $c->id)"
                        :title="$c->name_en"
                        :subtitle="$c->key"
                        :status="$c->is_active ? 'success' : 'muted'"
                        :status-label="$c->is_active ? __('professionals.yes') : __('professionals.no')" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-folders text-3xl"></i>
                    <p class="text-sm">{{ __('professionals.no_categories_found') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): heading + table --}}
    <div class="hidden md:block space-y-4">
    <h1 class="text-xl font-semibold text-text">{{ __('professionals.professional_categories') }}</h1>
    <div class="overflow-x-auto">
        <table class="admin-table--cards min-w-full w-full text-sm text-text">
            <thead class="border-b border-border"><tr class="text-left">
                <th class="py-2">{{ __('professionals.col_name') }}</th><th>{{ __('professionals.col_key') }}</th><th>{{ __('professionals.col_active') }}</th><th>{{ __('professionals.col_actions') }}</th>
            </tr></thead>
            <tbody>
                @forelse ($categories as $c)
                    <tr class="border-b border-border">
                        <td data-label="{{ __('professionals.col_name') }}" class="py-2">{{ $c->name_en }}</td>
                        <td data-label="{{ __('professionals.col_key') }}">{{ $c->key }}</td>
                        <td data-label="{{ __('professionals.col_active') }}">{{ $c->is_active ? __('professionals.yes') : __('professionals.no') }}</td>
                        <td data-actions><a href="{{ route('admin.professionals.categories.edit', $c->id) }}" class="text-text-muted">{{ __('professionals.edit') }}</a></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4">
                            <x-admin.empty-state icon="ph-folders" :title="__('professionals.no_categories_found')" description="Create your first professional category." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    </div>{{-- /desktop --}}
</div>
