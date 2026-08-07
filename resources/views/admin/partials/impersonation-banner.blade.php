@php
    $impersonation = session('impersonation');
@endphp

@if (is_array($impersonation) && isset($impersonation['log_id']))
    @php
        $tenantName = optional(\App\Models\Tenant::on('central')->find($impersonation['tenant_id']))->name
            ?? $impersonation['tenant_id'];
    @endphp
    <div role="alert" class="sticky top-0 z-[100] border-b border-status-warning bg-status-warning/10 text-text shadow">
        <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-2 text-sm">
            <div class="flex items-center gap-2 font-medium text-status-warning">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 flex-shrink-0" viewBox="0 0 24 24" fill="currentColor">
                    <path d="M12 2L1 21h22L12 2zm0 4l8 14H4l8-14zm-1 5h2v5h-2v-5zm0 6h2v2h-2v-2z"/>
                </svg>
                <span class="text-text">
                    Impersonating <span class="font-semibold">{{ $tenantName }}</span>
                    <span class="text-text-muted">&middot; password &amp; RBAC changes are blocked.</span>
                </span>
            </div>
            <form method="POST" action="{{ route('admin.impersonate.end') }}">
                @csrf
                <button type="submit" class="bg-status-warning px-3 py-1 text-xs font-semibold text-white transition hover:bg-status-warning/90">
                    Return to Superadmin
                </button>
            </form>
        </div>
    </div>
@endif
