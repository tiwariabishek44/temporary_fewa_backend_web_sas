<div class="space-y-8 p-4" data-med-settings>
    {{-- Trade roles missing → every gate below is dead, however this page looks.
         The four rows are rendered from constants, so without this strip the
         matrix would look perfectly healthy over a feature that denies
         everything. --}}
    @if ($missingTradeRoles !== [])
        <div data-med-trade-roles-missing
            class="border-l-4 border-status-warning bg-status-warning/10 px-4 py-3 text-sm text-text">
            <p class="font-semibold">{{ __('Trade roles are not set up in the business directory.') }}</p>
            <p class="mt-1 text-text-muted">
                {{ __('Missing: :roles. A business gets its capabilities from its category, so until these exist no business holds any of them and every setting below has no effect — whatever it says.', [
                    'roles' => implode(', ', $missingTradeRoles),
                ]) }}
            </p>
            <p class="mt-1 text-text-muted">
                {{ __('They are seeded automatically when the tenant migrations run. If this persists after a deploy, that seeding did not reach this tenant.') }}
            </p>
        </div>
    @endif

    {{-- Grants persisted against a slug the reader refuses to honour (`others`, a
         deleted/deactivated category, or one injected by tampering). They are inert
         — the reader denies every one — but this page renders no row for them, so
         without this strip the grant would be invisible AND unremovable through the
         UI. Saving rewrites the rows without them. --}}
    @if ($staleGrants !== [])
        <div data-med-stale-grants
            class="border-l-4 border-status-warning bg-status-warning/10 px-4 py-3 text-sm text-text">
            <p class="font-semibold">{{ __('Ignored grants found in the stored settings.') }}</p>
            <p class="mt-1 text-text-muted">
                {{ __('These categories are granted in the saved settings but are not grantable, so they are ignored: :slugs. `others` is the fallback that de-categorised listings fall into and can never hold capabilities; the rest are categories that no longer exist or are inactive.', [
                    'slugs' => implode(', ', $staleGrants),
                ]) }}
            </p>
            <p class="mt-1 text-text-muted">
                {{ __('Nothing is granted by them today. Press Save to remove them from the stored settings.') }}
            </p>
        </div>
    @endif

    {{-- 1 ── Capability matrix (spec §7.1) ───────────────────────────────── --}}
    <section>
        <h2 class="text-sm font-semibold text-text">{{ __('Capabilities') }}</h2>
        <p class="mt-1 text-xs text-text-muted">
            {{ __('What each kind of business may contribute to the catalog.') }}
        </p>

        <div class="mt-3 overflow-x-auto border border-border">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('Business category') }}</th>
                        @foreach ($capabilityKeys as $cap)
                            <th class="px-4 py-3 text-center">{{ $capabilityLabels[$cap] }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @foreach ($categories as $slug => $label)
                        <tr>
                            <td class="px-4 py-3 text-text">{{ $label }}</td>
                            @foreach ($capabilityKeys as $cap)
                                <td class="px-4 py-3 text-center">
                                    <input type="checkbox"
                                        wire:model="capabilities.{{ $slug }}.{{ $cap }}"
                                        data-cap="{{ $slug }}.{{ $cap }}"
                                        aria-label="{{ $label }} — {{ $capabilityLabels[$cap] }}"
                                        class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    {{-- 2 ── Moderation (spec §7.2) ──────────────────────────────────────── --}}
    <section>
        <h2 class="text-sm font-semibold text-text">{{ __('Moderation') }}</h2>
        <p class="mt-1 text-xs text-text-muted">
            {{ __('Whether a contribution waits in the queue or publishes instantly.') }}
        </p>

        <div class="mt-3 space-y-3 border border-border p-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <label for="mod-brand-submissions" class="text-sm text-text">{{ __('Brand submissions') }}</label>
                <select id="mod-brand-submissions" wire:model="moderation.brand_submissions"
                    class="border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="queue">{{ __('Queue for approval') }}</option>
                    <option value="instant">{{ __('Publish instantly') }}</option>
                </select>
            </div>
            @error('moderation.brand_submissions')
                <p class="text-xs text-status-danger">{{ $message }}</p>
            @enderror

            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3">
                <span class="text-sm text-text">{{ __('Company claims') }}</span>
                <span class="bg-surface-alt px-3 py-2 text-sm text-text-muted">
                    {{ __('Always queued') }}
                </span>
            </div>

            <div class="border-t border-border pt-3">
                <p class="text-sm text-text">{{ __('Medicine claims, per business category') }}</p>
                <div class="mt-2 space-y-2">
                    @foreach ($categories as $slug => $label)
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <label for="mod-claim-{{ $slug }}" class="text-sm text-text-muted">{{ $label }}</label>
                            <select id="mod-claim-{{ $slug }}" wire:model="moderation.medicine_claims.{{ $slug }}"
                                class="border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                <option value="queue">{{ __('Queue for approval') }}</option>
                                <option value="instant">{{ __('Publish instantly') }}</option>
                            </select>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    {{-- 3 ── Public visibility (spec §7.3) ───────────────────────────────── --}}
    <section>
        <h2 class="text-sm font-semibold text-text">{{ __('Public visibility') }}</h2>
        <p class="mt-1 text-xs text-text-muted">
            {{ __('What a visitor who is not logged in can see.') }}
        </p>

        <div class="mt-3 space-y-3 border border-border p-4">
            @foreach ($visibilityLabels as $key => $label)
                <label class="flex items-center gap-3 text-sm text-text">
                    <input type="checkbox" wire:model="visibility.{{ $key }}"
                        data-visibility="{{ $key }}"
                        class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                    {{ $label }}
                </label>
            @endforeach
        </div>
    </section>

    {{-- 4 ── Communication matrix (spec §7.4) ────────────────────────────── --}}
    <section>
        <h2 class="text-sm font-semibold text-text">{{ __('Communication') }}</h2>
        <p class="mt-1 text-xs text-text-muted">
            {{ __('Who may start a chat with whom. Rows send, columns receive.') }}
        </p>

        <div class="mt-3 overflow-x-auto border border-border">
            <table class="min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('Sender → recipient') }}</th>
                        @foreach ($categories as $label)
                            <th class="px-4 py-3 text-center">{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @foreach ($categories as $sender => $senderLabel)
                        <tr>
                            <td class="px-4 py-3 text-text">{{ $senderLabel }}</td>
                            @foreach ($categories as $recipient => $recipientLabel)
                                <td class="px-4 py-3 text-center">
                                    @if ($sender === $recipient)
                                        <span class="text-text-muted">&mdash;</span>
                                    @else
                                        <input type="checkbox"
                                            wire:model="communication.{{ $sender }}.{{ $recipient }}"
                                            data-comm="{{ $sender }}.{{ $recipient }}"
                                            aria-label="{{ $senderLabel }} → {{ $recipientLabel }}"
                                            class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    {{-- 5 ── Catalog defaults (spec §7.5) ────────────────────────────────── --}}
    <section>
        <h2 class="text-sm font-semibold text-text">{{ __('Catalog defaults') }}</h2>
        <p class="mt-1 text-xs text-text-muted">
            {{ __('Defaults applied to the add-brand form.') }}
        </p>

        <div class="mt-3 space-y-4 border border-border p-4">
            <div>
                <p class="text-sm text-text">{{ __('Price tiers shown by default') }}</p>
                <p class="text-xs text-text-muted">{{ __('MRP is compulsory on every brand and is always shown.') }}</p>
                <div class="mt-2 flex flex-wrap gap-4">
                    @foreach ($priceTiers as $tier)
                        <label class="flex items-center gap-2 text-sm text-text">
                            <input type="checkbox" value="{{ $tier }}"
                                wire:model="catalogDefaults.default_price_tiers"
                                data-tier="{{ $tier }}"
                                @disabled($tier === 'mrp')
                                class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                            {{ ucfirst($tier) }}
                        </label>
                    @endforeach
                </div>
                @error('catalogDefaults.default_price_tiers.*')
                    <p class="mt-1 text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>

            <label class="flex items-center gap-3 border-t border-border pt-4 text-sm text-text">
                <input type="checkbox" wire:model="catalogDefaults.members_may_propose_companies"
                    data-catalog-default="members_may_propose_companies"
                    class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                {{ __('Members may propose a new company while submitting a brand') }}
            </label>

            <label class="flex items-center gap-3 text-sm text-text">
                <input type="checkbox" wire:model="catalogDefaults.require_generic_on_submission"
                    data-catalog-default="require_generic_on_submission"
                    class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary/40">
                {{ __('A generic is required on member brand submissions') }}
            </label>
        </div>
    </section>

    {{-- Actions --}}
    <div class="flex items-center justify-end gap-2 border-t border-border pt-4">
        <button type="button" wire:click="resetToDefaults"
            class="border border-border bg-white px-4 py-2 text-sm font-medium text-text-muted transition hover:bg-surface-alt">
            {{ __('Reset to defaults') }}
        </button>
        <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save"
            class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary/90 disabled:cursor-wait disabled:opacity-75">
            <x-loading.button-spinner target="save" />
            {{ __('Save settings') }}
        </button>
    </div>
</div>
