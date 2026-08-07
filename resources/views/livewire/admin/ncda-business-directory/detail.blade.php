<div class="space-y-6 max-w-4xl">
    @if (session('ok'))
        <div class="border-l-4 border-status-success bg-status-success/10 px-4 py-3 text-sm text-status-success">
            {{ session('ok') }}
        </div>
    @endif

    {{-- MOBILE (md:hidden): house style header --}}
    <x-admin.mobile.header
        :title="$listing->business_name"
        :eyebrow="__('Business Directory')"
        :eyebrow-href="route('admin.ncda-business-directory.index')" />

    {{-- Back link (desktop only) --}}
    <div class="hidden md:block">
        <a href="{{ route('admin.ncda-business-directory.index') }}"
           class="inline-flex items-center gap-1 text-xs font-semibold text-brand-primary hover:underline">
            <i class="ph ph-arrow-left"></i>
            {{ __('ncda_business_directory.admin.back_to_list') ?? 'Back to listings' }}
        </a>
    </div>

    {{-- Header card --}}
    <div class="border border-border bg-surface p-5 space-y-2">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="hidden md:block text-xl font-semibold text-text">{{ $listing->business_name }}</h1>
                <p class="text-sm text-text-muted">{{ $listing->phone_primary }}</p>
                @if ($listing->user)
                    <p class="text-sm text-text-muted">
                        {{ $listing->user->name }} ·
                        <a href="mailto:{{ $listing->user->email }}" class="hover:text-brand-primary hover:underline">{{ $listing->user->email }}</a>
                    </p>
                @endif
                <p class="text-sm text-text-muted">
                    {{ __('ncda_business_directory.member.field_category') }}:
                    {{ $listing->category?->name_en ?? '—' }}
                </p>
            </div>
            @php
                $badgeClass = match ($listing->status) {
                    'active'   => 'bg-status-success/10 text-status-success',
                    'pending'  => 'bg-status-warning/10 text-status-warning',
                    'rejected' => 'bg-status-danger/10 text-status-danger',
                    'unlisted' => 'bg-surface-alt text-text-muted',
                    default    => 'bg-surface-alt text-text-muted',
                };
            @endphp
            <span class="inline-flex items-center px-2.5 py-1 text-xs font-semibold {{ $badgeClass }}"
                  data-testid="listing-status-badge">
                {{ __('ncda_business_directory.admin.status_'.$listing->status) }}
            </span>
        </div>

        @if ($listing->isUnlisted() && $listing->unlistedBy)
            <p class="text-xs text-text-muted">
                {{ __('ncda_business_directory.admin.unlisted_by', ['name' => $listing->unlistedBy->name, 'date' => $listing->unlisted_at?->diffForHumans()]) }}
            </p>
        @endif
        @if ($listing->isActive() && $listing->approvedBy)
            <p class="text-xs text-text-muted">
                {{ __('ncda_business_directory.admin.approved_by', ['name' => $listing->approvedBy->name, 'date' => $listing->approved_at?->diffForHumans()]) }}
            </p>
        @endif
    </div>

    {{-- Location + GPS --}}
    <div class="grid gap-4 md:grid-cols-2">
        <div class="border border-border bg-surface p-4 space-y-1">
            <h2 class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                {{ __('ncda_business_directory.admin.location_label') }}
            </h2>
            <p class="text-sm text-text">
                {{ $listing->province?->name_en }} ·
                {{ $listing->district?->name_en }} ·
                {{ $listing->localLevel?->name_en }}
            </p>
        </div>
        @if ($listing->gps_lat && $listing->gps_lng)
            <div class="border border-border bg-surface p-4 space-y-2">
                <h2 class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                    {{ __('ncda_business_directory.fields.gps') }}
                </h2>
                <p class="text-sm text-text">{{ $listing->gps_lat }}, {{ $listing->gps_lng }}</p>
                {{-- Show the coordinate on a map, not just as two floats. --}}
                <x-admin.gps-map :lat="$listing->gps_lat" :lng="$listing->gps_lng" height="h-56" />
            </div>
        @endif
    </div>

    {{-- Custom fields --}}
    @if ($listing->fieldValues->isNotEmpty())
        <div class="border border-border bg-surface p-5 space-y-3">
            <h2 class="text-xs font-semibold uppercase tracking-wide text-text-muted">
                {{ __('ncda_business_directory.admin.custom_fields') }}
            </h2>
            <dl class="grid gap-4 md:grid-cols-2">
                @foreach ($listing->fieldValues as $fv)
                    @continue ($fv->definition === null)
                    <div>
                        <dt class="text-xs font-semibold text-text">
                            {{ $fv->definition->label_en }}
                            @if (! $fv->definition->is_public)
                                <span class="ml-1 text-[10px] font-normal text-text-muted">
                                    ({{ __('ncda_business_directory.admin.private_field') }})
                                </span>
                            @endif
                        </dt>
                        <dd class="mt-0.5 text-sm text-text">
                            @switch ($fv->definition->type)
                                @case ('image')
                                    @if ($fv->value_image_path)
                                        <img src="{{ asset('storage/'.$fv->value_image_path) }}"
                                             class="mt-1 max-w-xs border border-border"
                                             alt="{{ $fv->definition->label_en }}">
                                    @endif
                                    @break
                                @case ('number')
                                    {{ $fv->value_number }}
                                    @break
                                @default
                                    {{ $fv->value_text ?: '—' }}
                            @endswitch
                        </dd>
                    </div>
                @endforeach
            </dl>
        </div>
    @endif

    {{-- Moderation action bar (status-aware) --}}
    <div class="border border-border bg-surface p-5 space-y-4" data-testid="moderation-action-bar">
        @if ($listing->isPending())
            <div class="space-y-3">
                <h2 class="text-sm font-semibold text-text">{{ __('ncda_business_directory.admin.pending_review') }}</h2>
                <p class="text-sm text-text-muted">{{ __('ncda_business_directory.admin.pending_help') }}</p>

                <button wire:click="approve"
                        data-testid="approve-button"
                        onclick="return confirm('{{ __('ncda_business_directory.admin.approve_confirm') }}')"
                        class="inline-flex items-center gap-1.5 bg-status-success px-3 py-1.5 text-xs font-semibold text-white hover:bg-status-success/90 focus:outline-none focus:ring-2 focus:ring-status-success/40">
                    <i class="ph ph-check"></i>
                    {{ __('ncda_business_directory.admin.approve_action') }}
                </button>

                <div class="space-y-1 pt-3 border-t border-border">
                    <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">
                        {{ __('ncda_business_directory.admin.reject_reason_label') }}
                    </label>
                    <textarea wire:model="rejectReason"
                              data-testid="reject-reason"
                              rows="3"
                              placeholder="{{ __('ncda_business_directory.admin.reject_reason_placeholder') }}"
                              class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                    @error('rejectReason')
                        <span class="text-xs text-status-danger">{{ $message }}</span>
                    @enderror
                    <div>
                        <button wire:click="reject"
                                data-testid="reject-button"
                                onclick="return confirm('{{ __('ncda_business_directory.admin.reject_confirm') }}')"
                                class="inline-flex items-center gap-1.5 bg-status-danger px-3 py-1.5 text-xs font-semibold text-white hover:bg-status-danger/90 focus:outline-none focus:ring-2 focus:ring-status-danger/40">
                            <i class="ph ph-x"></i>
                            {{ __('ncda_business_directory.admin.reject_action') }}
                        </button>
                    </div>
                </div>
            </div>

        @elseif ($listing->isActive())
            <div class="space-y-3">
                <h2 class="text-sm font-semibold text-text">{{ __('ncda_business_directory.admin.unlist_action') }}</h2>
                <p class="text-sm text-text-muted">{{ __('ncda_business_directory.admin.unlist_help') }}</p>
                <textarea wire:model="unlistReason"
                          data-testid="unlist-reason"
                          rows="3"
                          placeholder="{{ __('ncda_business_directory.admin.unlist_reason_placeholder') }}"
                          class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                @error('unlistReason')
                    <span class="text-xs text-status-danger">{{ $message }}</span>
                @enderror
                <button wire:click="unlist"
                        data-testid="unlist-button"
                        onclick="return confirm('{{ __('ncda_business_directory.admin.unlist_confirm') }}')"
                        class="inline-flex items-center gap-1.5 bg-status-warning px-3 py-1.5 text-xs font-semibold text-white hover:bg-status-warning/90 focus:outline-none focus:ring-2 focus:ring-status-warning/40">
                    <i class="ph ph-eye-slash"></i>
                    {{ __('ncda_business_directory.admin.unlist_action') }}
                </button>
            </div>

        @elseif ($listing->isRejected())
            <div class="space-y-2">
                <h2 class="text-sm font-semibold text-text">{{ __('ncda_business_directory.admin.rejected_state') }}</h2>
                @if ($listing->reject_reason)
                    <div class="bg-status-danger/10 border-l-4 border-status-danger px-3 py-2 text-sm text-status-danger">
                        <strong>{{ __('ncda_business_directory.admin.reject_reason_label') }}:</strong>
                        {{ $listing->reject_reason }}
                    </div>
                @endif
                <p class="text-sm text-text-muted">{{ __('ncda_business_directory.admin.rejected_help') }}</p>
            </div>

        @elseif ($listing->isUnlisted())
            <div class="space-y-3">
                <h2 class="text-sm font-semibold text-text">{{ __('ncda_business_directory.admin.unlisted_state') }}</h2>
                @if ($listing->unlist_reason)
                    <div class="bg-surface-alt border-l-4 border-border px-3 py-2 text-sm text-text-muted">
                        <strong>{{ __('ncda_business_directory.admin.unlist_reason_label') }}:</strong>
                        {{ $listing->unlist_reason }}
                    </div>
                @endif
                <button wire:click="relist"
                        data-testid="relist-button"
                        class="inline-flex items-center gap-1.5 bg-status-success px-3 py-1.5 text-xs font-semibold text-white hover:bg-status-success/90 focus:outline-none focus:ring-2 focus:ring-status-success/40">
                    <i class="ph ph-arrow-counter-clockwise"></i>
                    {{ __('ncda_business_directory.admin.relist_action') }}
                </button>
            </div>
        @endif
    </div>
</div>
