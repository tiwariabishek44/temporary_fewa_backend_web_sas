@props(['active' => 'listings'])

<div class="flex items-center gap-4 border-b border-border px-3">
    <a href="{{ route('admin.ncda-business-directory.index') }}"
       class="inline-flex items-center px-1 py-2 text-sm font-semibold {{ $active === 'listings' ? 'border-b-2 border-brand-primary text-brand-primary' : 'text-text-muted hover:text-text' }}"
       data-testid="tab-listings">
        {{ __('ncda_business_directory.module_name') }}
    </a>
</div>
