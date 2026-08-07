@extends('layouts.public')

@section('title', $member->user?->name ?? __('members.public.member'))

@php
    use App\Support\Members\MemberBusinessListingResolver;

    $locale = app()->getLocale();
    $name = $member->user?->name ?? __('members.directory.not_provided');
    $type = $member->membershipType
        ? ($locale === 'ne' && $member->membershipType->name_ne ? $member->membershipType->name_ne : $member->membershipType->name_en)
        : null;

    // Works for BOTH directory modules. The resolver owns the precedence (the
    // ncda_business_directory fork wins when enabled, else the legacy
    // business_directory module — see its docblock) and the module gate on the
    // link. Resolving `$member->user?->businessListing` inline here is what made
    // NCDA member profiles lose their business card the moment the legacy module
    // was uninstalled, so keep this delegating.
    $listing = MemberBusinessListingResolver::listingFor($member->user);
    $businessUrl = MemberBusinessListingResolver::urlFor($listing);
    $hasBusiness = $listing !== null;
@endphp

@push('head')
<script type="application/ld+json">{!! json_encode($jsonLd, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush

@section('content')
<div class="bg-surface py-6">
    <x-public.profile-header
        :cover="null"
        :avatar="$member->profilePhotoUrl()"
        avatar-shape="circle"
        :name="$name"
        :breadcrumbs="[
            ['label' => __('members.public.breadcrumb_home'), 'url' => route('public.home')],
            ['label' => __('members.public.breadcrumb_members'), 'url' => route('public.members')],
            ['label' => $name],
        ]">
        <x-slot:subtitle>
            @if ($type)
                <span class="text-sm font-medium text-brand-primary">{{ $type }}</span>
            @endif
        </x-slot:subtitle>
        <x-slot:meta>
            @if ($member->member_code)
                <span>{{ __('members.public.member_code') }}: <span class="text-text">{{ $member->member_code }}</span></span>
            @endif
            <span>{{ $member->is_active ? __('members.public.active') : __('members.public.inactive') }}</span>
            @if ($member->created_at)
                <span>{{ __('members.public.member_since') }} {{ $member->created_at->format('Y') }}</span>
            @endif
        </x-slot:meta>
        <x-slot:actions>
            @if ($businessUrl)
                <a href="{{ $businessUrl }}"
                   class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:opacity-90">
                    {{ __('members.public.view_business') }}
                </a>
            @endif
        </x-slot:actions>
    </x-public.profile-header>

    <div class="mx-auto mt-6 max-w-4xl space-y-6 px-4">
        <section class="card border border-border p-6">
            <h2 class="text-lg font-bold text-text">{{ __('members.public.membership') }}</h2>
            <dl class="mt-4 grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-text-muted">{{ __('members.public.member_code') }}</dt>
                    <dd class="text-text">{{ $member->member_code ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-text-muted">{{ __('members.public.status') }}</dt>
                    <dd class="text-text">{{ $member->is_active ? __('members.public.active') : __('members.public.inactive') }}</dd>
                </div>
                @if ($type)
                    <div>
                        <dt class="text-text-muted">{{ __('members.public.membership_type') }}</dt>
                        <dd class="text-text">{{ $type }}</dd>
                    </div>
                @endif
                <div>
                    <dt class="text-text-muted">{{ __('members.public.member_since') }}</dt>
                    <dd class="text-text">{{ $member->created_at?->format('Y') ?? '—' }}</dd>
                </div>
            </dl>
        </section>

        @if ($hasBusiness)
            <section class="card border border-border p-6">
                <h2 class="text-lg font-bold text-text">{{ __('members.public.business') }}</h2>
                <p class="mt-3 text-sm">
                    @if ($businessUrl)
                        <a href="{{ $businessUrl }}"
                           class="font-semibold text-brand-primary hover:underline">{{ $listing->business_name }}</a>
                    @else
                        <span class="font-semibold text-text">{{ $listing->business_name }}</span>
                    @endif
                </p>
            </section>
        @endif
    </div>
</div>
@endsection
