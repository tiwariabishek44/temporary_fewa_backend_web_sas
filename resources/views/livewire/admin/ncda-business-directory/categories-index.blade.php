@section('title', __('ncda_business_directory.admin.categories_title'))

<div class="space-y-6">
    @if (session('ok'))
        <div class="border-l-4 border-status-success bg-status-success/10 px-4 py-3 text-sm text-status-success">
            {{ session('ok') }}
        </div>
    @endif
    @if (session('error'))
        <div class="border-l-4 border-status-danger bg-status-danger/10 px-4 py-3 text-sm text-status-danger">
            {{ session('error') }}
        </div>
    @endif

    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search
            wire:model.live.debounce.300ms="search"
            :placeholder="__('ncda_business_directory.admin.categories_search_placeholder')"
            class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count category|:count categories', $categories->total(), ['count' => $categories->total()]) }}</div>

        @if ($categories->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($categories as $mCat)
                    @php
                        $mCatVariant = $mCat->is_active ? 'success' : 'muted';
                        $mCatStatusLabel = $mCat->is_active
                            ? __('ncda_business_directory.admin.categories_status_active')
                            : __('ncda_business_directory.admin.categories_status_inactive');
                        $mCatSub = $mCat->slug ?? null;
                    @endphp
                    <x-admin.mobile.list-row
                        :title="$mCat->name_en"
                        :subtitle="$mCatSub"
                        :avatar-url="null"
                        :status="$mCatVariant"
                        :status-label="$mCatStatusLabel" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-folders text-3xl"></i>
                    <p class="text-sm">{{ __('ncda_business_directory.admin.categories_empty') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): full table --}}
    <div class="hidden md:block">
    <div class="border border-border bg-white shadow-sm">
        <x-ncda-business-directory.admin-tabs active="categories" />

        <div class="flex flex-wrap items-center justify-between gap-3 px-3 py-2">
            <div>
                <h2 class="text-sm font-semibold text-text">{{ __('ncda_business_directory.admin.categories_title') }}</h2>
                <p class="text-xs text-text-muted">{{ __('ncda_business_directory.admin.categories_subtitle') }}</p>
            </div>
            @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'ncda_business_directory.categories.manage'))
                <button type="button" wire:click="openCreate"
                        class="inline-flex items-center gap-1 bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white hover:opacity-90"
                        data-testid="add-category-button">
                    <i class="ph ph-plus"></i>
                    {{ __('ncda_business_directory.admin.categories_add_button') }}
                </button>
            @endif
        </div>

        <div class="border-t border-border"></div>

        <div class="flex flex-wrap items-end justify-end gap-3 px-3 py-2">
            <span wire:loading wire:target="search,gotoPage,nextPage,previousPage" class="text-xs text-text-muted">{{ __('Loading…') }}</span>
            <input type="search" wire:model.live.debounce.300ms="search"
                   placeholder="{{ __('ncda_business_directory.admin.categories_search_placeholder') }}"
                   class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-72">
        </div>

        <div class="border-t border-border"></div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('ncda_business_directory.admin.categories_table_name_en') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('ncda_business_directory.admin.categories_table_name_ne') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('ncda_business_directory.admin.categories_table_slug') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('ncda_business_directory.admin.categories_table_status') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($categories as $c)
                        <tr class="hover:bg-surface-alt/50" data-testid="category-row-{{ $c->id }}">
                            <td class="px-4 py-3 text-text">{{ $c->name_en }}</td>
                            <td class="px-4 py-3 text-text-muted">{{ $c->name_ne }}</td>
                            <td class="px-4 py-3 text-text-muted">{{ $c->slug }}</td>
                            <td class="px-4 py-3">
                                @if ($c->is_active)
                                    <span class="inline-flex items-center bg-status-success/10 px-2 py-0.5 text-xs font-semibold text-status-success">
                                        {{ __('ncda_business_directory.admin.categories_status_active') }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center bg-surface-alt px-2 py-0.5 text-xs font-semibold text-text-muted">
                                        {{ __('ncda_business_directory.admin.categories_status_inactive') }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right space-x-2">
                                @if (\App\Support\Permissions\PermissionHelper::adminCan(auth('admin')->user(), 'ncda_business_directory.categories.manage'))
                                    <button type="button" wire:click="openEdit({{ $c->id }})"
                                            class="text-brand-primary hover:underline">{{ __('ncda_business_directory.admin.edit') }}</button>
                                    <button type="button" wire:click="toggleActive({{ $c->id }})"
                                            class="text-text-muted hover:underline">
                                        {{ $c->is_active ? __('ncda_business_directory.admin.categories_status_inactive') : __('ncda_business_directory.admin.categories_status_active') }}
                                    </button>
                                    <button type="button" wire:click="delete({{ $c->id }})"
                                            class="text-status-danger hover:underline"
                                            wire:confirm="{{ __('ncda_business_directory.admin.delete') }}?">
                                        {{ __('ncda_business_directory.admin.delete') }}
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <x-admin.empty-state icon="ph-folders" :title="__('ncda_business_directory.admin.categories_empty')" description="Create your first business directory category." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    </div>
    </div>{{-- /desktop --}}

    @if ($categories->hasPages())
        <div class="border-t border-border px-4 py-3">
            {{ $categories->links() }}
        </div>
    @endif

    @if ($showForm)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40" role="dialog" aria-modal="true" aria-labelledby="ncda-business-directory-category-form-title">
            <div class="w-full max-w-md border border-border bg-white shadow-lg">
                <div class="border-b border-border px-4 py-3">
                    <h3 id="ncda-business-directory-category-form-title" class="text-sm font-semibold text-text">
                        {{ $editingId ? __('ncda_business_directory.admin.categories_edit_title') : __('ncda_business_directory.admin.categories_add_button') }}
                    </h3>
                </div>
                <form wire:submit.prevent="save" class="space-y-3 px-4 py-3">
                    <div>
                        <label class="block text-sm font-medium" for="name_en">{{ __('ncda_business_directory.admin.categories_field_name_en') }}</label>
                        <input id="name_en" type="text" wire:model.defer="name_en" maxlength="120"
                               class="w-full border border-border bg-surface px-3 py-1.5 text-sm">
                        @error('name_en') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium" for="name_ne">{{ __('ncda_business_directory.admin.categories_field_name_ne') }}</label>
                        <input id="name_ne" type="text" wire:model.defer="name_ne" maxlength="120"
                               class="w-full border border-border bg-surface px-3 py-1.5 text-sm">
                        @error('name_ne') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                    </div>
                    @if ($koActive)
                        <div>
                            <label class="block text-sm font-medium" for="name_ko">{{ __('ncda_business_directory.admin.categories_field_name_ko') }}</label>
                            <input id="name_ko" type="text" wire:model.defer="name_ko" maxlength="120"
                                   class="w-full border border-border bg-surface px-3 py-1.5 text-sm">
                            @error('name_ko') <p class="text-error text-sm mt-1">{{ $message }}</p> @enderror
                        </div>
                    @endif
                    <label class="flex items-center gap-2">
                        <input type="checkbox" wire:model="is_active" class="size-4 border-border">
                        <span class="text-sm">{{ __('ncda_business_directory.admin.categories_status_active') }}</span>
                    </label>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="closeForm"
                                class="border border-border bg-surface px-3 py-1.5 text-sm">
                            {{ __('ncda_business_directory.admin.cancel') }}
                        </button>
                        <button type="submit"
                                class="bg-brand-primary px-3 py-1.5 text-sm font-semibold text-white">
                            {{ __('ncda_business_directory.admin.save') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
