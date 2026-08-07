<div class="space-y-4">
    @if (session('saving_schemes_status'))
        <div class="border border-border bg-white px-3 py-2 text-sm text-text-muted">{{ session('saving_schemes_status') }}</div>
    @endif
    @if (session('saving_schemes_error'))
        <div class="border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-700">{{ session('saving_schemes_error') }}</div>
    @endif

    {{-- MOBILE (md:hidden): house style grouped list --}}
    <div class="md:hidden">
        <div class="am-caption">{{ trans_choice(':count category|:count categories', $categories->count(), ['count' => $categories->count()]) }}</div>

        @if ($categories->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($categories as $mCategory)
                    @php
                        $mSub = trim(($mCategory->name_ne ?? '').' · '.trans_choice(':count scheme|:count schemes', $mCategory->schemes_count, ['count' => $mCategory->schemes_count]), ' ·');
                    @endphp
                    <x-admin.mobile.list-row
                        :href="$canUpdate ? route('admin.saving-schemes.categories.edit', $mCategory) : null"
                        :title="$mCategory->name_en"
                        :subtitle="$mSub"
                        :status="$mCategory->is_active ? 'success' : 'muted'"
                        :status-label="$mCategory->is_active ? __('saving_schemes.status.active') : __('Inactive')" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-folders text-3xl"></i>
                    <p class="text-sm">{{ __('saving_schemes.public.empty') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    @if ($canCreate)
        <x-admin.mobile.fab :href="route('admin.saving-schemes.categories.create')" icon="plus" :label="__('saving_schemes.create_category')" class="md:hidden" />
    @endif

    {{-- DESKTOP (md+): header + table --}}
    <div class="hidden md:block space-y-4">
    <div class="admin-toolbar flex items-center justify-between border-b border-border pb-3">
        <h2 class="text-sm font-semibold text-text">{{ __('saving_schemes.categories') }}</h2>
        @if ($canCreate)
            <a href="{{ route('admin.saving-schemes.categories.create') }}"
                class="inline-flex items-center gap-2 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white transition hover:bg-brand-primary/90">
                <x-icon name="plus" class="h-4 w-4 text-white" />
                {{ __('saving_schemes.create_category') }}
            </a>
        @endif
    </div>

    <table class="admin-table--cards w-full text-sm text-text">
        <thead class="border-b border-border">
            <tr class="text-left text-text-muted">
                <th class="py-2">{{ __('saving_schemes.fields.name_en') }}</th>
                <th>{{ __('saving_schemes.schemes') }}</th>
                <th>{{ __('saving_schemes.fields.position') }}</th>
                <th>{{ __('saving_schemes.fields.is_active') }}</th>
                <th class="text-right"></th>
            </tr>
        </thead>
        <tbody>
            @forelse ($categories as $category)
                <tr class="border-b border-border">
                    <td data-label="{{ __('saving_schemes.fields.name_en') }}" class="py-2 text-text">{{ $category->name_en }}<div class="text-text-muted">{{ $category->name_ne }}</div></td>
                    <td data-label="{{ __('saving_schemes.schemes') }}" class="text-text-muted">{{ $category->schemes_count }}</td>
                    <td data-label="{{ __('saving_schemes.fields.position') }}" class="text-text-muted">{{ $category->position }}</td>
                    <td data-label="{{ __('saving_schemes.fields.is_active') }}" class="text-text-muted">{{ $category->is_active ? '✓' : '—' }}</td>
                    <td data-actions class="text-right">
                        @if ($canUpdate)
                            <a href="{{ route('admin.saving-schemes.categories.edit', $category) }}" class="text-brand-primary hover:underline">{{ __('Edit') }}</a>
                        @endif
                        @if ($canDelete)
                            <button type="button" class="ml-3 text-red-600 hover:underline"
                                wire:click="delete({{ $category->id }})"
                                wire:confirm="{{ __('Delete this category?') }}">{{ __('Delete') }}</button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-4 text-text-muted">{{ __('saving_schemes.public.empty') }}</td></tr>
            @endforelse
        </tbody>
    </table>
    </div>{{-- /desktop --}}
</div>
