<div class="space-y-4 max-w-3xl">
    {{-- MOBILE (md:hidden): house style header --}}
    <x-admin.mobile.header
        :title="$professional->full_name"
        :eyebrow="__('professionals.professionals')"
        :eyebrow-href="route('admin.professionals.index')">
        <p class="mt-1 text-sm text-text-muted">{{ $professional->category->name_en }} · {{ $professional->license_number }}</p>
        @php
            $mVariant = match ($professional->status) {
                'approved' => 'success',
                'rejected' => 'danger',
                default => 'info',
            };
        @endphp
        <span class="am-status am-status--{{ $mVariant }} mt-3"><span class="am-status__dot"></span>{{ ucfirst($professional->status) }}</span>
    </x-admin.mobile.header>

    {{-- DESKTOP (md+): header --}}
    <div class="hidden md:flex items-center justify-between">
        <div>
            <h1 class="text-xl font-semibold text-text">{{ $professional->full_name }}</h1>
            <p class="text-sm text-text-muted">{{ $professional->category->name_en }} · {{ $professional->license_number }}</p>
        </div>
        <span class="px-3 py-1 text-xs uppercase border border-border">{{ $professional->status }}</span>
    </div>

    {{-- Detail: single column on mobile, two columns on desktop; card chrome md:-only. --}}
    <dl class="grid grid-cols-1 md:grid-cols-2 gap-4 md:border md:border-border md:p-6 md:bg-white text-sm">
        <div><dt class="text-text-muted">Email</dt><dd class="text-text">{{ $professional->email }}</dd></div>
        <div><dt class="text-text-muted">Phone</dt><dd class="text-text">{{ $professional->phone ?? '—' }}</dd></div>
        <div><dt class="text-text-muted">Address</dt><dd class="text-text">{{ $professional->address ?? '—' }}</dd></div>
        <div><dt class="text-text-muted">City / District</dt><dd class="text-text">{{ $professional->city ?? '—' }} / {{ $professional->district ?? '—' }}</dd></div>
        @foreach (($professional->custom_fields ?? []) as $key => $value)
            <div><dt class="text-text-muted">{{ $key }}</dt><dd class="text-text">{{ is_array($value) ? implode(', ', $value) : $value }}</dd></div>
        @endforeach
        @if ($professional->status === 'rejected')
            <div class="md:col-span-2"><dt class="text-text-muted">Rejection reason</dt><dd class="text-text">{{ $professional->rejection_reason }}</dd></div>
        @endif
    </dl>

    @if (auth('admin')->user()?->hasPermission('professionals.approve'))
        <div class="flex flex-wrap gap-2">
            @if ($professional->status !== 'approved')
                <button wire:click="approve" class="bg-brand-primary text-white px-4 py-2">Approve</button>
            @endif
            @if ($professional->status !== 'rejected')
                <button wire:click="$set('showReject', true)" class="border border-border px-4 py-2 text-text">Reject</button>
            @endif
            <a href="{{ route('admin.professionals.edit', $professional->id) }}" class="border border-border px-4 py-2 text-text">Edit</a>
        </div>

        @if ($showReject)
            <div class="border border-border p-4 bg-white space-y-2">
                <textarea wire:model="rejectionReason" rows="3" class="w-full border border-border p-2" placeholder="Reason..."></textarea>
                @error('rejectionReason') <p class="text-status-danger text-xs">{{ $message }}</p> @enderror
                <div class="flex gap-2">
                    <button wire:click="reject" class="bg-status-danger text-white px-4 py-2">Confirm reject</button>
                    <button wire:click="$set('showReject', false)" class="text-text-muted">Cancel</button>
                </div>
            </div>
        @endif
    @endif
</div>
