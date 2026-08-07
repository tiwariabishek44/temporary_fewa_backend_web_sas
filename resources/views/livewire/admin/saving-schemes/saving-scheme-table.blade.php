<div class="space-y-4">
    @if (session('saving_schemes_status'))
        <div class="border border-border bg-white px-3 py-2 text-sm text-text-muted">{{ session('saving_schemes_status') }}</div>
    @endif

    {{-- MOBILE (md:hidden): house style search + grouped list --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('Search')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count scheme|:count schemes', $schemes->total(), ['count' => $schemes->total()]) }}</div>

        @if ($schemes->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($schemes as $mScheme)
                    @php
                        // No min-amount column exists on saving_schemes; desktop shows
                        // category + interest rate, so mirror that for the subtitle.
                        $mSub = trim(($mScheme->category?->name_en ?? '').' · '.$mScheme->interest_rate.'%', ' ·');
                        $mVariant = match ($mScheme->status) {
                            'active' => 'success',
                            'closed' => 'danger',
                            default => 'info',
                        };
                    @endphp
                    <x-admin.mobile.list-row
                        :href="$canUpdate ? route('admin.saving-schemes.edit', $mScheme) : null"
                        :title="$mScheme->name_en"
                        :subtitle="$mSub"
                        :status="$mVariant"
                        :status-label="__('saving_schemes.status.'.$mScheme->status)" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-piggy-bank text-3xl"></i>
                    <p class="text-sm">{{ __('saving_schemes.public.empty') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    @if ($canCreate)
        <x-admin.mobile.fab :href="route('admin.saving-schemes.create')" icon="plus" :label="__('saving_schemes.create_scheme')" class="md:hidden" />
    @endif

    {{-- DESKTOP (md+): toolbar, filters, table --}}
    <div class="hidden md:block space-y-4">
    <div class="admin-toolbar flex flex-wrap items-center gap-3 border-b border-border pb-3">
        <input type="search" wire:model.live.debounce.300ms="search"
            placeholder="{{ __('Search') }}" class="w-72 border border-border px-3 py-1.5 text-sm">
        <x-admin.select wire:model.live="status" class="border border-border px-3 py-1.5 text-sm">
            <option value="">{{ __('saving_schemes.public.all') }}</option>
            <option value="draft">{{ __('saving_schemes.status.draft') }}</option>
            <option value="active">{{ __('saving_schemes.status.active') }}</option>
            <option value="closed">{{ __('saving_schemes.status.closed') }}</option>
        </x-admin.select>
        <x-admin.select wire:model.live="categoryId" class="border border-border px-3 py-1.5 text-sm">
            <option value="">{{ __('saving_schemes.public.all') }}</option>
            @foreach ($categories as $c)
                <option value="{{ $c->id }}">{{ $c->name_en }} / {{ $c->name_ne }}</option>
            @endforeach
        </x-admin.select>
        @if ($canCreate)
            <a href="{{ route('admin.saving-schemes.create') }}"
                class="ml-auto inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90">
                <x-icon name="plus" class="h-4 w-4 text-white" />
                {{ __('saving_schemes.create_scheme') }}
            </a>
        @endif
    </div>

    <div wire:loading.delay class="flex items-center gap-2 py-2 text-xs text-text-muted">
        <i class="ph ph-circle-notch animate-spin"></i>
        {{ __('Loading…') }}
    </div>

    <table class="admin-table--cards w-full text-sm text-text">
        <thead class="border-b border-border">
            <tr class="text-left text-text-muted">
                <th class="py-2">{{ __('saving_schemes.fields.name_en') }}</th>
                <th>{{ __('saving_schemes.fields.category') }}</th>
                <th>{{ __('saving_schemes.fields.interest_rate') }}</th>
                <th>{{ __('saving_schemes.fields.status') }}</th>
                <th>{{ __('saving_schemes.fields.is_published') }}</th>
                <th class="text-right"></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($schemes as $scheme)
                <tr class="border-b border-border">
                    <td data-label="{{ __('saving_schemes.fields.name_en') }}" class="py-2 text-text">{{ $scheme->name_en }}<div class="text-text-muted">{{ $scheme->name_ne }}</div></td>
                    <td data-label="{{ __('saving_schemes.fields.category') }}" class="text-text-muted">{{ $scheme->category?->name_en }}</td>
                    <td data-label="{{ __('saving_schemes.fields.interest_rate') }}" class="text-text">{{ $scheme->interest_rate }}%</td>
                    <td data-label="{{ __('saving_schemes.fields.status') }}" class="text-text-muted">{{ __('saving_schemes.status.'.$scheme->status) }}</td>
                    <td data-label="{{ __('saving_schemes.fields.is_published') }}" class="text-text-muted">{{ $scheme->is_published ? '✓' : '—' }}</td>
                    <td data-actions class="text-right">
                        @if ($canUpdate)
                            <a href="{{ route('admin.saving-schemes.edit', $scheme) }}" class="text-brand-primary hover:underline">{{ __('Edit') }}</a>
                        @endif
                        @if ($canDelete)
                            <button type="button" class="ml-3 text-red-600 hover:underline"
                                wire:click="delete({{ $scheme->id }})"
                                wire:confirm="{{ __('Delete this scheme?') }}">{{ __('Delete') }}</button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-4 text-text-muted">{{ __('saving_schemes.public.empty') }}</td></tr>
            @endforelse
        </tbody>
    </table>
    </div>{{-- /desktop --}}

    <div>{{ $schemes->links() }}</div>
</div>
