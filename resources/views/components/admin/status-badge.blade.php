@props([
    'status' => 'draft',
    'label' => null,
])

@php
    // Map well-known publishing / workflow states to theme status tokens.
    // Sharp edges, no dark: variants — tenant admin convention.
    $map = [
        'published' => 'bg-status-success/10 text-status-success',
        'approved'  => 'bg-status-success/10 text-status-success',
        'active'    => 'bg-status-success/10 text-status-success',
        'live'      => 'bg-status-success/10 text-status-success',
        'completed' => 'bg-status-success/10 text-status-success',
        'pending'   => 'bg-status-warning/10 text-status-warning',
        'pending_review' => 'bg-status-warning/10 text-status-warning',
        'archived'  => 'bg-status-warning/10 text-status-warning',
        'expired'   => 'bg-status-warning/10 text-status-warning',
        'refunded'  => 'bg-status-warning/10 text-status-warning',
        'due_today' => 'bg-status-warning/10 text-status-warning',
        'rejected'  => 'bg-status-danger/10 text-status-danger',
        'overdue'   => 'bg-status-danger/10 text-status-danger',
        'scheduled' => 'bg-brand-primary/10 text-brand-primary',
        'running'   => 'bg-brand-primary/10 text-brand-primary',
        'upcoming'  => 'bg-brand-primary/10 text-brand-primary',
        'draft'     => 'bg-surface-alt text-text-muted',
        'inactive'  => 'bg-surface-alt text-text-muted',
    ];

    $classes = $map[$status] ?? 'bg-surface-alt text-text-muted';
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center px-2 py-1 text-xs font-semibold '.$classes]) }}>
    {{ $label ?? $slot }}
</span>
