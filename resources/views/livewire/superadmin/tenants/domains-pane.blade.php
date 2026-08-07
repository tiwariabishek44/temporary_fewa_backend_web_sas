{{-- Superadmin Domains pane: a single-track state machine for linking ONE
     custom domain to this tenant. The platform subdomain at the top is
     read-only; the workflow card below changes shape based on $stage. --}}

<div class="space-y-4">
    @if (session()->has('domain-message'))
        <div class="rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-3 text-sm text-status-success">
            {{ session('domain-message') }}
        </div>
    @endif
    @if (session()->has('domain-error'))
        <div class="rounded-lg border border-rose-800 bg-rose-900/30 px-4 py-3 text-sm text-status-danger">
            {{ session('domain-error') }}
        </div>
    @endif

    {{-- Platform subdomain — always there, never edited from here. --}}
    <div class="rounded-lg border border-gray-800 bg-gray-900 p-5">
        <div class="flex items-start justify-between gap-4">
            <div class="min-w-0">
                <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-400">Platform URL</h3>
                <p class="mt-2 break-all font-mono text-base text-white">https://{{ $platformHost }}</p>
                <p class="mt-2 text-xs text-gray-500">
                    The tenant's permanent platform URL. Created during provisioning and never edited from here.
                    @if ($stage === 'active')
                        Visitors are now automatically 301-redirected to the custom domain below.
                    @else
                        It is also the fallback if no custom domain is linked.
                    @endif
                </p>
            </div>
            <span class="shrink-0 rounded-full bg-emerald-900/40 px-3 py-1 text-[11px] font-semibold uppercase tracking-wide text-status-success">Active</span>
        </div>
    </div>

    {{-- Custom domain state machine. --}}
    <div class="rounded-lg border border-gray-800 bg-gray-900">
        <div class="border-b border-gray-800 px-5 py-4">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-400">Custom Domain</h3>
                    <p class="mt-1 text-sm text-gray-300">
                        @switch($stage)
                            @case('not_linked') Optional. Point a domain you own at this tenant. @break
                            @case('pending_dns') Verifying DNS for <span class="font-mono text-white">{{ $customDomain->domain }}</span>. @break
                            @case('provisioning') Provisioning HTTPS certificate for <span class="font-mono text-white">{{ $customDomain->domain }}</span>. @break
                            @case('active') Live at <span class="font-mono text-white">https://{{ $customDomain->domain }}</span>. @break
                        @endswitch
                    </p>
                </div>
            </div>

            {{-- Stages pill row — single source of truth for "where are we?" --}}
            @php
                $stageOrder = ['not_linked' => 0, 'pending_dns' => 1, 'provisioning' => 2, 'active' => 3];
                $current = $stageOrder[$stage] ?? 0;
                $steps = [
                    ['label' => 'Link', 'at' => 1],
                    ['label' => 'DNS Verified', 'at' => 2],
                    ['label' => 'HTTPS Active', 'at' => 3],
                    ['label' => 'Redirect Live', 'at' => 3],
                ];
            @endphp
            <div class="mt-4 flex items-center gap-2">
                @foreach ($steps as $i => $step)
                    @php
                        $done = $current >= $step['at'];
                        $isCurrent = ! $done && (
                            ($i === 0 && $current >= 1) || // Link reached
                            ($i === 1 && $current === 1) || // verifying DNS
                            ($i === 2 && $current === 2) || // provisioning TLS
                            ($i === 3 && $current === 3)
                        );
                    @endphp
                    <div class="flex items-center gap-2">
                        <span
                            class="inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-[11px] font-semibold uppercase tracking-wide
                            @if ($done) bg-emerald-900/40 text-status-success
                            @elseif ($isCurrent) bg-amber-900/40 text-status-warning
                            @else bg-gray-800 text-gray-500 @endif">
                            @if ($done) <i class="ph-fill ph-check-circle text-[13px]"></i>
                            @elseif ($isCurrent) <i class="ph ph-circle-notch text-[13px] animate-spin"></i>
                            @else <i class="ph ph-circle text-[13px]"></i>
                            @endif
                            {{ $step['label'] }}
                        </span>
                        @if (! $loop->last)
                            <span class="h-px w-6 bg-gray-700"></span>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>

        <div class="p-5">
            @switch($stage)

                {{-- STAGE 0 — no custom domain linked yet. --}}
                @case('not_linked')
                    <form wire:submit="linkCustomDomain" class="space-y-3">
                        <label class="block text-xs font-medium text-gray-400">Custom domain (e.g. <span class="font-mono text-gray-300">your-org.com</span>)</label>
                        <div class="flex gap-2">
                            <input type="text" wire:model="newDomain"
                                placeholder="your-org.com"
                                autocomplete="off"
                                spellcheck="false"
                                class="flex-1 rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 font-mono text-sm text-white placeholder-gray-600 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                            <button type="submit"
                                class="inline-flex items-center gap-1.5 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
                                wire:loading.attr="disabled" wire:target="linkCustomDomain">
                                <i class="ph ph-link text-base"></i>
                                <span wire:loading.remove wire:target="linkCustomDomain">Link Custom Domain</span>
                                <span wire:loading wire:target="linkCustomDomain">Linking…</span>
                            </button>
                        </div>
                        @error('newDomain')
                            <p class="text-xs text-status-danger">{{ $message }}</p>
                        @enderror
                        <p class="text-xs text-gray-500">Must be a domain you own. After linking, you'll receive DNS records to publish at your registrar. The platform handles SSL automatically.</p>
                    </form>
                    @break

                {{-- STAGE 1 — pending DNS verification. Show instructions. --}}
                @case('pending_dns')
                    <div class="space-y-4">
                        <div class="rounded-lg border border-amber-800 bg-amber-900/20 px-4 py-3 text-xs text-amber-200">
                            Publish <strong>one</strong> of the records below at the registrar that controls
                            <span class="font-mono">{{ $customDomain->domain }}</span>, then click <strong>Verify DNS</strong>.
                            Propagation usually takes 5–30 minutes.
                        </div>

                        {{-- A-record path: recommended (works for apex + subdomain). --}}
                        <div class="rounded-lg border border-gray-800 bg-gray-950 p-4">
                            <div class="mb-3 flex items-center justify-between">
                                <div>
                                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-400">Option A — A record (recommended)</p>
                                    <p class="mt-1 text-xs text-gray-500">Simple and works for both apex (<span class="font-mono">your-org.com</span>) and subdomain (<span class="font-mono">www.your-org.com</span>).</p>
                                </div>
                            </div>
                            <div class="grid grid-cols-1 gap-2 text-xs sm:grid-cols-3">
                                <div>
                                    <p class="text-gray-500">Type</p>
                                    <p class="mt-1 font-mono text-white">A</p>
                                </div>
                                <div>
                                    <p class="text-gray-500">Name / Host</p>
                                    <p class="mt-1 font-mono text-white">@ <span class="text-gray-500">(root)</span></p>
                                </div>
                                <div>
                                    <p class="text-gray-500">Value / Points to</p>
                                    @if ($dnsInstructions['a_target'] === '')
                                        <p class="mt-1 text-status-danger">⚠ CUSTOM_DOMAIN_SERVER_IP not configured</p>
                                    @else
                                        <p class="mt-1 break-all font-mono text-white">{{ $dnsInstructions['a_target'] }}</p>
                                    @endif
                                </div>
                            </div>
                        </div>

                        {{-- TXT-record path: faster verification, no traffic cutover needed. --}}
                        <div class="rounded-lg border border-gray-800 bg-gray-950 p-4">
                            <div class="mb-3">
                                <p class="text-xs font-semibold uppercase tracking-wide text-gray-400">Option B — TXT record (faster proof, no traffic change)</p>
                                <p class="mt-1 text-xs text-gray-500">Verifies ownership without repointing traffic. Useful if the domain currently runs elsewhere.</p>
                            </div>
                            <div class="grid grid-cols-1 gap-2 text-xs sm:grid-cols-3">
                                <div>
                                    <p class="text-gray-500">Type</p>
                                    <p class="mt-1 font-mono text-white">TXT</p>
                                </div>
                                <div class="sm:col-span-1">
                                    <p class="text-gray-500">Name / Host</p>
                                    <p class="mt-1 break-all font-mono text-white">{{ $dnsInstructions['txt_host'] }}</p>
                                </div>
                                <div class="sm:col-span-1">
                                    <p class="text-gray-500">Value</p>
                                    <p class="mt-1 break-all font-mono text-white">{{ $dnsInstructions['txt_value'] }}</p>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <button type="button" wire:click="verifyDns"
                                wire:loading.attr="disabled" wire:target="verifyDns"
                                class="inline-flex items-center gap-1.5 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60">
                                <i class="ph ph-magnifying-glass text-base"></i>
                                <span wire:loading.remove wire:target="verifyDns">Verify DNS</span>
                                <span wire:loading wire:target="verifyDns">Checking…</span>
                            </button>
                            <button type="button" wire:click="unlinkCustomDomain"
                                onclick="return confirm('Unlink {{ $customDomain->domain }}? You can re-link it later.')"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-gray-700 bg-gray-800 px-4 py-2 text-sm font-semibold text-gray-300 transition hover:border-rose-700 hover:text-status-danger">
                                <i class="ph ph-x text-base"></i> Cancel & unlink
                            </button>
                        </div>
                    </div>
                    @break

                {{-- STAGE 2 — DNS verified, awaiting TLS provisioning. --}}
                @case('provisioning')
                    <div class="space-y-3">
                        <div class="rounded-lg border border-amber-800 bg-amber-900/20 px-4 py-3 text-xs text-amber-200">
                            DNS verified. The platform is now issuing a Let's Encrypt certificate for
                            <span class="font-mono">{{ $customDomain->domain }}</span>. This usually completes within 1–5 minutes.
                            The host-side <span class="font-mono">tls-watch</span> cron polls this state every minute.
                        </div>
                        <dl class="grid grid-cols-2 gap-3 text-xs">
                            <div>
                                <dt class="text-gray-500">Verified at</dt>
                                <dd class="mt-1 font-mono text-gray-300">{{ optional($customDomain->verified_at)->diffForHumans() ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-gray-500">SSL status</dt>
                                <dd class="mt-1 font-mono text-status-warning">{{ $customDomain->ssl_status }}</dd>
                            </div>
                        </dl>
                        <div class="flex items-center gap-2">
                            <button type="button" wire:click="refreshStatus"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-gray-700 bg-gray-800 px-4 py-2 text-sm font-semibold text-gray-200 transition hover:border-gray-600">
                                <i class="ph ph-arrows-clockwise text-base"></i> Refresh status
                            </button>
                            <button type="button" wire:click="unlinkCustomDomain"
                                onclick="return confirm('Unlink {{ $customDomain->domain }}? You can re-link it later.')"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-gray-700 bg-gray-800 px-4 py-2 text-sm font-semibold text-gray-300 transition hover:border-rose-700 hover:text-status-danger">
                                <i class="ph ph-x text-base"></i> Unlink
                            </button>
                        </div>
                    </div>
                    @break

                {{-- STAGE 3 — active. Visitors are being redirected from subdomain. --}}
                @case('active')
                    <div class="space-y-3">
                        <div class="rounded-lg border border-emerald-800 bg-emerald-900/20 px-4 py-3 text-xs text-emerald-200">
                            <i class="ph-fill ph-check-circle text-sm"></i>
                            Active. Visitors to <span class="font-mono">{{ $platformHost }}</span> are 301-redirected
                            permanently to <span class="font-mono">https://{{ $customDomain->domain }}</span>.
                        </div>
                        <dl class="grid grid-cols-2 gap-3 text-xs">
                            <div>
                                <dt class="text-gray-500">Verified at</dt>
                                <dd class="mt-1 font-mono text-gray-300">{{ optional($customDomain->verified_at)->diffForHumans() ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt class="text-gray-500">SSL status</dt>
                                <dd class="mt-1 font-mono text-status-success">{{ $customDomain->ssl_status }}</dd>
                            </div>
                        </dl>
                        <div>
                            <button type="button" wire:click="unlinkCustomDomain"
                                onclick="return confirm('Unlink {{ $customDomain->domain }}? The 301 redirect from {{ $platformHost }} will stop.')"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-gray-700 bg-gray-800 px-4 py-2 text-sm font-semibold text-gray-300 transition hover:border-rose-700 hover:text-status-danger">
                                <i class="ph ph-link-break text-base"></i> Unlink custom domain
                            </button>
                        </div>
                    </div>
                    @break

            @endswitch
        </div>
    </div>
</div>
