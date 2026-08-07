<div class="max-w-xl space-y-4">
    <div class="border border-border bg-surface p-6 space-y-3">
        <h2 class="text-lg font-semibold text-text">
            {{ __('ncda_business_directory.member.blocked_title') }}
        </h2>
        <p class="text-sm text-text-muted">
            {{ __('ncda_business_directory.member.blocked_body') }}
        </p>
        <a href="{{ route('dashboard.profile.index') }}"
           data-testid="apply-membership-cta"
           class="inline-flex items-center gap-1.5 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            <i class="ph ph-arrow-right"></i>
            {{ __('ncda_business_directory.member.blocked_cta') }}
        </a>
    </div>
</div>
