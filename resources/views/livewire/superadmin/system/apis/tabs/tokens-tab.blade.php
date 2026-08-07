<div class="space-y-6">
    @if (! $tenant)
        <div class="rounded-lg border border-amber-800 bg-amber-900/20 p-4 text-sm text-amber-200">
            <p class="font-medium">No tenant available.</p>
            <p class="mt-1 text-status-warning/80">
                There are no active tenants registered yet. Create a tenant first, then return here to seed tester credentials.
            </p>
        </div>
    @else
    {{-- Header --}}
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-semibold text-white">Bearer tokens</h2>
            <p class="mt-1 text-sm text-gray-400">
                Test credentials for
                <code class="rounded bg-black/40 px-1.5 py-0.5 font-mono text-xs text-gray-300">{{ $domain }}</code>
                <span class="text-gray-500">({{ $tenant->name }}{{ $tenant->is_system ? ' · sandbox' : '' }})</span>.
                Use these in Postman, curl, or any external client. Each token is a Sanctum personal access token bound to a tenant user.
            </p>
        </div>
        <div class="flex items-center gap-2">
            @if ($credentials->isNotEmpty())
                <button type="button"
                        wire:click="rotate"
                        wire:loading.attr="disabled"
                        wire:target="rotate"
                        class="inline-flex items-center gap-2 rounded-md border border-status-warning bg-status-warning/10 px-3 py-1.5 text-sm font-medium text-status-warning transition hover:bg-status-warning/20 disabled:opacity-50"
                        wire:confirm="Revoke all current tokens for {{ $domain }} testers and mint fresh ones? Anyone holding the old tokens will need to re-copy.">
                    <i class="ph ph-arrows-clockwise" wire:loading.remove wire:target="rotate"></i>
                    <i class="ph ph-circle-notch animate-spin" wire:loading wire:target="rotate"></i>
                    <span wire:loading.remove wire:target="rotate">Rotate all tokens</span>
                    <span wire:loading wire:target="rotate">Rotating…</span>
                </button>
            @endif
        </div>
    </header>

    {{-- Empty state: no credentials → offer seed --}}
    @if ($credentials->isEmpty())
        <div class="rounded-lg border border-indigo-800 bg-indigo-900/20 p-5 text-sm text-indigo-100">
            <p class="font-medium text-white">No tester credentials for {{ $tenant->name }}.</p>
            <p class="mt-1 text-indigo-200/80">
                Seeding creates three test users (Superadmin, Staff, Member) in
                <code class="rounded bg-black/40 px-1 py-0.5 font-mono text-xs">{{ $domain }}</code>
                and mints Sanctum tokens for each.
                @if (! $tenant->is_system)
                    <span class="mt-2 block rounded border border-status-warning bg-amber-900/20 p-2 text-amber-200">
                        <i class="ph ph-warning"></i>
                        This is a real tenant — seeding will create real user rows in its database.
                    </span>
                @endif
            </p>
            <div class="mt-4">
                <button type="button"
                        wire:click="seed"
                        wire:loading.attr="disabled"
                        wire:target="seed"
                        class="inline-flex items-center gap-2 rounded-md bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary disabled:opacity-50"
                        @if (! $tenant->is_system)
                            wire:confirm="Seed 3 tester users into {{ $tenant->name }} ({{ $domain }})? This is a real tenant."
                        @endif>
                    <i class="ph ph-seed" wire:loading.remove wire:target="seed"></i>
                    <i class="ph ph-circle-notch animate-spin" wire:loading wire:target="seed"></i>
                    <span wire:loading.remove wire:target="seed">Seed tester users</span>
                    <span wire:loading wire:target="seed">Seeding…</span>
                </button>
            </div>
        </div>
    @else
        {{-- Credentials grid --}}
        <div class="grid gap-3 lg:grid-cols-3">
            @foreach ($credentials as $cred)
                @php
                    $colorMap = [
                        'Superadmin' => ['border' => 'border-status-danger', 'bg' => 'bg-rose-900/20', 'text' => 'text-status-danger', 'pill' => 'bg-status-danger/15 text-status-danger'],
                        'Staff'      => ['border' => 'border-sky-700',  'bg' => 'bg-sky-900/20',  'text' => 'text-sky-300',  'pill' => 'bg-sky-500/15 text-sky-300'],
                        'Member'     => ['border' => 'border-status-success', 'bg' => 'bg-emerald-900/20', 'text' => 'text-status-success', 'pill' => 'bg-status-success/15 text-status-success'],
                    ];
                    $c = $colorMap[$cred->label] ?? ['border' => 'border-gray-700', 'bg' => 'bg-gray-900', 'text' => 'text-gray-200', 'pill' => 'bg-gray-700 text-gray-200'];
                    $token = $cred->token_encrypted;
                    $masked = strlen($token) > 12
                        ? substr($token, 0, 6).'…'.substr($token, -4)
                        : '****';
                @endphp
                <article class="flex flex-col gap-3 rounded-lg border {{ $c['border'] }} {{ $c['bg'] }} p-4">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold {{ $c['pill'] }}">
                                <i class="ph ph-user-circle"></i>
                                {{ $cred->label }}
                            </span>
                            <p class="mt-2 break-all font-mono text-xs text-gray-400">{{ $cred->username }}</p>
                        </div>
                        @if ($cred->is_default)
                            <span class="rounded-full border border-brand-primary bg-brand-primary/10 px-2 py-0.5 text-[10px] font-medium uppercase text-brand-primary">
                                Default
                            </span>
                        @endif
                    </div>

                    <div class="rounded-md border border-gray-800 bg-black/50 p-2 font-mono text-xs text-gray-400">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[10px] uppercase tracking-wide text-gray-500">Token</span>
                            <span class="text-gray-600">{{ strlen($token) }} chars</span>
                        </div>
                        <div class="mt-1 break-all text-gray-300">{{ $masked }}</div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <x-copy-button :text="'Bearer '.$token" label="Copy bearer" variant="solid" />
                        <x-copy-button :text="$token" label="Token only" variant="outline" />
                        <x-copy-button :text="'Authorization: Bearer '.$token" label="Header line" variant="ghost" />
                    </div>

                    <footer class="flex items-center justify-between border-t border-gray-800 pt-2 text-[11px] text-gray-500">
                        <span>
                            @if ($cred->last_rotated_at)
                                Rotated {{ $cred->last_rotated_at->diffForHumans() }}
                            @else
                                Never rotated
                            @endif
                        </span>
                        <span class="text-gray-600">id #{{ $cred->id }}</span>
                    </footer>
                </article>
            @endforeach
        </div>

        <section class="rounded-lg border border-gray-800 bg-gray-950/50 p-4">
            <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-400">Quick use</h3>
            <p class="mt-2 text-sm text-gray-400">
                Pick a token above, then point any tool at <code class="rounded bg-black/40 px-1.5 py-0.5 font-mono text-xs text-gray-300">https://{{ $domain }}</code>:
            </p>
            <pre class="mt-3 overflow-x-auto rounded bg-black/40 p-3 font-mono text-xs text-gray-300"><code>curl -H "Accept: application/json" \
     -H "Authorization: Bearer &lt;token&gt;" \
     https://{{ $domain }}/api/v1/auth/me</code></pre>
        </section>
    @endif
    @endif
</div>
